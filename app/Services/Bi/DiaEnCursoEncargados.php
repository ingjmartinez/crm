<?php

namespace App\Services\Bi;

use App\Models\Agencia;
use App\Models\BiVentaHora;
use App\Models\VentaOnlinePromedioHistorico;
use App\Models\VtUsuarioBet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DiaEnCursoEncargados
{
    public function __construct(private readonly ClasificarVentaBi $clasificador) {}

    /** @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function consultar(array $filtros): array
    {
        $agencias = Agencia::lotobet()->where('estatus', 1)->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")
            ->when($filtros['empresa'] ?? null, fn (Builder $query, string $empresa) => $query->where('empresa', $empresa))
            ->when($filtros['ruta'] ?? null, fn (Builder $query, string $ruta) => $query->where('ruta', $ruta))
            ->whereHas('encargadosZona', fn (Builder $query) => $query->where('puesto', 'encargado')->whereNotNull('empleado_id')
                ->when($filtros['encargado_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id)))
            ->orderBy('id')->get(['agencias.id', 'terminal', 'ruta']);
        if (($filtros['parte'] ?? null) === 'meta') {
            return ['metaDiaria' => $this->metaDiaria($agencias)];
        }
        $porTerminal = $agencias->unique(fn (Agencia $agencia): string => $this->terminal($agencia->terminal))
            ->keyBy(fn (Agencia $agencia): string => $this->terminal($agencia->terminal));
        $hoy = CarbonImmutable::today();
        $anterior = $hoy->subDays(7);
        $lecturas = BiVentaHora::query()->whereIn('fecha', [$hoy->toDateString(), $anterior->toDateString()])
            ->whereBetween('hora', [6, 22])->orderBy('fecha')->orderBy('hora')->get(['fecha', 'hora', 'productos_terminales', 'capturado_en']);
        $actuales = $this->lecturas($lecturas->filter(fn (BiVentaHora $lectura): bool => $lectura->fecha->toDateString() === $hoy->toDateString()), $porTerminal);
        $previas = $this->lecturas($lecturas->filter(fn (BiVentaHora $lectura): bool => $lectura->fecha->toDateString() === $anterior->toDateString()), $porTerminal);

        return [
            'fecha' => $hoy->toDateString(), 'fechaSemanaAnterior' => $anterior->toDateString(),
            'lecturasPorHora' => $actuales->map(fn (array $lectura): array => array_diff_key($lectura, ['rutas' => true]))->values()->all(),
            'lecturasSemanaAnterior' => $previas->map(fn (array $lectura): array => ['hora' => $lectura['hora'], 'total' => $lectura['total']])->values()->all(),
            'rutasConMasVenta' => collect($actuales->last()['rutas'] ?? [])->sortDesc()->take(10)
                ->map(fn (float $monto, string $nombre): array => ['nombre' => $nombre, 'monto' => $monto])->values()->all(),
            'metaDiaria' => ($filtros['parte'] ?? null) === 'ventas' ? null : $this->metaDiaria($agencias),
            'cantidadTerminales' => $porTerminal->count(),
        ];
    }

    /** @param Collection<int, BiVentaHora> $lecturas
     * @param  Collection<string|int, Agencia>  $agencias
     * @return Collection<int, array<string, mixed>>
     */
    private function lecturas(Collection $lecturas, Collection $agencias): Collection
    {
        return $lecturas->filter(fn (BiVentaHora $lectura): bool => $lectura->productos_terminales !== null)
            ->map(function (BiVentaHora $lectura) use ($agencias): array {
                $total = 0.0;
                $tradicional = 0.0;
                $noTradicional = 0.0;
                $rutas = [];
                foreach ($lectura->productos_terminales as $codigo => $productos) {
                    $agencia = $agencias->get($this->terminal($codigo));
                    if ($agencia === null) {
                        continue;
                    }
                    foreach ($productos as $producto => $monto) {
                        $monto = (float) $monto;
                        $total += $monto;
                        $categoria = $this->clasificador->categoria(['producto_id' => (string) $producto]);
                        if ($categoria === 'tradicional') {
                            $tradicional += $monto;
                        } elseif ($categoria === 'no_tradicional') {
                            $noTradicional += $monto;
                        }
                        if (trim((string) $agencia->ruta) !== '') {
                            $rutas[$agencia->ruta] = ($rutas[$agencia->ruta] ?? 0.0) + $monto;
                        }
                    }
                }

                return ['hora' => $lectura->hora, 'total' => $total, 'tradicional' => $tradicional,
                    'noTradicional' => $noTradicional, 'capturadoEn' => $lectura->capturado_en->toDateTimeString(), 'rutas' => $rutas];
            });
    }

    /** @param Collection<int, Agencia> $agencias */
    private function metaDiaria(Collection $agencias): ?float
    {
        $meses = VentaOnlinePromedioHistorico::query()->whereIn('tipo_categoria', ['tradicional', 'no_tradicional'])
            ->first()?->meses_incluidos ?? [];
        if ($meses === [] || $agencias->isEmpty()) {
            return null;
        }
        $inicio = CarbonImmutable::parse($meses[0].'-01')->startOfMonth();
        $fin = CarbonImmutable::parse(end($meses).'-01')->endOfMonth();
        $codigos = $agencias->pluck('terminal')->merge($agencias->map(fn (Agencia $agencia): string => $this->terminal($agencia->terminal)))->uniqueStrict()->all();
        sort($codigos, SORT_STRING);
        $clave = 'bi:dia-encargados:meta:'.hash('sha256', json_encode([$meses, $codigos], JSON_THROW_ON_ERROR));

        return Cache::remember($clave, now()->endOfDay(), function () use ($codigos, $inicio, $fin): float {
            $filas = VtUsuarioBet::query()->whereIn('agencia_id', $codigos)
                ->whereBetween('fecha', [$inicio->toDateTimeString(), $fin->endOfDay()->toDateTimeString()])
                ->select('producto_id', 'tipo')->selectRaw('SUM(monto) as monto')->groupBy('producto_id', 'tipo')->get();
            $total = $filas->filter(fn (VtUsuarioBet $venta): bool => in_array($this->clasificador->categoria($venta->toArray()), ['tradicional', 'no_tradicional'], true))->sum('monto');

            return round($total / $inicio->diffInDays($fin->addDay()->startOfDay()), 2);
        });
    }

    private function terminal(int|string $terminal): string
    {
        return ltrim(trim((string) $terminal), '0') ?: '0';
    }
}
