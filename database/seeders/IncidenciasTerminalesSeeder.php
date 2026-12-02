<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class IncidenciasTerminalesSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['view', 'report', 'manage', 'link'] as $accion) {
            Permission::findOrCreate('bi.incidencias.'.$accion, 'web');
        }
        foreach (['superadmin', 'admin', 'admin2', 'monitoreo'] as $nombre) {
            $rol = Role::query()->where('name', $nombre)->where('guard_name', 'web')->first();
            if ($rol !== null) {
                $rol->givePermissionTo(['bi.incidencias.view', 'bi.incidencias.report', 'bi.incidencias.manage']);
            }
        }
        Role::query()->where('name', 'superadmin')->where('guard_name', 'web')->first()?->givePermissionTo('bi.incidencias.link');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
