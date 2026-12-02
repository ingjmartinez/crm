<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BiEncargadoUsuario extends Model
{
    protected $guarded = ['id'];

    public function encargado(): BelongsTo
    {
        return $this->belongsTo(ZonaEncargado::class, 'encargado_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
