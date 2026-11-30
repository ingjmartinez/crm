<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Agencia extends Model
{
    use HasFactory;

    protected $table = 'agencias';

    protected $primaryKey = 'id';

    protected $fillable = [
        'agencia',
        'nombre_agencia',
        'terminal',
        'horario_am',
        'horario_pm',
        'sistema',
        'empresa',
        'ciudad',
        'zona',
        'ruta',
        'operador',
        'coordinador',
        'estatus',
        'aplica_incentivo',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'estatus' => 'integer',
        'aplica_incentivo' => 'boolean',
    ];

    public function scopeLotobet(Builder $query): Builder
    {
        return $query->where(function (Builder $sistema): void {
            $sistema->whereRaw('UPPER(TRIM(sistema)) = ?', ['LOTOBET'])
                ->orWhere(function (Builder $sinSistema): void {
                    $sinSistema->whereNull('sistema')
                        ->whereRaw('UPPER(TRIM(empresa)) = ?', ['GRUPO JOSELITO']);
                });
        });
    }

    public function encargadosZona(): BelongsToMany
    {
        return $this->belongsToMany(ZonaEncargado::class, 'zona_encargado_agencia', 'agencia_id', 'zona_encargado_id')->withTimestamps();
    }

    public function coordinadoresOperadores()
    {
        return $this->belongsToMany(
            CoordinadorOperador::class,
            'coordinador_operador_agencia',
            'agencia_id',
            'coordinador_operador_id'
        )->withTimestamps();
    }

    public function acuerdosComision()
    {
        return $this->belongsToMany(
            AcuerdoComision::class,
            'comision_acuerdo_agencia',
            'agencia_id',
            'comision_acuerdo_id'
        )->withTimestamps();
    }

    public function horarios()
    {
        return $this->hasMany(AgenciaHorario::class);
    }

    public function legalContratos(): HasMany
    {
        return $this->hasMany(LegalContrato::class);
    }
}
