<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermisionConfigEspecialidadesSeeder extends Seeder
{
    /**
     * Crea los permisos del módulo de Especialidades en Configuración y los asigna al rol Administrador.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'config.especialidades.index',
            'config.especialidades.create',
            'config.especialidades.edit',
            'config.especialidades.destroy',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate([
                'name' => $perm,
                'guard_name' => 'web',
            ]);
        }

        $admin = Role::where('name', 'Administrador')->first();
        if ($admin) {
            $admin->givePermissionTo($permissions);
        }
    }
}
