<?php

namespace App\Services\Bi;

use App\Services\GastosRentabilidadAgencia;
use Carbon\CarbonImmutable;

class MetasRentabilidadEncargados
{
    public function __construct(private readonly GastosRentabilidadAgencia $gastos) {}

    /**
     * Usa la columna gastos_fijos de V2 (incluye R20) sin duplicar gastos por
     * producto. Cada mes conserva sus gastos y días calendario. Recargas sigue
     * almacenada para reactivaciones, pero no participa en esta evaluación.
     *
     * @param  array<string, mixed>  $reporte
     * @param  iterable<\App\Models\BiEncargadoDia>  $dias
     * @return array<string, mixed>
     */
    public function aplicar(array $reporte, iterable $dias, CarbonImmutable $desde, CarbonImmutable $hasta, int $pago, bool $incluirDias = false, ?array $distribucion = null): array
    {
        $terminales = collect($reporte['encargados'])->flatMap(fn (array $encargado): array => $encargado['terminales'])->pluck('terminal')->unique()->values();
        $bases = [];
        $r20 = $terminales->isEmpty() ? 0.0 : $this->gastos->r20Global();
        for ($mes = $desde->startOfMonth(); $mes->lessThanOrEqualTo($hasta); $mes = $mes->addMonth()) {
            $gastos = $this->gastos->consultar($terminales, $mes, $mes->endOfMonth(), true);
            foreach ($terminales as $terminal) {
                $bases[$terminal][$mes->format('Y-m')] = (float) ($gastos->get($terminal)['gastos_fijos'] ?? 0) + $r20;
            }
        }
        $metas = [];
        $diariosEncargado = [];
        foreach ($reporte['encargados'] as $encargado) {
            foreach ($encargado['terminales'] as $terminal) {
                $metas[$terminal['terminal']] = $this->iniciar($bases[$terminal['terminal']] ?? [], $desde, $hasta, $pago);
                if ($distribucion !== null) {
                    $metas[$terminal['terminal']]['productos'] = $this->productos($metas[$terminal['terminal']], $distribucion);
                }
            }
            $diariosEncargado[$encargado['id']] = [];
        }
        foreach ($dias as $dia) {
            $fecha = $dia->fecha->toDateString();
            $mes = $dia->fecha->format('Y-m');
            $conDatos = $dia->con_ventas;
            $ventas = $dia->ventas;
            foreach ($reporte['encargados'] as $encargado) {
                $ventaEncargado = 0.0;
                $metaEncargado = 0.0;
                $baseCompleta = true;
                $ventasProductosEncargado = ['tradicional' => 0.0, 'no_tradicional' => 0.0];
                foreach ($encargado['terminales'] as $terminal) {
                    $numero = $terminal['terminal'];
                    $clave = ltrim(trim($numero), '0') ?: '0';
                    $venta = (float) ($ventas[$clave]['tradicional'] ?? 0) + (float) ($ventas[$clave]['no_tradicional'] ?? 0);
                    $base = $bases[$numero][$mes] ?? 0;
                    $metaDiaria = $base > 0 ? $base / (1 - $pago / 100) / $dia->fecha->daysInMonth : null;
                    $cumple = $conDatos && $metaDiaria !== null ? $venta + 0.000001 >= $metaDiaria : null;
                    $productosDia = [];
                    if ($distribucion !== null) {
                        foreach ($distribucion as $producto => $porcentaje) {
                            $monto = (float) ($ventas[$clave][$producto] ?? 0);
                            $metaProducto = $metaDiaria === null ? null : $metaDiaria * $porcentaje / 100;
                            $cumpleProducto = $conDatos && $metaProducto !== null && $porcentaje > 0 ? $monto + 0.000001 >= $metaProducto : null;
                            $metas[$numero]['productos'][$producto]['diasCumplidos'] += $cumpleProducto === true ? 1 : 0;
                            $metas[$numero]['productos'][$producto]['diasIncumplidos'] += $cumpleProducto === false ? 1 : 0;
                            $metas[$numero]['productos'][$producto]['diasSinDatos'] += ! $conDatos ? 1 : 0;
                            $productosDia[$producto] = ['venta' => $conDatos ? $monto : null, 'meta' => $metaProducto,
                                'cumple' => $cumpleProducto, 'exigible' => $porcentaje > 0];
                            $ventasProductosEncargado[$producto] += $monto;
                        }
                        $cumple = $conDatos && $metaDiaria !== null
                            ? ! collect($productosDia)->contains(fn (array $producto): bool => $producto['exigible'] && $producto['cumple'] !== true)
                            : null;
                    }
                    $metas[$numero]['diasCumplidos'] += $cumple === true ? 1 : 0;
                    $metas[$numero]['diasIncumplidos'] += $cumple === false ? 1 : 0;
                    $metas[$numero]['diasSinDatos'] += ! $conDatos ? 1 : 0;
                    $metas[$numero]['diasSinGastos'] += $metaDiaria === null ? 1 : 0;
                    if ($incluirDias) {
                        $metas[$numero]['dias'][] = ['fecha' => $fecha, 'venta' => $conDatos ? $venta : null,
                            'meta' => $metaDiaria, 'cumple' => $cumple, 'con_datos' => $conDatos, 'productos' => $productosDia];
                    }
                    $ventaEncargado += $venta;
                    $metaEncargado += $metaDiaria ?? 0;
                    $baseCompleta = $baseCompleta && $metaDiaria !== null;
                }
                $cumpleEncargado = $conDatos && $baseCompleta ? $ventaEncargado + 0.000001 >= $metaEncargado : null;
                $cumplenProductos = [];
                if ($distribucion !== null) {
                    foreach ($distribucion as $producto => $porcentaje) {
                        $cumplenProductos[$producto] = $conDatos && $baseCompleta && $porcentaje > 0
                            ? $metaEncargado * $porcentaje / 100 <= $ventasProductosEncargado[$producto] + 0.000001 : null;
                    }
                    $cumpleEncargado = $conDatos && $baseCompleta
                        ? ! collect($distribucion)->contains(fn (float|int $porcentaje, string $producto): bool => $porcentaje > 0 && $cumplenProductos[$producto] !== true)
                        : null;
                }
                $diariosEncargado[$encargado['id']][] = ['conDatos' => $conDatos, 'conGastos' => $baseCompleta,
                    'cumple' => $cumpleEncargado, 'productos' => $cumplenProductos];
            }
        }
        foreach ($reporte['encargados'] as &$encargado) {
            $resumen = $this->vacio();
            foreach ($encargado['terminales'] as &$terminal) {
                $terminal['rentabilidad'] = $this->finalizar($metas[$terminal['terminal']], $terminal['total'], $pago, $terminal['ventas'] ?? []);
                foreach (['gastosFijos', 'gastosFijosPeriodo', 'metaPeriodo'] as $campo) {
                    $resumen[$campo] += $metas[$terminal['terminal']][$campo];
                }
                $resumen['baseCompleta'] = $resumen['baseCompleta'] && $metas[$terminal['terminal']]['baseCompleta'];
                $resumen['agenciasSinGastos'] += ! $metas[$terminal['terminal']]['baseCompleta'] ? 1 : 0;
                $resumen['agenciasIncumplidas'] += $metas[$terminal['terminal']]['diasIncumplidos'] > 0 ? 1 : 0;
            }
            unset($terminal);
            if ($distribucion !== null) {
                $resumen['productos'] = $this->productos($resumen, $distribucion);
            }
            foreach ($diariosEncargado[$encargado['id']] as $dia) {
                $resumen['diasCumplidos'] += $dia['cumple'] === true ? 1 : 0;
                $resumen['diasIncumplidos'] += $dia['cumple'] === false ? 1 : 0;
                $resumen['diasSinDatos'] += ! $dia['conDatos'] ? 1 : 0;
                $resumen['diasSinGastos'] += ! $dia['conGastos'] ? 1 : 0;
                foreach ($dia['productos'] as $producto => $cumple) {
                    $resumen['productos'][$producto]['diasCumplidos'] += $cumple === true ? 1 : 0;
                    $resumen['productos'][$producto]['diasIncumplidos'] += $cumple === false ? 1 : 0;
                    $resumen['productos'][$producto]['diasSinDatos'] += ! $dia['conDatos'] ? 1 : 0;
                }
            }
            $resumen['metaDiaria'] = $reporte['diasEsperados'] > 0 ? $resumen['metaPeriodo'] / $reporte['diasEsperados'] : null;
            if ($distribucion !== null) {
                foreach ($distribucion as $producto => $porcentaje) {
                    $resumen['productos'][$producto]['metaDiaria'] = $resumen['metaDiaria'] === null ? null : $resumen['metaDiaria'] * $porcentaje / 100;
                }
            }
            $encargado['rentabilidad'] = $this->finalizar($resumen, $encargado['total'], $pago, $encargado['ventas'] ?? []);
        }
        unset($encargado);

        return [...$reporte, 'evaluacion' => 'rentabilidad', 'porcentajePago' => $pago, 'distribucion' => $distribucion,
            'formula' => 'Meta mensual = gastos fijos ÷ (1 − pago / 100). Meta diaria = meta mensual ÷ días del mes. Gastos fijos incluye R20, igual que Rentabilidad V2.'];
    }

