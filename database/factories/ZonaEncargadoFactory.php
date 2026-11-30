<?php

namespace Database\Factories;

use App\Models\ZonaEncargado;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ZonaEncargado>
 */
class ZonaEncargadoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'correo' => fake()->safeEmail(),
            'cedula' => fake()->unique()->numerify('###########'),
            'telefono' => fake()->numerify('809#######'),
            'puesto' => 'encargado',
        ];
    }
}
