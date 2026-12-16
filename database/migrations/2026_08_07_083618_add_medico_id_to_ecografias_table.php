<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega de forma idempotente medico_id y su llave foránea a la tabla ecografias.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function up(): void
    {
        if (! Schema::hasTable("ecografias")) {
            return;
        }

        if (! Schema::hasColumn("ecografias", "medico_id")) {
            Schema::table("ecografias", function (Blueprint $table) {
                $table->unsignedBigInteger("medico_id")->after("atencion_id");
            });
        }

        $hasFk = ! empty(DB::select(
            "SELECT 1
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'ecografias'
               AND COLUMN_NAME = 'medico_id'
               AND REFERENCED_TABLE_NAME = 'users'
             LIMIT 1"
        ));

        if (! $hasFk && Schema::hasTable("users")) {
            Schema::table("ecografias", function (Blueprint $table) {
                $table->foreign("medico_id")->references("id")->on("users");
            });
        }
    }

    /**
     * Elimina medico_id de ecografias de forma segura si existe.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-16
     */
    public function down(): void
    {
        if (! Schema::hasTable("ecografias") || ! Schema::hasColumn("ecografias", "medico_id")) {
            return;
        }

        $existingFks = DB::select(
            "SELECT CONSTRAINT_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'ecografias'
               AND COLUMN_NAME = 'medico_id'
               AND REFERENCED_TABLE_NAME IS NOT NULL"
        );

        foreach ($existingFks as $fk) {
            DB::statement("ALTER TABLE `ecografias` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
        }

        Schema::table("ecografias", function (Blueprint $table) {
            $table->dropColumn("medico_id");
        });
    }
};
