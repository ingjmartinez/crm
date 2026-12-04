<?php

namespace App\Services;

use App\Models\Empleado;
use App\Models\User;
use App\Models\UsuarioEmpleado;
use App\Models\UsuarioEmpleadoAuditoria;
use App\Models\ZonaEncargado;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

class VincularUsuarioEmpleado
{
    public function asignarEnEncargado(User $actor, int $encargadoId, int $empleadoEsperadoId, ?int $usuarioId, ?int $usuarioAnteriorId): ?UsuarioEmpleado
    {
        abort_unless($actor->hasRole('superadmin'), 403);

        return UsuarioEmpleado::query()->getConnection()->transaction(function () use ($actor, $encargadoId, $empleadoEsperadoId, $usuarioId, $usuarioAnteriorId): ?UsuarioEmpleado {
            $encargado = ZonaEncargado::query()->lockForUpdate()->findOrFail($encargadoId);
            if ($encargado->puesto !== 'encargado' || ! $encargado->empleado_id || (int) $encargado->empleado_id !== $empleadoEsperadoId) {
                throw ValidationException::withMessages(['user_id' => 'El empleado del encargado cambió. Actualice la pantalla antes de vincular la cuenta.']);
            }
            $actual = UsuarioEmpleado::query()->where('empleado_id', $empleadoEsperadoId)->lockForUpdate()->first();
            if ($actual?->user_id !== $usuarioAnteriorId) {
                throw ValidationException::withMessages(['user_id' => 'La cuenta vinculada cambió. Actualice la pantalla antes de continuar.']);
            }
            if ($actual && $actual->user_id !== $usuarioId) {
                $this->desvincular($actor, $actual->user_id, $empleadoEsperadoId, 'Cuenta actualizada desde la tabla de Zona encargados.');
            }

            return $usuarioId === null ? null : $this->vincular($actor, $usuarioId, $empleadoEsperadoId, true);
        }, 3);
    }

    public function vincular(User $actor, int $usuarioId, int $empleadoId, bool $habilitarIncidencias = false): UsuarioEmpleado
    {
        abort_unless($actor->hasRole('superadmin'), 403);

        return UsuarioEmpleado::query()->getConnection()->transaction(function () use ($actor, $usuarioId, $empleadoId, $habilitarIncidencias): UsuarioEmpleado {
            $usuario = User::query()->lockForUpdate()->findOrFail($usuarioId);
            $empleado = Empleado::query()->activos()->lockForUpdate()->find($empleadoId);
            if ($empleado === null) {
                throw ValidationException::withMessages(['empleado_id' => 'Seleccione un empleado activo de la maestra.']);
            }
            $anterior = UsuarioEmpleado::query()->where('user_id', $usuarioId)->first();
            if ($anterior && $anterior->empleado_id !== $empleadoId) {
                throw ValidationException::withMessages(['user_id' => 'Esta cuenta ya tiene un empleado vinculado. Desvincúlelo antes de cambiarlo.']);
            }
            if (UsuarioEmpleado::query()->where('empleado_id', $empleadoId)->where('user_id', '<>', $usuarioId)->exists()) {
                throw ValidationException::withMessages(['empleado_id' => 'Este empleado ya tiene otra cuenta vinculada.']);
            }
            if ($habilitarIncidencias && ! ZonaEncargado::query()->where('empleado_id', $empleadoId)->where('puesto', 'encargado')->exists()) {
                throw ValidationException::withMessages(['habilitar_incidencias' => 'El empleado debe estar registrado como encargado para habilitar este acceso.']);
            }
            $vinculo = UsuarioEmpleado::query()->firstOrCreate(['user_id' => $usuarioId], ['empleado_id' => $empleadoId]);
            if ($vinculo->wasRecentlyCreated) {
                $this->registrar($actor, $usuario, $empleado, 'vincular', 'Vinculación confirmada por el superadministrador.');
            }
            if ($habilitarIncidencias) {
                $usuario->givePermissionTo([
                    Permission::findOrCreate('bi.incidencias.view', 'web'),
                    Permission::findOrCreate('bi.incidencias.report', 'web'),
                ]);
            }

            return $vinculo;
        });
    }

    public function desvincular(User $actor, int $usuarioId, int $empleadoId, string $motivo): void
    {
        abort_unless($actor->hasRole('superadmin'), 403);
        UsuarioEmpleado::query()->getConnection()->transaction(function () use ($actor, $usuarioId, $empleadoId, $motivo): void {
            $usuario = User::query()->lockForUpdate()->findOrFail($usuarioId);
            $vinculo = UsuarioEmpleado::query()->with('empleado')->where('user_id', $usuarioId)->lockForUpdate()->firstOrFail();
            if ($vinculo->empleado_id !== $empleadoId) {
                throw ValidationException::withMessages(['empleado_id' => 'La vinculación cambió. Actualice la pantalla antes de continuar.']);
            }
            $this->registrar($actor, $usuario, $vinculo->empleado, 'desvincular', $motivo, $vinculo->empleado_id);
            $vinculo->delete();
        });
    }

    private function registrar(User $actor, User $usuario, ?Empleado $empleado, string $accion, string $motivo, ?int $empleadoId = null): void
    {
        UsuarioEmpleadoAuditoria::query()->create(['user_id' => $usuario->id, 'empleado_id' => $empleado?->id ?? $empleadoId, 'actor_id' => $actor->id,
            'actor_nombre' => $actor->name,
            'usuario_nombre' => $usuario->name, 'empleado_nombre' => $empleado ? trim($empleado->nombres.' '.$empleado->apellidos) : 'Empleado no disponible (ID '.$empleadoId.')',
            'empresa' => (string) $empleado?->companyid, 'codigo_empleado' => (string) $empleado?->empleadoid,
            'accion' => $accion, 'motivo' => $motivo, 'created_at' => now()]);
    }
}
