<?php

namespace App\Services\Bi;

use App\Jobs\PrecalcularEncargadosJob;
use App\Models\Agencia;
use App\Models\BiEncargadoConfiguracion;
use App\Models\BiEncargadoDia;
use App\Models\BiHorario;
use App\Models\BiVentaDia;
use App\Models\VtUsuarioBet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\LazyCollection;

class PrecalculoEncargados
{
    public function __construct(private readonly ClasificarVentaBi $clasificador, private readonly ControlHorario $controlHorario) {}

    public function versionHorarios(): string
    {
        return hash('sha256', BiHorario::query()->orderBy('id')->get(['clave', 'entrada', 'salida'])->toJson());
    }

    public function generarDia(CarbonImmutable $dia, ?string $version = null): BiEncargadoDia
    {
        return Cache::lock('bi:encargados:dia:'.$dia->toDateString(), 600)->block(10, function () use ($dia, $version): BiEncargadoDia {
            $ventas = [];
            $filas = VtUsuarioBet::query()->where('fecha', '>=', $dia->toDateString())->where('fecha', '<', $dia->addDay()->toDateString())
                ->select('agencia_id', 'producto_id', 'tipo')->selectRaw('SUM(monto) AS venta')
                ->groupBy('agencia_id', 'producto_id', 'tipo')->toBase()->get();
            foreach ($filas as $fila) {
                $terminal = ltrim(trim((string) $fila->agencia_id), '0') ?: '0';
                $categoria = $this->clasificador->categoria((array) $fila);
                $ventas[$terminal][$categoria] = ($ventas[$terminal][$categoria] ?? 0) + (float) $fila->venta;
            }
            unset($filas);
            $horarios = [];
            foreach ($this->controlHorario->consultar(['desde' => $dia->toDateString(), 'hasta' => $dia->toDateString(),
                'sistema' => 'lotobet', 'solo_configurados' => true, 'entrada' => '00:00', 'salida' => '23:59']) as $registro) {
                $terminal = ltrim(trim((string) $registro['terminal']), '0') ?: '0';
                $horarios[$terminal] ??= ['evaluados' => 0, 'cumplen' => 0, 'tardanzas' => 0, 'cierresAnticipados' => 0, 'sinHorario' => 0];
                if (($registro['horario_tipo'] ?? 'general') === 'general') {
                    $horarios[$terminal]['sinHorario']++;

                    continue;
                }
                $entrada = $registro['minutos_entrada'];
                $salida = $registro['minutos_salida'];
                if ($entrada === null || $salida === null) {
                    continue;
                }
                $horarios[$terminal]['evaluados']++;
                $horarios[$terminal]['cumplen'] += $entrada <= 0 && $salida >= 0 ? 1 : 0;
                $horarios[$terminal]['tardanzas'] += $entrada > 0 ? 1 : 0;
                $horarios[$terminal]['cierresAnticipados'] += $salida < 0 ? 1 : 0;
            }

            return BiEncargadoDia::query()->updateOrCreate(['fecha' => $dia->toDateString()], [
                'ventas' => $ventas, 'horarios' => $horarios, 'con_ventas' => $ventas !== [] || BiVentaDia::query()->where('fecha', $dia->toDateString())->where('registros', '>', 0)->exists(),
                'version_horarios' => $version ?? $this->versionHorarios(), 'calculado_en' => now(),
            ]);
        });
    }

