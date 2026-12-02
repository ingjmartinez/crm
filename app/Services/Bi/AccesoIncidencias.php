<?php

namespace App\Services\Bi;

use App\Models\IncidenciaTerminal;
use App\Models\User;
use App\Models\ZonaEncargado;
use Illuminate\Database\Eloquent\Builder;

class AccesoIncidencias
{
    public function encargadoId(User $usuario): ?int
    {
        $empleado = $usuario->empleado()->activos()->first(['empleados.id']);

        return $empleado ? ZonaEncargado::query()->where('empleado_id', $empleado->id)->where('puesto', 'encargado')->value('id') : null;
    }

    public function encargados(User $usuario): Builder
    {
        return ZonaEncargado::query()->where('puesto', 'encargado')->whereNotNull('empleado_id')
            ->when(! $usuario->can('bi.incidencias.manage'), fn (Builder $query) => $query->whereKey($this->encargadoId($usuario) ?? 0));
    }

    public function incidencias(User $usuario): Builder
    {
        return IncidenciaTerminal::query()->when(! $usuario->can('bi.incidencias.manage'),
            fn (Builder $query) => $query->where('encargado_id', $this->encargadoId($usuario) ?? 0));
    }
}
