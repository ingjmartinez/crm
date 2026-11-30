<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BiEncargadoDia extends Model
{
    /** @use HasFactory<\Database\Factories\BiEncargadoDiaFactory> */
    use HasFactory;

    protected $fillable = ['fecha', 'ventas', 'horarios', 'con_ventas', 'version_horarios', 'calculado_en'];

    protected function casts(): array
    {
        return ['fecha' => 'date', 'ventas' => 'array', 'horarios' => 'array', 'con_ventas' => 'boolean', 'calculado_en' => 'datetime'];
    }

    public function setFechaAttribute(string|\DateTimeInterface $value): void
    {
        $this->attributes['fecha'] = \Carbon\CarbonImmutable::parse($value)->toDateString();
    }
}
