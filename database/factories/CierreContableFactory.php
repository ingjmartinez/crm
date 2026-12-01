<?php

namespace Database\Factories;

use App\Models\CierreContable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CierreContable>
 */
class CierreContableFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => '168', 'mes' => '2026-11-01', 'revision' => 1,
            'estado' => 'pendiente', 'motivo' => 'Cierre mensual revisado',
            'creado_por' => 1, 'confirmado_en' => now(),
        ];
    }
}
