<?php

namespace App\Console\Commands;

use App\Services\Bi\SeguimientoSemanalEncargados;
use Illuminate\Console\Command;

class CapturarSeguimientoEncargados extends Command
{
    protected $signature = 'bi:capturar-seguimiento-encargados';

    protected $description = 'Congela asignaciones y ventas por hora para el seguimiento semanal de encargados';

    public function handle(SeguimientoSemanalEncargados $seguimiento): int
    {
        $cantidad = $seguimiento->capturar();
        $this->info("Encargados capturados: {$cantidad}.");

        return self::SUCCESS;
    }
}
