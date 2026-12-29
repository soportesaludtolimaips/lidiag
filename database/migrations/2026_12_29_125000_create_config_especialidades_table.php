<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla config_especialidades y agrega la relación opcional especialidad_id en users.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function up(): void
    {
        if (! Schema::hasTable('config_especialidades')) {
            Schema::create('config_especialidades', function (Blueprint $table) {
                $table->id();
                $table->string('especialidad', 150)->unique();
                $table->boolean('estado')->default(true);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'especialidad_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('especialidad_id')
                    ->nullable()
                    ->after('reg_med')
                    ->constrained('config_especialidades')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Revierte la creación de config_especialidades y elimina especialidad_id de users.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'especialidad_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['especialidad_id']);
                $table->dropColumn('especialidad_id');
            });
        }

        Schema::dropIfExists('config_especialidades');
    }
};
