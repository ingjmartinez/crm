<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class BiEncargadoSeguimientoDia extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function fecha(): Attribute
    {
        return Attribute::make(set: fn (string|\DateTimeInterface $fecha): string => CarbonImmutable::parse($fecha)->toDateString());
    }

    protected function casts(): array
    {
        return ['fecha' => 'immutable_date', 'terminales' => 'array', 'ventas' => 'float', 'sin_ventas' => 'integer', 'hora' => 'integer', 'capturado_en' => 'immutable_datetime'];
    }
}
