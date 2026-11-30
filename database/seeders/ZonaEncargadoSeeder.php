<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class ZonaEncargadoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permission = Permission::findOrCreate('zona_encargados.view', 'web');

        foreach (Role::query()->whereIn('name', ['superadmin', 'admin', 'admin2'])->get() as $role) {
            $role->givePermissionTo($permission);
        }
    }
}
