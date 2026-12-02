<?php

namespace Database\Factories;

use App\Models\Empleado;
use App\Models\User;
use App\Models\UsuarioEmpleado;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsuarioEmpleado> */
class UsuarioEmpleadoFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'empleado_id' => Empleado::factory()];
    }
}