    /** @return array<string, mixed> */
    private function vacio(): array
    {
        return ['gastosFijos' => 0.0, 'gastosFijosPeriodo' => 0.0, 'metaPeriodo' => 0.0, 'metaDiaria' => null,
            'baseCompleta' => true, 'diasCumplidos' => 0, 'diasIncumplidos' => 0, 'diasSinDatos' => 0,
            'diasSinGastos' => 0, 'agenciasSinGastos' => 0, 'agenciasIncumplidas' => 0];
    }

    /** @param array<string, float> $bases
     * @return array<string, mixed>
     */
    private function iniciar(array $bases, CarbonImmutable $desde, CarbonImmutable $hasta, int $pago): array
    {
        $meta = $this->vacio();
        $meta['gastosFijos'] = array_sum($bases);
        for ($dia = $desde; $dia->lessThanOrEqualTo($hasta); $dia = $dia->addDay()) {
            $base = $bases[$dia->format('Y-m')] ?? 0;
            $meta['baseCompleta'] = $meta['baseCompleta'] && $base > 0;
            $meta['gastosFijosPeriodo'] += $base / $dia->daysInMonth;
            $meta['metaPeriodo'] += $base / (1 - $pago / 100) / $dia->daysInMonth;
        }
        $cantidad = $desde->lessThanOrEqualTo($hasta) ? (int) $desde->diffInDays($hasta) + 1 : 0;
        $meta['metaDiaria'] = $cantidad > 0 ? $meta['metaPeriodo'] / $cantidad : null;

        return $meta;
    }

