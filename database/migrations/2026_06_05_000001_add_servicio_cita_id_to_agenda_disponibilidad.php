<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega o normaliza la columna servicio_id en agenda_disponibilidad apuntando a config_servicios.
     *
     * Flujo del proceso:
     * 1. Si servicio_id no existe, la crea como bigint unsigned nullable después de sede_id.
     * 2. Si ya existe (creada por 2026_01_22_115857 hacia config_modulos o por backup previo),
     *    elimina cualquier FK que no apunte a config_servicios y garantiza que sea nullable.
     * 3. Crea de forma idempotente el índice y la llave foránea hacia config_servicios(id).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function up(): void
    {
        if (! Schema::hasColumn("agenda_disponibilidad", "servicio_id")) {
            Schema::table("agenda_disponibilidad", function (Blueprint $table) {
                $table->unsignedBigInteger("servicio_id")->nullable()->after("sede_id");
            });
        } else {
            $existingFks = DB::select(
                "SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'agenda_disponibilidad'
                   AND COLUMN_NAME = 'servicio_id'
                   AND REFERENCED_TABLE_NAME IS NOT NULL"
            );

            foreach ($existingFks as $fk) {
                if ($fk->REFERENCED_TABLE_NAME !== "config_servicios") {
                    DB::statement("ALTER TABLE `agenda_disponibilidad` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
            }

            DB::statement("ALTER TABLE `agenda_disponibilidad` MODIFY `servicio_id` BIGINT UNSIGNED NULL");

            if (Schema::hasTable("config_servicios")) {
                DB::statement(
                    "UPDATE `agenda_disponibilidad`
                     SET `servicio_id` = NULL
                     WHERE `servicio_id` IS NOT NULL
                       AND `servicio_id` NOT IN (SELECT `id` FROM `config_servicios`)"
                );
            }
        }

        $hasIndex = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND INDEX_NAME = 'agenda_disponibilidad_servicio_id_index'
             LIMIT 1"
        ));

        if (! $hasIndex) {
            Schema::table("agenda_disponibilidad", function (Blueprint $table) {
                $table->index("servicio_id");
            });
        }

        $hasTargetFk = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND COLUMN_NAME = 'servicio_id'
               AND REFERENCED_TABLE_NAME = 'config_servicios'
             LIMIT 1"
        ));

        if (! $hasTargetFk && Schema::hasTable("config_servicios")) {
            Schema::table("agenda_disponibilidad", function (Blueprint $table) {
                $table->foreign("servicio_id")->references("id")->on("config_servicios");
            });
        }

        $hasLegacyFkIndex = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND INDEX_NAME = 'agenda_disponibilidad_servicio_id_foreign'
             LIMIT 1"
        ));

        $fkNamedLegacy = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND CONSTRAINT_NAME = 'agenda_disponibilidad_servicio_id_foreign'
               AND REFERENCED_TABLE_NAME IS NOT NULL
             LIMIT 1"
        ));

        if ($hasLegacyFkIndex && ! $fkNamedLegacy) {
            DB::statement("ALTER TABLE `agenda_disponibilidad` DROP INDEX `agenda_disponibilidad_servicio_id_foreign`");
        }
    }

    /**
     * Revierte los cambios sobre servicio_id en agenda_disponibilidad de forma segura.
     *
     * Flujo del proceso:
     * 1. Elimina cualquier llave foránea asociada a servicio_id si existe.
     * 2. Elimina el índice agenda_disponibilidad_servicio_id_index si existe.
     * 3. Elimina la columna servicio_id si existe.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function down(): void
    {
        if (! Schema::hasTable("agenda_disponibilidad") || ! Schema::hasColumn("agenda_disponibilidad", "servicio_id")) {
            return;
        }

        $existingFks = DB::select(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND COLUMN_NAME = 'servicio_id'
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );

        foreach ($existingFks as $fk) {
            DB::statement("ALTER TABLE `agenda_disponibilidad` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        $hasIndex = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'agenda_disponibilidad'
               AND INDEX_NAME = 'agenda_disponibilidad_servicio_id_index'
             LIMIT 1"
        ));

        if ($hasIndex) {
            Schema::table("agenda_disponibilidad", function (Blueprint $table) {
                $table->dropIndex(["servicio_id"]);
            });
        }

        Schema::table("agenda_disponibilidad", function (Blueprint $table) {
            $table->dropColumn("servicio_id");
        });
    }
};
