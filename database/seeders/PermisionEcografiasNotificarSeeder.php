<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermisionEcografiasNotificarSeeder extends Seeder
{
    /**
     * Registra y sincroniza de forma idempotente el permiso de notificación de reportes de ecografías.
     *
     * Flujo del proceso:
     * 1. Limpia la caché de permisos de Spatie Permissions.
     * 2. Garantiza la existencia de los roles autorizados (incluyendo `Estadistico` y `Ecografias Transriptor`).
     * 3. Crea de forma idempotente el permiso `ecografias.notificar` para el guard `web`.
     * 4. Sincroniza los roles autorizados exclusivamente sobre este permiso sin alterar otros permisos existentes.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $roles = [
            "Administrador",
            "Administrativo",
            "Transcriptor",
            "Estadistico",
            "Ecografias Transriptor",
        ];

        foreach ($roles as $roleName) {
            Role::findOrCreate($roleName, "web");
        }

        $permiso = Permission::firstOrCreate([
            "name" => "ecografias.notificar",
            "guard_name" => "web",
        ]);

        $permiso->syncRoles($roles);
    }
}