    /** @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function detalle(array $filtros): array
    {
        $agencia = Agencia::query()->where('estatus', 1)
            ->when($filtros['empresa'] ?? null, fn (Builder $query, string $empresa) => $query->where('empresa', $empresa))
            ->when($filtros['ruta'] ?? null, fn (Builder $query, string $ruta) => $query->where('ruta', $ruta))
            ->whereHas('encargadosZona', fn (Builder $query) => $query->where('puesto', 'encargado')->whereNotNull('empleado_id')
                ->when($filtros['encargado_id'] ?? null, fn (Builder $query, int|string $id) => $query->whereKey($id)))
            ->findOrFail($filtros['agencia_id']);
        $desde = CarbonImmutable::parse($filtros['desde']);
        $hasta = CarbonImmutable::parse($filtros['hasta'])->min(! empty($filtros['incluir_hoy']) ? CarbonImmutable::today() : CarbonImmutable::yesterday());
        $cerradoHasta = $hasta->min(CarbonImmutable::yesterday());
        $consulta = BiEncargadoDia::query()->whereBetween('fecha', [$desde->toDateString(), $cerradoHasta->toDateString()]);
        $metadatos = (clone $consulta)->get(['id', 'version_horarios']);
        $esperados = $desde->lessThanOrEqualTo($hasta) ? (int) $desde->diffInDays($hasta) + 1 : 0;
        $cerradosEsperados = $desde->lessThanOrEqualTo($cerradoHasta) ? (int) $desde->diffInDays($cerradoHasta) + 1 : 0;
        $version = $this->versionHorarios();
        if ($metadatos->count() !== $cerradosEsperados || $metadatos->contains(fn (BiEncargadoDia $dia): bool => $dia->version_horarios !== $version)) {
            return $this->periodoPendiente($desde, $cerradoHasta);
        }
        $hoy = $hasta->isToday() && $desde->lessThanOrEqualTo($hasta) ? app(LecturaEncargadosHoy::class)->consultar() : null;
        $terminal = ltrim(trim((string) $agencia->terminal), '0') ?: '0';
        $porFecha = [];
        foreach ($this->lecturasPeriodo($consulta, $hoy) as $dia) {
            $porFecha[$dia->fecha->toDateString()] = ['con_datos' => $dia->con_ventas, 'ventas' => $dia->ventas[$terminal] ?? [], 'parcial' => (bool) $dia->parcial];
        }
        $minimos = BiEncargadoConfiguracion::minimosCompartidos();
        $pago = BiEncargadoConfiguracion::query()->find(1)?->porcentaje_pago;
        $distribucion = BiEncargadoConfiguracion::distribucionCompartida();
        $productos = [];
        /** Recargas se conserva en los datos diarios; su reactivación se documenta en RendimientoEncargados::CATEGORIAS. */
        foreach (['tradicional' => 'Tradicional', 'no_tradicional' => 'No tradicional'] as $key => $nombre) {
            $minimo = $pago === null ? $minimos[$key] : null;
            $dias = [];
            for ($fecha = $desde; $fecha->lessThanOrEqualTo($hasta); $fecha = $fecha->addDay()) {
                $dato = $porFecha[$fecha->toDateString()];
                $venta = $dato['con_datos'] ? (float) ($dato['ventas'][$key] ?? 0) : null;
                $dias[] = ['fecha' => $fecha->toDateString(), 'etiqueta' => $fecha->locale('es')->translatedFormat('D d'),
                    'venta' => $venta, 'cumple' => $dato['parcial'] || $venta === null || $minimo === null ? null : $venta >= $minimo,
                    'con_datos' => $dato['con_datos'], 'parcial' => $dato['parcial']];
            }
            $productos[] = ['key' => $key, 'nombre' => $nombre, 'meta_diaria' => $minimo, 'dias' => $dias,
                'ventas' => array_column($dias, 'venta'), 'total_ventas' => array_sum(array_column($dias, 'venta')),
                'dias_cumplidos' => count(array_filter($dias, fn (array $dia): bool => $dia['cumple'] === true)),
                'dias_no_cumplidos' => count(array_filter($dias, fn (array $dia): bool => $dia['cumple'] === false)),
                'dias_sin_datos' => count(array_filter($dias, fn (array $dia): bool => ! $dia['con_datos'] && ! $dia['parcial']))];
        }

        $finanzas = [];
        if ($pago !== null) {
            $venta = array_sum(array_column($productos, 'total_ventas'));
            $ventasProductos = array_column($productos, 'total_ventas', 'key');
            $evaluacion = app(MetasRentabilidadEncargados::class)->aplicar(['diasEsperados' => $esperados,
                'encargados' => [['id' => 0, 'total' => $venta, 'ventas' => $ventasProductos,
                    'terminales' => [['id' => $agencia->id, 'empresa' => $agencia->empresa, 'terminal' => (string) $agencia->terminal, 'total' => $venta, 'ventas' => $ventasProductos]]]]],
                $this->lecturasPeriodo($consulta, $hoy), $desde, $hasta, $pago, true, $distribucion);
            $finanzas = ['rentabilidad' => $evaluacion['encargados'][0]['terminales'][0]['rentabilidad'],
                'porcentajePago' => $pago, 'formula' => $evaluacion['formula'], 'distribucion' => $distribucion, 'baseGastos' => $evaluacion['baseGastos']];
            if ($distribucion !== null) {
                foreach ($productos as &$producto) {
                    $indicador = $finanzas['rentabilidad']['productos'][$producto['key']];
                    $producto['meta_diaria'] = $indicador['metaDiaria'];
                    $producto['dias_cumplidos'] = $indicador['diasCumplidos'];
                    $producto['dias_no_cumplidos'] = $indicador['diasIncumplidos'];
                    foreach ($producto['dias'] as $indice => &$dia) {
                        $dia['cumple'] = $finanzas['rentabilidad']['dias'][$indice]['productos'][$producto['key']]['cumple'];
                    }
                    unset($dia);
                }
                unset($producto);
            }
        }

