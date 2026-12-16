<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermisionEstudiosSeeder extends Seeder
{
    /**
     * Registra y sincroniza de forma idempotente los permisos del módulo de Estudios.
     *
     * Flujo del proceso:
     * 1. Limpia la caché de Spatie Permissions.
     * 2. Registra los permisos canónicos de listado, lectura, transcripción, asignación y productos,
     *    corrigiendo diferencias de mayúsculas/minúsculas heredadas en colaciones case-insensitive de MySQL.
     * 3. Asigna de forma idempotente los permisos a los roles correspondientes.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $todosPermisos = [
            "estudio.index",
            "estudio.asignar",
            "estudio.transcribir",
            "estudio.leer",
            "estudio.leerEstudio",
            "estudio.productos",
            "estudios.notificar.index",
            "estudios.reporteLectura.index",
        ];

        $casingUpdated = false;
        foreach ($todosPermisos as $permiso) {
            $perm = Permission::firstOrCreate([
                "name" => $permiso,
                "guard_name" => "web",
            ]);

            if ($perm->name !== $permiso) {
                $perm->update(["name" => $permiso]);
                $casingUpdated = true;
            }
        }

        if ($casingUpdated) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        $rolesPermisos = [
            "Administrador" => $todosPermisos,
            "Administrativo" => [
                "estudio.index",
                "estudio.asignar",
                "estudio.transcribir",
                "estudio.productos",
                "estudios.notificar.index",
                "estudios.reporteLectura.index",
            ],
            "Transcriptor RX" => [
                "estudio.index",
                "estudio.asignar",
                "estudio.transcribir",
                "estudio.productos",
                "estudios.notificar.index",
                "estudios.reporteLectura.index",
            ],
            "Medico" => [
                "estudio.leer",
                "estudio.leerEstudio",
            ],
            "Estadistico" => [
                "estudios.notificar.index",
                "estudios.reporteLectura.index",
            ],
        ];

        foreach ($rolesPermisos as $rolNombre => $listaPermisos) {
            $rol = Role::where("name", $rolNombre)->where("guard_name", "web")->first();
            if ($rol) {
                $rol->givePermissionTo($listaPermisos);
            }
        }
    }
}
