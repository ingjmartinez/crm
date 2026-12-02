<?php

namespace Database\Factories;

use App\Models\Empleado;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Empleado> */
class EmpleadoFactory extends Factory
{
    public function definition(): array
    {
        return ['companyid' => '168', 'empleadoid' => (string) fake()->unique()->numberBetween(1000, 9999999),
            'nombres' => fake()->firstName(), 'apellidos' => fake()->lastName(), 'email' => fake()->unique()->safeEmail(),
            'cedula' => fake()->numerify('###########'), 'fechasalida' => null];
    }
}
