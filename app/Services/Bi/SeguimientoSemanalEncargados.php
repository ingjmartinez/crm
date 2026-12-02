<?php

namespace App\Services\Bi;

use App\Models\Agencia;
use App\Models\BiEncargadoSeguimientoDia;
use App\Models\BiVentaHora;
use App\Models\IncidenciaTerminal;
use App\Models\ZonaEncargado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SeguimientoSemanalEncargados
{
    public function __construct(private readonly ClasificarVentaBi $clasificador) {}

    public function capturar(): int
    {
        return Cache::lock('bi:seguimiento:captura', 120)->get(function (): int {
            return BiEncargadoSeguimientoDia::query()->getConnection()->transaction(function (): int {
                $fecha = CarbonImmutable::today()->toDateString();
                $lectura = BiVentaHora::query()->where('fecha', $fecha)->whereBetween('hora', [6, 22])
                    ->whereNotNull('productos_terminales')->orderByDesc('hora')->first(['hora', 'productos_terminales', 'capturado_en']);
                if ($lectura === null) {
                    return 0;
                }
                $ventas = [];
                foreach ($lectura->productos_terminales as $terminal => $productos) {
                    $clave = ltrim(trim((string) $terminal), '0') ?: '0';
                    foreach ($productos as $producto => $monto) {
                        if (in_array($this->clasificador->categoria(['producto_id' => (string) $producto]), ['tradicional', 'no_tradicional'], true)) {
                            $ventas[$clave] = ($ventas[$clave] ?? 0) + (float) $monto;
                        }
                    }
                }
                $indices = BiEncargadoSeguimientoDia::query()->where('fecha', $fecha)->orderBy('encargado_id')->orderBy('hora')
                    ->get(['id', 'encargado_id'])->unique('encargado_id')->pluck('id');
                $primeras = BiEncargadoSeguimientoDia::query()->whereIn('id', $indices)->get()->keyBy('encargado_id');
                $encargados = ZonaEncargado::query()->where('puesto', 'encargado')->whereNotNull('empleado_id')
                    ->with(['agencias' => fn (BelongsToMany $query) => $query->lotobet()->where('estatus', 1)
                        ->whereNotNull('terminal')->whereRaw("TRIM(terminal) <> ''")])->get()->keyBy('id');
                $ids = $primeras->isNotEmpty() ? $primeras->keys() : $encargados->keys();
                foreach ($ids as $id) {
                    $primera = $primeras->get($id);
                    $encargado = $encargados->get($id);
                    $terminales = $primera?->terminales ?? $encargado->agencias->map(fn (Agencia $agencia): array => [
                        'id' => $agencia->id, 'terminal' => $agencia->terminal, 'nombre' => $agencia->nombre_agencia ?: $agencia->agencia,
                    ])->unique(fn (array $fila): string => ltrim(trim($fila['terminal']), '0') ?: '0')->values()->all();
                    $terminales = array_map(function (array $terminal) use ($ventas): array {
                        $clave = ltrim(trim($terminal['terminal']), '0') ?: '0';

                        return [...$terminal, 'venta' => round($ventas[$clave] ?? 0, 2)];
                    }, $terminales);
                    BiEncargadoSeguimientoDia::query()->updateOrCreate(['fecha' => $fecha, 'hora' => $lectura->hora, 'encargado_id' => $id],
                        ['encargado_nombre' => $primera?->encargado_nombre ?? trim($encargado->nombre.' '.$encargado->apellido),
                            'terminales' => $terminales, 'ventas' => array_sum(array_column($terminales, 'venta')),
                            'sin_ventas' => count(array_filter($terminales, fn (array $terminal): bool => $terminal['venta'] <= 0)),
                            'capturado_en' => $lectura->capturado_en]);
                }

                return $ids->count();
            });
        }) ?? 0;
    }

    /** @param Collection<int, int> $encargados
     * @return array<string, mixed>
     */
    public function reporte(Collection $encargados, CarbonImmutable $semana): array
    {
        $inicio = $semana->startOfWeek();
        $fin = $inicio->endOfWeek()->min(CarbonImmutable::now());
        $indices = BiEncargadoSeguimientoDia::query()->whereIn('encargado_id', $encargados)
            ->whereBetween('fecha', [$inicio->subWeek()->toDateString(), $fin->toDateString()])
            ->orderBy('fecha')->orderBy('encargado_id')->orderBy('hora')->get(['id', 'fecha', 'hora', 'encargado_id']);
        $horaHoy = $fin->isToday() ? $indices->filter(fn ($fila): bool => $fila->fecha->isToday())->max('hora') : null;
        $ids = $indices->groupBy(fn ($fila): string => $fila->fecha->toDateString().':'.$fila->encargado_id)
            ->map(function (Collection $grupo) use ($horaHoy, $fin): ?int {
                $fecha = $grupo->first()->fecha;
                if ($horaHoy !== null && ($fecha->isToday() || $fecha->isSameDay($fin->subWeek()))) {
                    return $grupo->firstWhere('hora', $horaHoy)?->id;
                }

                return $grupo->last()->id;
            })->filter()->values();
        $dias = BiEncargadoSeguimientoDia::query()->whereIn('id', $ids)->get();
        $incidencias = IncidenciaTerminal::query()->whereIn('encargado_id', $encargados)
            ->where('inicio_en', '<=', $fin)->where(fn ($query) => $query->whereNull('cerrada_en')->orWhere('cerrada_en', '>=', $inicio))->with('eventos')->get();
        $filas = [];
        for ($dia = $inicio; $dia->lessThanOrEqualTo($fin); $dia = $dia->addDay()) {
            $hoy = $dias->filter(fn ($fila): bool => $fila->fecha->isSameDay($dia));
            $hora = $dia->isToday() ? $hoy->max('hora') : null;
            $actuales = $hoy->when($hora !== null, fn (Collection $filas) => $filas->where('hora', $hora))->groupBy('encargado_id')->map->last();
            $previas = $dias->filter(fn ($fila): bool => $fila->fecha->isSameDay($dia->subWeek()))
                ->when($hora !== null, fn (Collection $filas) => $filas->where('hora', $hora))->groupBy('encargado_id')->map->last();
            $completa = $encargados->isNotEmpty() && $actuales->count() === $encargados->count();
            $incompleta = ! $dia->isToday() && $actuales->contains(fn ($fila): bool => $fila->hora !== 22);
            $comparable = $completa && ! $incompleta && $previas->count() === $encargados->count()
                && ($dia->isToday() || ! $previas->contains(fn ($fila): bool => $fila->hora !== 22));
            $corte = $dia->isToday() ? CarbonImmutable::now() : $dia->endOfDay();
            $abiertas = $incidencias->filter(fn (IncidenciaTerminal $caso): bool => $caso->inicio_en <= $corte
                && ($caso->cerrada_en === null || $caso->cerrada_en >= $dia->startOfDay()));
            $ceros = $actuales->flatMap(fn ($fila): array => array_filter($fila->terminales, fn (array $terminal): bool => $terminal['venta'] <= 0));
            $justificadas = $abiertas->reject(fn (IncidenciaTerminal $caso): bool => $caso->estado === 'rechazada');
            $conIncidencia = $ceros->filter(fn (array $terminal): bool => $justificadas->contains('agencia_id', $terminal['id']))->count();
            $enAtencion = $abiertas->filter(function (IncidenciaTerminal $caso) use ($corte): bool {
                $estado = $caso->eventos->filter(fn ($evento): bool => $evento->created_at <= $corte)->last()?->estado;

                return $estado === 'en_atencion';
            })->count();
            $resueltas = $incidencias->filter(fn (IncidenciaTerminal $caso): bool => $caso->estado === 'resuelta' && $caso->cerrada_en?->isSameDay($dia));
            $filas[] = ['fecha' => $dia->toDateString(), 'parcial' => $dia->isToday(), 'incompleta' => $incompleta, 'hora' => $hora,
                'ventas' => $completa ? round($actuales->sum('ventas'), 2) : null,
                'ventasAnterior' => $comparable ? round($previas->sum('ventas'), 2) : null,
                'terminales' => $completa ? $actuales->sum(fn ($fila): int => count($fila->terminales)) : null,
                'sinVentas' => $completa ? $actuales->sum('sin_ventas') : null,
                'sinVentasAnterior' => $comparable ? $previas->sum('sin_ventas') : null,
                'conIncidencia' => $completa ? $conIncidencia : null,
                'sinJustificar' => $completa ? $ceros->count() - $conIncidencia : null,
                'nuevas' => $incidencias->filter(fn (IncidenciaTerminal $caso): bool => $caso->created_at->isSameDay($dia))->count(),
                'afectaron' => $abiertas->count(), 'enAtencion' => $enAtencion, 'resueltas' => $resueltas->count(),
                'horasResolucion' => $resueltas->isEmpty() ? null : round($resueltas->avg(fn (IncidenciaTerminal $caso): float => $caso->inicio_en->diffInHours($caso->cerrada_en)), 1)];
        }
        $completa = collect($filas)->every(fn (array $fila): bool => $fila['ventas'] !== null && $fila['ventasAnterior'] !== null);
        $anterior = array_sum(array_column($filas, 'ventasAnterior'));
        $ultimo = collect($filas)->last();

        return ['inicio' => $inicio->toDateString(), 'fin' => $fin->toDateString(), 'dias' => $filas,
            'cambioSinVentas' => $ultimo && $ultimo['sinVentas'] !== null && $ultimo['sinVentasAnterior'] !== null ? $ultimo['sinVentas'] - $ultimo['sinVentasAnterior'] : null,
            'variacionVentas' => $completa && $anterior > 0 ? round((array_sum(array_column($filas, 'ventas')) / $anterior - 1) * 100, 1) : null,
            'totalVentas' => collect($filas)->every(fn (array $fila): bool => $fila['ventas'] !== null && ! $fila['incompleta']) ? array_sum(array_column($filas, 'ventas')) : null,
            'nuevas' => array_sum(array_column($filas, 'nuevas')), 'resueltas' => array_sum(array_column($filas, 'resueltas')),
            'abiertas' => $incidencias->filter(fn (IncidenciaTerminal $caso): bool => $caso->inicio_en <= $fin && ($caso->cerrada_en === null || $caso->cerrada_en > $fin))->count()];
    }
}
