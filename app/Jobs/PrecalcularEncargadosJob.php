<?php

namespace App\Jobs;

use App\Services\Bi\PrecalculoEncargados;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrecalcularEncargadosJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public int $timeout = 3600;

    public int $uniqueFor = 7200;

    public int $tries = 2;

    public function __construct(public string $desde, public string $hasta, public bool $forzar = false)
    {
        $this->onQueue('bi-encargados');
        $this->onConnection('bi-encargados');
    }

    public function uniqueId(): string
    {
        return $this->desde.':'.$this->hasta.':'.(int) $this->forzar;
    }

    /**
     * Execute the job.
     */
    public function handle(PrecalculoEncargados $precalculo): void
    {
        $precalculo->generarRango(CarbonImmutable::parse($this->desde), CarbonImmutable::parse($this->hasta), $this->forzar);
    }
}
