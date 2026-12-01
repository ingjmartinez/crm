<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CierreContableDetalle extends Model
{
    use HasFactory;

    protected $table = 'cierre_contable_detalles';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['centros' => 'array', 'gasto_fijo' => 'decimal:2', 'r20' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function cierreContable(): BelongsTo
    {
        return $this->belongsTo(CierreContable::class);
    }
}
