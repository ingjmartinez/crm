<?php

namespace Database\Seeders;

use App\Models\BiEncargadoConfiguracion;
use Illuminate\Database\Seeder;

class BiEncargadoConfiguracionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        BiEncargadoConfiguracion::query()->firstOrCreate(['id' => 1], [
            'tradicional' => 7000, 'no_tradicional' => 3500, 'recargas' => 1000,
        ]);
    }
}
