<?php

namespace Database\Factories;

use App\Models\CierreContableDetalle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CierreContableDetalle>
 */
class CierreContableDetalleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cierre_contable_id' => \App\Models\CierreContable::factory(),
            'terminal' => (string) fake()->unique()->numberBetween(1, 99999), 'nombre' => fake()->company(),
            'centros' => ['100'], 'gasto_fijo' => 1000, 'r20' => 100, 'total' => 1100,
        ];
    }
}
