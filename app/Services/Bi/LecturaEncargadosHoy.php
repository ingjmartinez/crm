<?php

namespace App\Services\Bi;

use App\Models\BiEncargadoDia;
use App\Models\BiVentaHora;
use Carbon\CarbonImmutable;

class LecturaEncargadosHoy
{
    public function __construct(private readonly ClasificarVentaBi $clasificador) {}

    public function consultar(): BiEncargadoDia
    {
        $lectura = BiVentaHora::query()->where('fecha', CarbonImmutable::today()->toDateString())
            ->whereBetween('hora', [6, 22])->whereNotNull('productos_terminales')->orderByDesc('hora')
            ->first(['hora', 'productos_terminales', 'capturado_en']);
        $ventas = [];
        foreach ($lectura?->productos_terminales ?? [] as $terminal => $productos) {
            $terminal = ltrim(trim((string) $terminal), '0') ?: '0';
            foreach ($productos as $producto => $monto) {
                $categoria = $this->clasificador->categoria(['producto_id' => (string) $producto]);
                $ventas[$terminal][$categoria] = ($ventas[$terminal][$categoria] ?? 0.0) + (float) $monto;
            }
        }
        $dia = new BiEncargadoDia(['fecha' => CarbonImmutable::today(), 'ventas' => $ventas, 'horarios' => [],
            'con_ventas' => $lectura !== null, 'calculado_en' => $lectura?->capturado_en ?? now()]);
        $dia->setAttribute('parcial', true);

        return $dia;
    }
}
