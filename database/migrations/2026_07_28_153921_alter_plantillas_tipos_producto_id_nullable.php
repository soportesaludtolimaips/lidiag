<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Garantiza que la columna producto_id exista como nullable con FK a config_productos en config_plantillas_tipos.
     *
     * Flujo del proceso:
     * 1. Si producto_id ya existe, la modifica a bigint unsigned nullable.
     * 2. Si no existe (migración inicial 2025_03_27_145619 la tenía comentada), la crea nullable después de id.
     * 3. Asegura la llave foránea hacia config_productos(id) si aún no existe.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function up(): void
    {
        if (! Schema::hasTable("config_plantillas_tipos")) {
            return;
        }

        if (Schema::hasColumn("config_plantillas_tipos", "producto_id")) {
            Schema::table("config_plantillas_tipos", function (Blueprint $table) {
                $table->unsignedBigInteger("producto_id")->nullable()->change();
            });
        } else {
            Schema::table("config_plantillas_tipos", function (Blueprint $table) {
                $table->unsignedBigInteger("producto_id")->nullable()->after("id");
            });
        }

        $hasFk = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'config_plantillas_tipos'
               AND COLUMN_NAME = 'producto_id'
               AND REFERENCED_TABLE_NAME = 'config_productos'
             LIMIT 1"
        ));

        if (! $hasFk && Schema::hasTable("config_productos")) {
            Schema::table("config_plantillas_tipos", function (Blueprint $table) {
                $table->foreign("producto_id")->references("id")->on("config_productos");
            });
        }
    }

    /**
     * Revierte el cambio sobre producto_id en config_plantillas_tipos si la columna existe y no contiene nulos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function down(): void
    {
        if (Schema::hasTable("config_plantillas_tipos") && Schema::hasColumn("config_plantillas_tipos", "producto_id")) {
            $nullCount = DB::table("config_plantillas_tipos")->whereNull("producto_id")->count();
            if ($nullCount === 0) {
                Schema::table("config_plantillas_tipos", function (Blueprint $table) {
                    $table->unsignedBigInteger("producto_id")->nullable(false)->change();
                });
            }
        }
    }
};
