<?php

namespace App\Services\Bi;

use App\Models\Agencia;
use App\Models\BiVentaDia;
use App\Models\VtUsuarioBet;
use App\Models\ZonaEncargado;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

class RendimientoEncargados
{
    /**
     * Recargas queda fuera de la evaluación de encargados. Sus ventas siguen
     * guardadas en BiEncargadoDia y su mínimo en BiEncargadoConfiguracion.
     * Para reactivarla, añadir recargas aquí y en las listas de productos de
     * PrecalculoEncargados::detalle, EncargadosPanel y DetalleAgenciaEncargado.
     * En la evaluación por gastos fijos, incluir también su venta en
     * MetasRentabilidadEncargados::aplicar y su desglose en RentabilidadEncargados.
     * No es necesario borrar datos ni reconstruir los días precalculados.
     */
    private const CATEGORIAS = ['tradicional', 'no_tradicional'];

    public function __construct(private readonly ClasificarVentaBi $clasificador, private readonly ControlHorario $controlHorario) {}

    /** @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function consultar(array $filtros, ?iterable $precalculados = null): array
    {
        $desde = CarbonImmutable::parse($filtros['desde']);
        $hasta = CarbonImmutable::parse($filtros['hasta'])->min(! empty($filtros['incluir_hoy']) ? CarbonImmutable::today() : CarbonImmutable::yesterday());
        $alcance = fn (Builder $query) => $query
            ->where('estatus', 1)
            ->whereNotNull('terminal')->where('terminal', '<>', '')
            ->when($filtros['empresa'] ?? null, fn (Builder $query, string $empresa) => $query->where('empresa', $empresa))
            ->when($filtros['ruta'] ?? null, fn (Builder $query, string $ruta) => $query->where('ruta', $ruta));
        $encargados = ZonaEncargado::query()->whereNotNull('empleado_id')->where('puesto', 'encargado')
            ->when($filtros['encargado_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id))
            ->whereHas('agencias', $alcance)
            ->with(['agencias' => fn (BelongsToMany $relacion) => $alcance($relacion->getQuery())])->orderBy('nombre')->get();
        $agencias = $encargados->flatMap->agencias->unique('id');
        $terminales = $agencias->map(fn (Agencia $agencia): string => $this->terminal($agencia->terminal))->unique()->values()->all();
        $minimos = [];
        foreach (self::CATEGORIAS as $categoria) {
            $minimos[$categoria] = isset($filtros['minimo_'.$categoria]) ? (float) $filtros['minimo_'.$categoria] : null;
        }
        $diasEsperados = $hasta->greaterThanOrEqualTo($desde) ? (int) $desde->diffInDays($hasta) + 1 : 0;
        $respuesta = ['desde' => $desde->toDateString(), 'hasta' => $diasEsperados ? $hasta->toDateString() : null,
            'diasEsperados' => $diasEsperados, 'diasConDatos' => 0, 'minimos' => $minimos, 'encargados' => []];
        $diasParciales = 0;
        if ($terminales === [] || $diasEsperados === 0) {
            return $respuesta;
        }

        if ($precalculados === null) {
            $ventas = [];
            $diasConDatos = BiVentaDia::query()->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
                ->where('registros', '>', 0)->pluck('fecha')
                ->mapWithKeys(fn ($fecha): array => [CarbonImmutable::parse($fecha)->toDateString() => true])->all();
            for ($dia = $desde; $dia->lessThanOrEqualTo($hasta); $dia = $dia->addDay()) {
                $fecha = $dia->toDateString();
                $filas = VtUsuarioBet::query()->where('fecha', '>=', $fecha)->where('fecha', '<', $dia->addDay()->toDateString())
                    ->whereIn(DB::raw('CAST(agencia_id AS UNSIGNED)'), $terminales)
                    ->select('agencia_id', 'producto_id', 'tipo')->selectRaw('SUM(monto) as venta')
                    ->groupBy('agencia_id', 'producto_id', 'tipo')->toBase()->get();
                foreach ($filas as $fila) {
                    $categoria = $this->clasificador->categoria((array) $fila);
                    $terminal = $this->terminal($fila->agencia_id);
                    $ventas[$terminal][$fecha][$categoria] = ($ventas[$terminal][$fecha][$categoria] ?? 0) + (float) $fila->venta;
                    $diasConDatos[$fecha] = true;
                }
            }
            unset($filas);
            $diasConDatos = array_keys($diasConDatos);
            $respuesta['diasConDatos'] = count($diasConDatos);
            $horarios = $this->horariosPorTerminal($desde, $hasta, $filtros, $terminales);
        } else {
            $ventas = [];
            $horarios = [];
            $diasConDatos = [];
            $permitidas = array_fill_keys($terminales, true);
            $ventasTotalesPreparadas = [];
            $estadisticasPreparadas = [];
            $ventasDiariasPreparadas = [];
            $propietarios = [];
            foreach ($encargados as $encargado) {
                $ventasDiariasPreparadas[$encargado->id] = array_fill_keys(self::CATEGORIAS, []);
                foreach ($encargado->agencias as $agencia) {
                    $propietarios[$this->terminal($agencia->terminal)][$encargado->id] = true;
                }
            }
            foreach ($terminales as $terminal) {
                $ventasTotalesPreparadas[$terminal] = array_fill_keys(self::CATEGORIAS, 0.0);
            }
            foreach ($precalculados as $precalculado) {
                $fecha = $precalculado->fecha->toDateString();
                $conVentas = $precalculado->con_ventas;
                $parcial = (bool) $precalculado->parcial;
                $diasParciales += $parcial ? 1 : 0;
                if ($conVentas && ! $parcial) {
                    $diasConDatos[] = $fecha;
                }
                $ventasDia = $precalculado->ventas;
                foreach ($terminales as $terminal) {
                    foreach (self::CATEGORIAS as $categoria) {
                        $monto = (float) ($ventasDia[$terminal][$categoria] ?? 0);
                        $ventasTotalesPreparadas[$terminal][$categoria] = ($ventasTotalesPreparadas[$terminal][$categoria] ?? 0) + $monto;
                        foreach ($propietarios[$terminal] as $encargadoId => $propietario) {
                            $ventasDiariasPreparadas[$encargadoId][$categoria][$fecha] = ($ventasDiariasPreparadas[$encargadoId][$categoria][$fecha] ?? 0) + $monto;
                        }
                        if ($conVentas && ! $parcial && $minimos[$categoria] !== null) {
                            $estadisticasPreparadas[$terminal][$categoria]['cumplen'] = ($estadisticasPreparadas[$terminal][$categoria]['cumplen'] ?? 0) + ($monto >= $minimos[$categoria] ? 1 : 0);
                            $estadisticasPreparadas[$terminal][$categoria]['brecha'] = ($estadisticasPreparadas[$terminal][$categoria]['brecha'] ?? 0) + max(0, $minimos[$categoria] - $monto);
                        }
                    }
                }
                foreach ($precalculado->horarios as $terminal => $indicadores) {
                    if (! isset($permitidas[$terminal])) {
                        continue;
                    }
                    foreach ($indicadores as $indicador => $cantidad) {
                        $horarios[$terminal][$indicador] = ($horarios[$terminal][$indicador] ?? 0) + $cantidad;
                    }
                }
            }
            $respuesta['diasConDatos'] = count($diasConDatos);
        }
        $respuesta['diasParciales'] = $diasParciales;
        $respuesta['diasSinDatos'] = max(0, $diasEsperados - count($diasConDatos) - $diasParciales);

        foreach ($encargados as $encargado) {
            $detalle = [];
            $totales = array_fill_keys(self::CATEGORIAS, 0.0);
            $cumplen = array_fill_keys(self::CATEGORIAS, 0);
            $brechas = array_fill_keys(self::CATEGORIAS, 0.0);
            $ventasDiariasEncargado = $precalculados === null ? array_fill_keys(self::CATEGORIAS, []) : $ventasDiariasPreparadas[$encargado->id];
            $agenciasIncumplidas = array_fill_keys(self::CATEGORIAS, 0);
            $evaluadosHorario = 0;
            $cumplenHorario = 0;
            $tardanzas = 0;
            $cierresAnticipados = 0;
            $sinHorario = 0;
            $terminalesEncargado = $encargado->agencias->unique(fn (Agencia $agencia): string => $this->terminal($agencia->terminal));
            foreach ($terminalesEncargado as $agencia) {
                $terminal = $this->terminal($agencia->terminal);
                $ventaTerminal = $precalculados === null ? array_fill_keys(self::CATEGORIAS, 0.0) : $ventasTotalesPreparadas[$terminal];
                $ventasDiariasTerminal = array_fill_keys(self::CATEGORIAS, []);
                foreach ($ventas[$terminal] ?? [] as $fecha => $dia) {
                    foreach (self::CATEGORIAS as $categoria) {
                        $ventaTerminal[$categoria] += $dia[$categoria] ?? 0;
                        $ventasDiariasTerminal[$categoria][$fecha] = $dia[$categoria] ?? 0;
                        $ventasDiariasEncargado[$categoria][$fecha] = ($ventasDiariasEncargado[$categoria][$fecha] ?? 0) + ($dia[$categoria] ?? 0);
                    }
                }
                $minimosTerminal = [];
                foreach (self::CATEGORIAS as $categoria) {
                    $minimosTerminal[$categoria] = $precalculados === null
                        ? $this->evaluarMeta($minimos[$categoria], $ventasDiariasTerminal[$categoria], $diasEsperados, $diasConDatos)
                        : $this->resumirMeta($minimos[$categoria], $ventaTerminal[$categoria], $minimos[$categoria] === null ? null : ($estadisticasPreparadas[$terminal][$categoria]['cumplen'] ?? 0), $diasEsperados, count($diasConDatos), $diasParciales);
                    $agenciasIncumplidas[$categoria] += ($minimosTerminal[$categoria]['diasIncumplidos'] ?? 0) > 0 ? 1 : 0;
                    $totales[$categoria] += $ventaTerminal[$categoria];
                    foreach ($precalculados === null ? $diasConDatos : [] as $dia) {
                        $monto = $ventas[$terminal][$dia][$categoria] ?? 0;
                        if ($minimos[$categoria] !== null) {
                            $cumplen[$categoria] += $monto >= $minimos[$categoria] ? 1 : 0;
                            $brechas[$categoria] += max(0, $minimos[$categoria] - $monto);
                        }
                    }
                    if ($precalculados !== null) {
                        $cumplen[$categoria] += $estadisticasPreparadas[$terminal][$categoria]['cumplen'] ?? 0;
                        $brechas[$categoria] += $estadisticasPreparadas[$terminal][$categoria]['brecha'] ?? 0;
                    }
                }
                $evaluadosHorario += $horarios[$terminal]['evaluados'] ?? 0;
                $cumplenHorario += $horarios[$terminal]['cumplen'] ?? 0;
                $tardanzas += $horarios[$terminal]['tardanzas'] ?? 0;
                $cierresAnticipados += $horarios[$terminal]['cierresAnticipados'] ?? 0;
                $sinHorario += $horarios[$terminal]['sinHorario'] ?? 0;
                $detalle[] = ['id' => $agencia->id, 'terminal' => (string) $agencia->terminal, 'nombre' => $agencia->nombre_agencia ?: $agencia->agencia,
                    'empresa' => $agencia->empresa, 'ventas' => $ventaTerminal, 'total' => array_sum($ventaTerminal), 'minimos' => $minimosTerminal];
            }
            $evaluados = $terminalesEncargado->count() * count($diasConDatos);
            $indicadoresMinimos = [];
            foreach (self::CATEGORIAS as $categoria) {
                $metaDiaria = $minimos[$categoria] === null ? null : $minimos[$categoria] * $terminalesEncargado->count();
                $indicadoresMinimos[$categoria] = [...$this->evaluarMeta($metaDiaria, $ventasDiariasEncargado[$categoria], $diasEsperados, $diasConDatos, $diasParciales),
                    'minimo' => $minimos[$categoria],
                    'agenciasIncumplidas' => $minimos[$categoria] === null ? null : $agenciasIncumplidas[$categoria],
                    'evaluados' => $minimos[$categoria] === null ? 0 : $evaluados,
                    'cumplen' => $minimos[$categoria] === null ? null : $cumplen[$categoria],
                    'porcentaje' => $minimos[$categoria] !== null && $evaluados > 0 ? round($cumplen[$categoria] / $evaluados * 100, 1) : null,
                    'brecha' => $minimos[$categoria] === null ? null : round($brechas[$categoria], 2)];
            }
            $respuesta['encargados'][] = ['id' => $encargado->id, 'nombre' => trim($encargado->nombre.' '.$encargado->apellido),
                'terminales' => $detalle, 'ventas' => $totales, 'total' => array_sum($totales), 'minimos' => $indicadoresMinimos,
                'horarios' => ['evaluados' => $evaluadosHorario, 'cumplen' => $cumplenHorario,
                    'porcentaje' => $evaluadosHorario ? round($cumplenHorario / $evaluadosHorario * 100, 1) : null,
                    'tardanzas' => $tardanzas, 'cierresAnticipados' => $cierresAnticipados, 'sinHorario' => $sinHorario]];
        }

        return $respuesta;
    }

    /**
     * @param  array<string, float|int>  $ventasDiarias
     * @param  array<int, string>  $diasConDatos
     * @return array<string, float|int|null>
     */
    private function evaluarMeta(?float $metaDiaria, array $ventasDiarias, int $diasPeriodo, array $diasConDatos, int $diasParciales = 0): array
    {
        $diasCumplidos = $metaDiaria === null ? null : count(array_filter($diasConDatos,
            fn (string $dia): bool => ($ventasDiarias[$dia] ?? 0) >= $metaDiaria));

        return $this->resumirMeta($metaDiaria, array_sum($ventasDiarias), $diasCumplidos, $diasPeriodo, count($diasConDatos), $diasParciales);
    }

