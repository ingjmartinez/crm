<?php

namespace App\Console\Commands;

use App\Models\VtUsuarioBet;
use App\Services\Bi\PrecalculoEncargados;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class PrecalcularEncargadosBi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bi:precalcular-encargados {--desde= : Fecha inicial YYYY-MM-DD} {--hasta= : Fecha final YYYY-MM-DD} {--forzar : Actualizar días ya preparados}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Precalcula ventas y horarios diarios de encargados para consultas inmediatas';

    /**
     * Execute the console command.
     */
    public function handle(PrecalculoEncargados $precalculo): int
    {
        if ((bool) $this->option('desde') !== (bool) $this->option('hasta')) {
            $this->error('Indique --desde y --hasta juntos.');

            return self::FAILURE;
        }
        try {
            $inicioTexto = (string) ($this->option('desde') ?: VtUsuarioBet::query()->min('fecha') ?: CarbonImmutable::yesterday()->toDateString());
            $finTexto = (string) ($this->option('hasta') ?: CarbonImmutable::yesterday()->toDateString());
            $desde = CarbonImmutable::createFromFormat('!Y-m-d', $inicioTexto);
            $hasta = CarbonImmutable::createFromFormat('!Y-m-d', $finTexto);
            if ($desde === false || $hasta === false || $desde->toDateString() !== $inicioTexto || $hasta->toDateString() !== $finTexto || $desde->greaterThan($hasta) || $hasta->greaterThanOrEqualTo(CarbonImmutable::today())) {
                $this->error('Indique un rango válido de días cerrados.');

                return self::FAILURE;
            }
        } catch (Throwable) {
            $this->error('Las fechas deben tener el formato YYYY-MM-DD.');

            return self::FAILURE;
        }
        $lock = Cache::lock('bi:encargados:precalcular', 7200);
        if (! $lock->get()) {
            $this->info('Ya hay un precálculo en ejecución.');

            return self::SUCCESS;
        }
        try {
            $progreso = function (string $fecha, int $cantidad): void {
                if ($cantidad % 30 === 0 || $cantidad === 1) {
                    $this->info($fecha.': '.$cantidad.' días preparados.');
                }
            };
            if (! $this->option('desde') && ! $this->option('forzar')) {
                $precalculo->generarRango(CarbonImmutable::yesterday()->subDays(6), CarbonImmutable::yesterday(), true);
            }
            $cantidad = $precalculo->generarRango($desde, $hasta, (bool) $this->option('forzar'), $progreso);
            $this->info('Precálculo terminado: '.$cantidad.' días preparados.');

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