        return [...$finanzas, 'estado' => 'listo', 'agencia' => ['id' => $agencia->id, 'terminal' => $agencia->terminal,
            'nombre' => $agencia->nombre_agencia ?: $agencia->agencia, 'empresa' => $agencia->empresa, 'ruta' => $agencia->ruta],
            'periodo' => ['inicio' => $desde->toDateString(), 'fin' => $esperados ? $hasta->toDateString() : null,
                'parcial' => $hoy !== null, 'lecturaHoyEn' => $hoy?->con_ventas ? $hoy->calculado_en->toDateTimeString() : null],
            'productos' => $productos, 'graficoUrl' => asset('libs/apexcharts/apexcharts.min.js')];
    }

    public function generarRango(CarbonImmutable $desde, CarbonImmutable $hasta, bool $forzar = false, ?callable $progreso = null): int
    {
        $version = $this->versionHorarios();
        $existentes = BiEncargadoDia::query()->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])->pluck('version_horarios', 'fecha');
        $cantidad = 0;
        for ($dia = $desde; $dia->lessThanOrEqualTo($hasta); $dia = $dia->addDay()) {
            if (! $forzar && $existentes->get($dia->toDateString()) === $version) {
                continue;
            }
            $this->generarDia($dia, $version);
            $cantidad++;
            if ($progreso !== null) {
                $progreso($dia->toDateString(), $cantidad);
            }
        }

        return $cantidad;
    }

    /** @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function reporte(array $filtros, RendimientoEncargados $rendimiento): array
    {
        $desde = CarbonImmutable::parse($filtros['desde']);
        $hasta = CarbonImmutable::parse($filtros['hasta'])->min(! empty($filtros['incluir_hoy']) ? CarbonImmutable::today() : CarbonImmutable::yesterday());
        $cerradoHasta = $hasta->min(CarbonImmutable::yesterday());
        $minimos = BiEncargadoConfiguracion::minimosCompartidos();
        $pago = BiEncargadoConfiguracion::query()->find(1)?->porcentaje_pago;
        $distribucion = BiEncargadoConfiguracion::distribucionCompartida();
        foreach ($minimos as $categoria => $minimo) {
            $filtros['minimo_'.$categoria] = $minimo;
        }
        $consultaDias = BiEncargadoDia::query()->whereBetween('fecha', [$desde->toDateString(), $cerradoHasta->toDateString()]);
        $dias = (clone $consultaDias)->get(['id', 'fecha', 'version_horarios', 'calculado_en']);
        $esperados = $desde->lessThanOrEqualTo($cerradoHasta) ? (int) $desde->diffInDays($cerradoHasta) + 1 : 0;
        $version = $this->versionHorarios();
        if ($dias->count() !== $esperados || $dias->contains(fn (BiEncargadoDia $dia): bool => $dia->version_horarios !== $version)) {
            return [...$this->periodoPendiente($desde, $cerradoHasta), 'minimos' => $minimos, 'porcentajePago' => $pago, 'distribucion' => $distribucion];
        }

        $hoy = $hasta->isToday() && $desde->lessThanOrEqualTo($hasta) ? app(LecturaEncargadosHoy::class)->consultar() : null;
        $reporte = $rendimiento->consultar($filtros, $this->lecturasPeriodo($consultaDias, $hoy));
        if ($pago !== null) {
            $reporte = app(MetasRentabilidadEncargados::class)->aplicar($reporte, $this->lecturasPeriodo($consultaDias, $hoy), $desde, $hasta, $pago, false, $distribucion);
        }

        return [...$reporte, 'porcentajePago' => $pago, 'estado' => 'listo', 'parcial' => $hoy !== null,
            'lecturaHoyEn' => $hoy?->con_ventas ? $hoy->calculado_en->toDateTimeString() : null,
            'calculadoEn' => $dias->max('calculado_en')?->toDateTimeString()];
    }

    /** @return LazyCollection<int, BiEncargadoDia> */
    private function lecturasPeriodo(Builder $consulta, ?BiEncargadoDia $hoy): LazyCollection
    {
        return (clone $consulta)->orderBy('fecha')->lazy(10)->concat($hoy === null ? [] : [$hoy]);
    }

    /** @return array{estado: string, mensaje: string} */
    private function periodoPendiente(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        if (app()->environment('local')) {
            return ['estado' => 'pendiente_manual',
                'mensaje' => 'Este período necesita actualizarse. Los procesos automáticos están desactivados en local. Usa Recalcular con el período seleccionado (máximo 31 días).'];
        }

        PrecalcularEncargadosJob::dispatch($desde->toDateString(), $hasta->toDateString());

        return ['estado' => 'preparando',
            'mensaje' => 'Preparando este período en segundo plano. La vista se actualizará automáticamente.'];
    }
}
