<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CentroDeCosto extends Model
{
    public const EMPRESAS_VALIDAS = ['168', '169'];

    protected $table = 'centros_de_costo';

    protected $fillable = [
        'id_centro_costo',
        'company_id',
        'descripcion',
        'cuenta',
        'cuenta_ruta_id',
        'inactivo',
        'id_grupo',
        'id_sub_grupo',
        'id_division',
        'id_sociedad',
        'id_viejo',
        'ocultar',
        'id_centro_costo_resumir_en',
        'com_recarga',
        'gasto_vta_tradicional',
        'varios_locales',
        'aplica_para_ponderar',
        'valor_ponderar',
        'creado_por',
        'fecha_grabado',
        'modificado_por',
        'fecha_modificado',
        'atributos',
    ];

    protected $casts = [
        'id_centro_costo' => 'integer',
        'inactivo' => 'boolean',
        'ocultar' => 'boolean',
        'com_recarga' => 'boolean',
        'gasto_vta_tradicional' => 'boolean',
        'varios_locales' => 'boolean',
        'aplica_para_ponderar' => 'boolean',
        'valor_ponderar' => 'decimal:4',
        'fecha_grabado' => 'datetime',
        'fecha_modificado' => 'datetime',
        'atributos' => 'array',
    ];

    protected $appends = ['activo'];

    public function cuentaRuta(): BelongsTo
    {
        return $this->belongsTo(CuentaContable::class, 'cuenta_ruta_id');
    }

    public function getActivoAttribute(): bool
    {
        return ! $this->inactivo;
    }

    public function esCentroGeneralRuta(): bool
    {
        if ($this->inactivo || $this->ocultar) {
            return false;
        }
        $rutaId = CentroCostoCuentaRuta::claveRuta($this->id_grupo);
        $descripcion = mb_strtoupper(ltrim((string) $this->descripcion));
        if ($rutaId !== '' && (str_starts_with($descripcion, 'GRUPO:')
            || (str_starts_with($descripcion, 'GRUPO ') && trim((string) $this->id_viejo) === ''))) {
            return true;
        }

        return ctype_digit($rutaId) && (int) $rutaId > 0
            && trim((string) $this->id_viejo) === ''
            && trim((string) $this->id_sub_grupo) === '';
    }

    public function scopeEmpresa(Builder $query, ?string $empresa): Builder
    {
        $empresa = trim((string) $empresa);

        if ($empresa === '' || $empresa === 'todas') {
            return $query;
        }

        if (! in_array($empresa, self::EMPRESAS_VALIDAS, true)) {
            return $query->whereRaw('1 = 0');
        }

        // Soporta valores historicos como "168-Consorcio..." y valor limpio "168".
        return $query->whereRaw("LEFT(TRIM(COALESCE(company_id, '')), 3) = ?", [$empresa]);
    }
}
