<?php

namespace App\Services\Bi;

use Carbon\CarbonImmutable;

class MetasRentabilidadEncargados
{
    public function __construct(private readonly BasesGastosCierre $gastos) {}

    /**
     * Usa la columna gastos_fijos de V2 (incluye R20) sin duplicar gastos por
     * producto. La última base publicada se prorratea por los días de cada mes. Recargas sigue
     * almacenada para reactivaciones, pero no participa en esta evaluación.
     *
     * @param  array<string, mixed>  $reporte
     * @param  iterable<\App\Models\BiEncargadoDia>  $dias
     * @return array<string, mixed>
     */
    public function aplicar(array $reporte, iterable $dias, CarbonImmutable $desde, CarbonImmutable $hasta, int $pago, bool $incluirDias = false, ?array $distribucion = null): array
    {
        $agencias = collect($reporte['encargados'])->flatMap(fn (array $encargado): array => $encargado['terminales'])->unique('id')->values();
        $fuente = $this->gastos->consultar($agencias, $desde, $hasta);
        $bases = $fuente['bases'];
        $metas = [];
        $diariosEncargado = [];
        foreach ($reporte['encargados'] as $encargado) {
            foreach ($encargado['terminales'] as $terminal) {
                $metas[$terminal['id']] = $this->iniciar($bases[$terminal['id']] ?? [], $desde, $hasta, $pago);
                if ($distribucion !== null) {
                    $metas[$terminal['id']]['productos'] = $this->productos($metas[$terminal['id']], $distribucion);
                }
            }
            $diariosEncargado[$encargado['id']] = [];
        }
        foreach ($dias as $dia) {
            $fecha = $dia->fecha->toDateString();
            $mes = $dia->fecha->format('Y-m');
            $conDatos = $dia->con_ventas;
            $parcial = (bool) $dia->parcial;
            $ventas = $dia->ventas;
            foreach ($reporte['encargados'] as $encargado) {
                $ventaEncargado = 0.0;
                $metaEncargado = 0.0;
                $baseCompleta = true;
                $ventasProductosEncargado = ['tradicional' => 0.0, 'no_tradicional' => 0.0];
                foreach ($encargado['terminales'] as $terminal) {
                    $numero = $terminal['id'];
                    $clave = ltrim(trim((string) $terminal['terminal']), '0') ?: '0';
                    $venta = (float) ($ventas[$clave]['tradicional'] ?? 0) + (float) ($ventas[$clave]['no_tradicional'] ?? 0);
                    $base = $bases[$numero][$mes] ?? 0;
                    $metaDiaria = isset($bases[$numero][$mes]) ? $base / (1 - $pago / 100) / $dia->fecha->daysInMonth : null;
                    $cumple = $conDatos && ! $parcial && $metaDiaria !== null ? $venta + 0.000001 >= $metaDiaria : null;
                    $productosDia = [];
                    if ($distribucion !== null) {
                        foreach ($distribucion as $producto => $porcentaje) {
                            $monto = (float) ($ventas[$clave][$producto] ?? 0);
                            $metaProducto = $metaDiaria === null ? null : $metaDiaria * $porcentaje / 100;
                            $cumpleProducto = $conDatos && ! $parcial && $metaProducto !== null && $porcentaje > 0 ? $monto + 0.000001 >= $metaProducto : null;
                            $metas[$numero]['productos'][$producto]['diasCumplidos'] += $cumpleProducto === true ? 1 : 0;
                            $metas[$numero]['productos'][$producto]['diasIncumplidos'] += $cumpleProducto === false ? 1 : 0;
                            $metas[$numero]['productos'][$producto]['diasSinDatos'] += ! $conDatos && ! $parcial ? 1 : 0;
                            $metas[$numero]['productos'][$producto]['diasParciales'] += $parcial ? 1 : 0;
                            $productosDia[$producto] = ['venta' => $conDatos ? $monto : null, 'meta' => $metaProducto,
                                'cumple' => $cumpleProducto, 'exigible' => $porcentaje > 0];
                            $ventasProductosEncargado[$producto] += $monto;
                        }
                        $cumple = $conDatos && ! $parcial && $metaDiaria !== null
                            ? ! collect($productosDia)->contains(fn (array $producto): bool => $producto['exigible'] && $producto['cumple'] !== true)
                            : null;
                    }
                    $metas[$numero]['diasCumplidos'] += $cumple === true ? 1 : 0;
                    $metas[$numero]['diasIncumplidos'] += $cumple === false ? 1 : 0;
                    $metas[$numero]['diasSinDatos'] += ! $conDatos && ! $parcial ? 1 : 0;
                    $metas[$numero]['diasSinGastos'] += $metaDiaria === null && ! $parcial ? 1 : 0;
                    $metas[$numero]['diasParciales'] += $parcial ? 1 : 0;
                    if ($incluirDias) {
                        $metas[$numero]['dias'][] = ['fecha' => $fecha, 'venta' => $conDatos ? $venta : null,
                            'meta' => $metaDiaria, 'cumple' => $cumple, 'con_datos' => $conDatos, 'parcial' => $parcial, 'productos' => $productosDia];
                    }
                    $ventaEncargado += $venta;
                    $metaEncargado += $metaDiaria ?? 0;
                    $baseCompleta = $baseCompleta && $metaDiaria !== null;
                }
                $cumpleEncargado = $conDatos && ! $parcial && $baseCompleta ? $ventaEncargado + 0.000001 >= $metaEncargado : null;
                $cumplenProductos = [];
                if ($distribucion !== null) {
                    foreach ($distribucion as $producto => $porcentaje) {
                        $cumplenProductos[$producto] = $conDatos && ! $parcial && $baseCompleta && $porcentaje > 0
                            ? $metaEncargado * $porcentaje / 100 <= $ventasProductosEncargado[$producto] + 0.000001 : null;
                    }
                    $cumpleEncargado = $conDatos && ! $parcial && $baseCompleta
                        ? ! collect($distribucion)->contains(fn (float|int $porcentaje, string $producto): bool => $porcentaje > 0 && $cumplenProductos[$producto] !== true)
                        : null;
                }
                $diariosEncargado[$encargado['id']][] = ['conDatos' => $conDatos, 'conGastos' => $baseCompleta, 'parcial' => $parcial,
                    'cumple' => $cumpleEncargado, 'productos' => $cumplenProductos];
            }
        }
        foreach ($reporte['encargados'] as &$encargado) {
            $resumen = $this->vacio();
            foreach ($encargado['terminales'] as &$terminal) {
                $terminal['rentabilidad'] = $this->finalizar($metas[$terminal['id']], $terminal['total'], $pago, $terminal['ventas'] ?? []);
                foreach (['gastosFijos', 'gastosFijosPeriodo', 'metaPeriodo'] as $campo) {
                    $resumen[$campo] += $metas[$terminal['id']][$campo];
                }
                $resumen['baseCompleta'] = $resumen['baseCompleta'] && $metas[$terminal['id']]['baseCompleta'];
                $resumen['agenciasSinGastos'] += ! $metas[$terminal['id']]['baseCompleta'] ? 1 : 0;
                $resumen['agenciasIncumplidas'] += $metas[$terminal['id']]['diasIncumplidos'] > 0 ? 1 : 0;
            }
            unset($terminal);
            if ($distribucion !== null) {
                $resumen['productos'] = $this->productos($resumen, $distribucion);
            }
            foreach ($diariosEncargado[$encargado['id']] as $dia) {
                $resumen['diasCumplidos'] += $dia['cumple'] === true ? 1 : 0;
                $resumen['diasIncumplidos'] += $dia['cumple'] === false ? 1 : 0;
                $resumen['diasSinDatos'] += ! $dia['conDatos'] && ! $dia['parcial'] ? 1 : 0;
                $resumen['diasSinGastos'] += ! $dia['conGastos'] && ! $dia['parcial'] ? 1 : 0;
                $resumen['diasParciales'] += $dia['parcial'] ? 1 : 0;
                foreach ($dia['productos'] as $producto => $cumple) {
                    $resumen['productos'][$producto]['diasCumplidos'] += $cumple === true ? 1 : 0;
                    $resumen['productos'][$producto]['diasIncumplidos'] += $cumple === false ? 1 : 0;
                    $resumen['productos'][$producto]['diasSinDatos'] += ! $dia['conDatos'] && ! $dia['parcial'] ? 1 : 0;
                    $resumen['productos'][$producto]['diasParciales'] += $dia['parcial'] ? 1 : 0;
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

        return [...$reporte, 'evaluacion' => 'rentabilidad', 'porcentajePago' => $pago, 'distribucion' => $distribucion, 'baseGastos' => $fuente['referencia'],
            'formula' => 'Meta mensual = gastos fijos del cierre publicado ÷ (1 − pago / 100). Meta diaria = meta mensual ÷ días del mes evaluado. La base incluye el R20 guardado en el cierre.'];
    }

    /** @return array<string, mixed> */
    private function vacio(): array
    {
        return ['gastosFijos' => 0.0, 'gastosFijosPeriodo' => 0.0, 'metaPeriodo' => 0.0, 'metaDiaria' => null,
            'baseCompleta' => true, 'diasCumplidos' => 0, 'diasIncumplidos' => 0, 'diasSinDatos' => 0,
            'diasSinGastos' => 0, 'agenciasSinGastos' => 0, 'agenciasIncumplidas' => 0, 'diasParciales' => 0];
    }

    /** @param array<string, float> $bases
     * @return array<string, mixed>
     */
    private function iniciar(array $bases, CarbonImmutable $desde, CarbonImmutable $hasta, int $pago): array
    {
        $meta = $this->vacio();
        $meta['gastosFijos'] = $bases === [] ? 0.0 : (float) reset($bases);
        for ($dia = $desde; $dia->lessThanOrEqualTo($hasta); $dia = $dia->addDay()) {
            $base = $bases[$dia->format('Y-m')] ?? 0;
            $meta['baseCompleta'] = $meta['baseCompleta'] && isset($bases[$dia->format('Y-m')]);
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
                'diasCumplidos' => 0, 'diasIncumplidos' => 0, 'diasSinDatos' => 0, 'diasParciales' => 0];
        }

        return $productos;
    }
}