    /** @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    private function finalizar(array $meta, float $venta, int $pago, array $ventasProductos = []): array
    {
        $meta['venta'] = $venta;
        $meta['aporte'] = $venta * (1 - $pago / 100);
        $meta['avanceMeta'] = $meta['baseCompleta'] && $meta['metaPeriodo'] > 0 ? $venta / $meta['metaPeriodo'] * 100 : null;
        $meta['faltante'] = $meta['baseCompleta'] ? max(0, $meta['metaPeriodo'] - $venta) : null;
        if (isset($meta['productos'])) {
            $faltante = 0.0;
            foreach ($meta['productos'] as $producto => &$indicador) {
                $indicador['venta'] = (float) ($ventasProductos[$producto] ?? 0);
                $indicador['faltante'] = $meta['baseCompleta'] ? max(0, $indicador['metaPeriodo'] - $indicador['venta']) : null;
                $indicador['avanceMeta'] = $meta['baseCompleta'] && $indicador['metaPeriodo'] > 0 ? $indicador['venta'] / $indicador['metaPeriodo'] * 100 : null;
                $faltante += $indicador['faltante'] ?? 0;
                if (! $meta['baseCompleta']) {
                    $indicador['metaDiaria'] = null;
                    $indicador['metaPeriodo'] = null;
                }
            }
            unset($indicador);
            $meta['faltante'] = $meta['baseCompleta'] ? $faltante : null;
            $meta['avanceMeta'] = $meta['baseCompleta'] && $meta['metaPeriodo'] > 0 ? max(0, ($meta['metaPeriodo'] - $faltante) / $meta['metaPeriodo'] * 100) : null;
        }
        if (! $meta['baseCompleta']) {
            $meta['metaPeriodo'] = null;
            $meta['metaDiaria'] = null;
        }

        return $meta;
    }

    /**
     * Reparte una sola meta: las cuotas suman 100% y un excedente de un producto
     * no compensa el faltante del otro. Una cuota de 0% no exige venta.
     * Reactivar Recargas exige ampliar también el reparto persistido en
     * BiEncargadoConfiguracion, su validación de suma 100% y las ventas por producto.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, float>  $distribucion
     * @return array<string, array<string, float|int|bool|null>>
     */
    private function productos(array $meta, array $distribucion): array
    {
        $productos = [];
        foreach ($distribucion as $producto => $porcentaje) {
            $productos[$producto] = ['porcentaje' => $porcentaje, 'exigible' => $porcentaje > 0,
                'metaDiaria' => $meta['metaDiaria'] === null ? null : $meta['metaDiaria'] * $porcentaje / 100,
                'metaPeriodo' => $meta['metaPeriodo'] * $porcentaje / 100,
                'diasCumplidos' => 0, 'diasIncumplidos' => 0, 'diasSinDatos' => 0];
        }

        return $productos;
    }
}
