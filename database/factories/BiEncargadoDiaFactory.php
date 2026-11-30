<?php

namespace Database\Factories;

use App\Models\BiEncargadoDia;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BiEncargadoDia>
 */
class BiEncargadoDiaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'fecha' => fake()->unique()->date(),
            'ventas' => [],
            'horarios' => [],
            'con_ventas' => false,
            'version_horarios' => hash('sha256', '[]'),
            'calculado_en' => now(),
        ];
    }
}
