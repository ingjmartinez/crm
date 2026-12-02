<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IncidenciaTerminal extends Model
{
    use HasFactory;

    protected $table = 'incidencia_terminales';

    protected $guarded = ['id'];

    protected $hidden = ['evidencia_path'];

    public const MOTIVOS = ['sin_internet' => 'Sin internet', 'sin_energia' => 'Sin energía', 'equipo_averiado' => 'Equipo averiado', 'local_cerrado' => 'Local cerrado', 'otro' => 'Otro'];

    public const ESTADOS = ['reportada' => 'Reportada', 'en_atencion' => 'En atención', 'requiere_informacion' => 'Requiere información', 'solucion_reportada' => 'Solución reportada', 'resuelta' => 'Resuelta', 'rechazada' => 'Rechazada'];

    protected function casts(): array
    {
        return ['inicio_en' => 'immutable_datetime', 'cerrada_en' => 'immutable_datetime', 'abierta' => 'integer'];
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(IncidenciaTerminalEvento::class, 'incidencia_id')->orderBy('id');
    }
}
