<?php

namespace Database\Factories;

use App\Models\BiEncargadoConfiguracion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BiEncargadoConfiguracion>
 */
class BiEncargadoConfiguracionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tradicional' => 7000,
            'no_tradicional' => 3500,
            'recargas' => 1000,
        ];
    }
}
