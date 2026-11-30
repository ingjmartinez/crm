<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BiEncargadoConfiguracion extends Model
{
    /** @use HasFactory<\Database\Factories\BiEncargadoConfiguracionFactory> */
    use HasFactory;

    protected $table = 'bi_encargado_configuraciones';

    protected $fillable = ['id', 'tradicional', 'no_tradicional', 'recargas', 'porcentaje_pago', 'porcentaje_tradicional', 'porcentaje_no_tradicional', 'actualizado_por'];

    protected function casts(): array
    {
        return ['tradicional' => 'decimal:2', 'no_tradicional' => 'decimal:2', 'recargas' => 'decimal:2', 'porcentaje_pago' => 'integer',
            'porcentaje_tradicional' => 'decimal:2', 'porcentaje_no_tradicional' => 'decimal:2'];
    }

    /** @return array{tradicional: float, no_tradicional: float}|null */
    public static function distribucionCompartida(): ?array
    {
        $configuracion = static::query()->find(1);
        if ($configuracion?->porcentaje_tradicional === null || $configuracion?->porcentaje_no_tradicional === null) {
            return null;
        }

        return ['tradicional' => (float) $configuracion->porcentaje_tradicional,
            'no_tradicional' => (float) $configuracion->porcentaje_no_tradicional];
    }

    /** @return array<string, float|null> */
    public static function minimosCompartidos(): array
    {
        $configuracion = static::query()->find(1);
        $minimos = [];
        foreach (['tradicional', 'no_tradicional', 'recargas'] as $categoria) {
            $minimos[$categoria] = $configuracion?->{$categoria} === null ? null : (float) $configuracion->{$categoria};
        }

        return $minimos;
    }
}
