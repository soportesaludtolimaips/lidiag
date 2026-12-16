<?php

namespace Database\Seeders\Seguridad;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Crea o sincroniza de forma idempotente los roles y permisos base del sistema.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $rol1 = Role::firstOrCreate(["name" => "Administrador", "guard_name" => "web"]);
        $rol2 = Role::firstOrCreate(["name" => "Medico", "guard_name" => "web"]);
        $rol3 = Role::firstOrCreate(["name" => "Administrativo", "guard_name" => "web"]);
        $rol4 = Role::firstOrCreate(["name" => "Transcriptor", "guard_name" => "web"]);
        $rol5 = Role::firstOrCreate(["name" => "Estadistico", "guard_name" => "web"]);

        $permisos = [
            // Seguridad
            "seguridad.usuarios.index" => [$rol1],
            "seguridad.usuarios.create" => [$rol1],
            "seguridad.usuarios.edit" => [$rol1],
            "seguridad.usuarios.show" => [$rol1],
            "seguridad.usuarios.destroy" => [$rol1],

            "seguridad.roles.index" => [$rol1],
            "seguridad.roles.create" => [$rol1],
            "seguridad.roles.edit" => [$rol1],
            "seguridad.roles.show" => [$rol1],
            "seguridad.roles.destroy" => [$rol1],

            // Configuración
            "config.admin.salud.index" => [$rol1],
            "config.admin.salud.create" => [$rol1],
            "config.admin.salud.edit" => [$rol1],
            "config.admin.salud.destroy" => [$rol1],

            "config.diagnosticos.index" => [$rol1],
            "config.diagnosticos.create" => [$rol1],
            "config.diagnosticos.edit" => [$rol1],
            "config.diagnosticos.destroy" => [$rol1],

            "config.prioridades.index" => [$rol1],
            "config.prioridades.create" => [$rol1],
            "config.prioridades.edit" => [$rol1],
            "config.prioridades.destroy" => [$rol1],

            "config.productos.index" => [$rol1],
            "config.productos.create" => [$rol1],
            "config.productos.edit" => [$rol1],
            "config.productos.destroy" => [$rol1],

            "config.sedes.index" => [$rol1, $rol3, $rol4, $rol5],
            "config.sedes.create" => [$rol1],
            "config.sedes.edit" => [$rol1],
            "config.sedes.destroy" => [$rol1],

            "config.servicio.citas.index" => [$rol1, $rol3, $rol4, $rol5],
            "config.servicio.citas.create" => [$rol1],
            "config.servicio.citas.edit" => [$rol1],
            "config.servicio.citas.destroy" => [$rol1],

            // Estudios
            "estudio.asignar" => [$rol1, $rol3, $rol4],
            "estudio.transcribir" => [$rol1, $rol3, $rol4],
            "estudio.leerEstudio" => [$rol2],
            "estudios.notificar.index" => [$rol3, $rol4],

            // Reportes
            "reportes.indicadores" => [$rol1, $rol5],
            "reportes.detallados" => [$rol1, $rol5],
        ];

        foreach ($permisos as $nombre => $roles) {
            $perm = Permission::firstOrCreate([
                "name" => $nombre,
                "guard_name" => "web",
            ]);

            if ($perm->name !== $nombre) {
                $perm->update(["name" => $nombre]);
            }

            $perm->syncRoles($roles);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
