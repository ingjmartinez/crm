<?php

namespace Database\Factories;

use App\Models\IncidenciaTerminal;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<IncidenciaTerminal> */
class IncidenciaTerminalFactory extends Factory
{
    public function definition(): array
    {
        return ['agencia_id' => 1, 'encargado_id' => 1, 'terminal' => '12', 'agencia_nombre' => 'Agencia Centro',
            'encargado_nombre' => 'Encargado', 'empresa' => 'Grupo Joselito', 'ruta' => 'Ruta 1', 'motivo' => 'sin_internet',
            'observacion' => fake()->sentence(), 'inicio_en' => now()->subHour(), 'estado' => 'reportada', 'abierta' => 1];
    }
}
