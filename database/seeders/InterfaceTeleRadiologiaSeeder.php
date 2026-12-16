<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class InterfaceTeleRadiologiaSeeder extends Seeder
{
    /**
     * Registra de forma idempotente los permisos de la interfaz de teleradiología.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permisos = [
            "tele.ragiologia.index",
            "tele.ragiologia.enviar",
            "tele.ragiologia.transcribir",
        ];

        foreach ($permisos as $nombre) {
            $perm = Permission::firstOrCreate([
                "name" => $nombre,
                "guard_name" => "web",
            ]);
            $perm->assignRole(["Administrador", "Transcriptor"]);
        }
    }
}