    /** @return array<string, float|int|null> */
    private function resumirMeta(?float $metaDiaria, float $venta, ?int $diasCumplidos, int $diasPeriodo, int $diasConDatos, int $diasParciales = 0): array
    {
        $metaPeriodo = $metaDiaria === null ? null : round($metaDiaria * $diasPeriodo, 2);

        return [
            'metaDiaria' => $metaDiaria,
            'metaPeriodo' => $metaPeriodo,
            'diasCumplidos' => $diasCumplidos,
            'diasIncumplidos' => $diasCumplidos === null ? null : $diasConDatos - $diasCumplidos,
            'diasSinDatos' => max(0, $diasPeriodo - $diasConDatos - $diasParciales),
            'diasParciales' => $diasParciales,
            'faltante' => $metaPeriodo === null ? null : round(max(0, $metaPeriodo - $venta), 2),
            'avanceMeta' => $metaPeriodo !== null && $metaPeriodo > 0 ? round($venta / $metaPeriodo * 100, 1) : null,
        ];
    }

    /** @param array<string, mixed> $filtros
     * @param  array<int, string>  $terminales
     * @return array<string, array<string, int>>
     */
    private function horariosPorTerminal(CarbonImmutable $desde, CarbonImmutable $hasta, array $filtros, array $terminales): array
    {
        $resumen = [];
        $permitidas = array_fill_keys($terminales, true);
        for ($dia = $desde; $dia->lessThanOrEqualTo($hasta); $dia = $dia->addDay()) {
            $registros = $this->controlHorario->consultar([
                'desde' => $dia->toDateString(), 'hasta' => $dia->toDateString(), 'sistema' => 'lotobet',
                'empresa' => $filtros['empresa'] ?? null, 'ruta' => $filtros['ruta'] ?? null,
                'terminales' => $terminales, 'solo_configurados' => true, 'entrada' => '00:00', 'salida' => '23:59',
            ]);
            foreach ($registros as $registro) {
                $terminal = $this->terminal($registro['terminal']);
                if (! isset($permitidas[$terminal])) {
                    continue;
                }
                $resumen[$terminal] ??= ['evaluados' => 0, 'cumplen' => 0, 'tardanzas' => 0, 'cierresAnticipados' => 0, 'sinHorario' => 0];
                if (($registro['horario_tipo'] ?? 'general') === 'general') {
                    $resumen[$terminal]['sinHorario']++;

                    continue;
                }
                $entrada = $registro['minutos_entrada'];
                $salida = $registro['minutos_salida'];
                if ($entrada === null || $salida === null) {
                    continue;
                }
                $resumen[$terminal]['evaluados']++;
                $resumen[$terminal]['cumplen'] += $entrada <= 0 && $salida >= 0 ? 1 : 0;
                $resumen[$terminal]['tardanzas'] += $entrada > 0 ? 1 : 0;
                $resumen[$terminal]['cierresAnticipados'] += $salida < 0 ? 1 : 0;
            }
        }

        return $resumen;
    }

    private function terminal(mixed $terminal): string
    {
        return ltrim(trim((string) $terminal), '0') ?: '0';
    }
}
