<?php

namespace App\Jobs;

use App\Models\CierreContable;
use App\Services\Contabilidad\CalcularCierreContable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Validation\ValidationException;
use Throwable;

class CalcularCierreContableJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public int $uniqueFor = 7200;

    public function __construct(public int $cierreId)
    {
        $this->onConnection('bi-encargados');
        $this->onQueue('bi-encargados');
    }

    public function uniqueId(): string
    {
        return 'cierre-contable:'.$this->cierreId;
    }

    public function handle(CalcularCierreContable $calculador): void
    {
        $cierre = CierreContable::query()->findOrFail($this->cierreId);
        try {
            $calculador->calcular($cierre);
        } catch (ValidationException $exception) {
            $cierre->update(['estado' => 'fallido', 'error' => implode(' ', $exception->errors()['cierre'] ?? [])]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        CierreContable::query()->whereKey($this->cierreId)->where('estado', 'pendiente')
            ->update(['estado' => 'fallido', 'error' => 'No se pudo completar el cálculo. Revise el registro del servidor y prepare una nueva revisión.']);
    }
}
