<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla pivote user_especialidades (N:M) y elimina especialidad_id de users si existe.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function up(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'especialidad_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropForeign(['especialidad_id']);
                $table->dropColumn('especialidad_id');
            });
        }

        if (! Schema::hasTable('user_especialidades')) {
            Schema::create('user_especialidades', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('especialidad_id')->constrained('config_especialidades')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id', 'especialidad_id']);
            });
        }
    }

    /**
     * Revierte la tabla pivote user_especialidades.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function down(): void
    {
        Schema::dropIfExists('user_especialidades');
    }
};
