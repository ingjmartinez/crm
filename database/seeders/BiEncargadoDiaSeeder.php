<?php

namespace Database\Seeders;

use App\Services\Bi\PrecalculoEncargados;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class BiEncargadoDiaSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(PrecalculoEncargados $precalculo): void
    {
        $precalculo->generarRango(CarbonImmutable::yesterday(), CarbonImmutable::yesterday());
    }
}
