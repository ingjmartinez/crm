<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Zona extends Model
{
    /** @use HasFactory<\Database\Factories\ZonaFactory> */
    use HasFactory;

    protected $fillable = ['nombre', 'zona_encargado_id'];

    public function encargado(): BelongsTo
    {
        return $this->belongsTo(ZonaEncargado::class, 'zona_encargado_id');
    }

    public function agencias(): BelongsToMany
    {
        return $this->belongsToMany(Agencia::class, 'zona_encargado_agencia', 'zona_encargado_id', 'agencia_id', 'zona_encargado_id')->withTimestamps();
    }
}
