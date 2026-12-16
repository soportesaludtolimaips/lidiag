<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Asegura de forma idempotente la columna usua_regis_id y el enum estado en ecografias_productos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function up(): void
    {
        if (! Schema::hasTable("ecografias_productos")) {
            return;
        }

        if (! Schema::hasColumn("ecografias_productos", "usua_regis_id")) {
            Schema::table("ecografias_productos", function (Blueprint $table) {
                $table->unsignedBigInteger("usua_regis_id")->after("ecografia_id");
            });
        }

        $hasFk = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'ecografias_productos'
               AND COLUMN_NAME = 'usua_regis_id'
               AND REFERENCED_TABLE_NAME = 'users'
             LIMIT 1"
        ));

        if (! $hasFk && Schema::hasTable("users")) {
            Schema::table("ecografias_productos", function (Blueprint $table) {
                $table->foreign("usua_regis_id")->references("id")->on("users");
            });
        }

        if (Schema::hasColumn("ecografias_productos", "estado")) {
            Schema::table("ecografias_productos", function (Blueprint $table) {
                $table->enum("estado", ["EN PROCESO", "ANULADO", "LEIDO"])->default("EN PROCESO")->change();
            });
        }
    }

    /**
     * Revierte usua_regis_id y estado en ecografias_productos de forma segura.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function down(): void
    {
        if (! Schema::hasTable("ecografias_productos")) {
            return;
        }

        if (Schema::hasColumn("ecografias_productos", "usua_regis_id")) {
            $existingFks = DB::select(
                "SELECT CONSTRAINT_NAME
                 FROM information_schema.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'ecografias_productos'
                   AND COLUMN_NAME = 'usua_regis_id'
                   AND REFERENCED_TABLE_NAME IS NOT NULL"
            );

            foreach ($existingFks as $fk) {
                DB::statement("ALTER TABLE `ecografias_productos` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
            }

            Schema::table("ecografias_productos", function (Blueprint $table) {
                $table->dropColumn("usua_regis_id");
            });
        }

        if (Schema::hasColumn("ecografias_productos", "estado")) {
            Schema::table("ecografias_productos", function (Blueprint $table) {
                $table->tinyInteger("estado")->default(1)->change();
            });
        }
    }
};
