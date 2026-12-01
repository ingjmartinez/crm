<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CierreContable extends Model
{
    use HasFactory;

    protected $table = 'cierres_contables';

    protected $guarded = ['id'];

    protected $hidden = ['clasificaciones'];

    protected function casts(): array
    {
        return ['mes' => 'date', 'confirmado_en' => 'datetime', 'calculado_en' => 'datetime',
            'publicado_en' => 'datetime', 'clasificaciones' => 'array', 'r20' => 'decimal:2', 'total' => 'decimal:2'];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(CierreContableDetalle::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function publicador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publicado_por');
    }
}
