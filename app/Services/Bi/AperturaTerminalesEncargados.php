<?php

namespace App\Services\Bi;

use App\Models\Asistencia;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AperturaTerminalesEncargados
{
    /** @param iterable<array<string, mixed>> $terminales
     * @return array<string, mixed>
     */
    public function consultar(CarbonImmutable $fecha, iterable $terminales): array
    {
        $terminales = collect($terminales)->unique(fn (array $fila): string => $this->clave($fila['terminal']))->values();
        $disponible = Schema::hasTable('asistencias_bet');
        $entradas = [];
        if ($disponible && $terminales->isNotEmpty()) {
            $claves = $terminales->map(fn (array $fila): string => $this->clave($fila['terminal']))->all();
            $filas = Asistencia::query()->where('fecha', $fecha->toDateString())
                ->whereRaw('CAST(agencia_id AS UNSIGNED) IN ('.implode(',', array_fill(0, count($claves), '?')).')', $claves)
                ->whereNotNull('primer_login')->get(['agencia_id', 'primer_login']);
            foreach ($filas as $fila) {
                try {
                    $valor = trim((string) $fila->primer_login);
                    if ($valor === '') {
                        continue;
                    }
                    $entrada = CarbonImmutable::parse(preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $valor) ? $fecha->toDateString().' '.$valor : $valor);
                } catch (Throwable) {
                    continue;
                }
                if (! $entrada->isSameDay($fecha) || ($fecha->isToday() && $entrada->isFuture())) {
                    continue;
                }
                $clave = $this->clave($fila->agencia_id);
                if (! isset($entradas[$clave]) || $entrada->lessThan($entradas[$clave])) {
                    $entradas[$clave] = $entrada;
                }
            }
        }
        $detalle = $terminales->map(function (array $terminal) use ($entradas, $fecha, $disponible): array {
            $entrada = $entradas[$this->clave($terminal['terminal'])] ?? null;

            return [...$terminal, 'entrada' => $entrada?->toDateTimeString(), 'estado' => ! $disponible ? 'sin_datos' : ($entrada === null ? 'sin_ponche' : ($entrada <= $fecha->startOfDay()->setTime(7, 15) ? 'cumple' : 'tarde'))];
        })->all();

        return $this->resumir($fecha, $detalle, $disponible);
    }

    /** @param array<int, array<string, mixed>> $detalle
     * @return array<string, mixed>
     */
    public function resumir(CarbonImmutable $fecha, array $detalle, bool $disponible = true): array
    {
        $filas = collect($detalle);
        $evaluados = $filas->count();
        $cumplen = $filas->where('estado', 'cumple')->count();

        return ['fecha' => $fecha->toDateString(), 'evaluados' => $evaluados, 'cumplen' => $cumplen,
            'tardanzas' => $filas->where('estado', 'tarde')->count(), 'sinPonche' => $filas->where('estado', 'sin_ponche')->count(),
            'porcentaje' => $disponible && $evaluados ? round($cumplen / $evaluados * 100, 1) : null,
            'disponible' => $disponible, 'parcial' => $fecha->isToday(), 'detalle' => $detalle];
    }

    private function clave(mixed $terminal): string
    {
        return ltrim(trim((string) $terminal), '0') ?: '0';
    }
}
