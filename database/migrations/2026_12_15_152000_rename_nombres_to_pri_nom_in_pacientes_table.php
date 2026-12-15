<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Renombra la columna `nombres` a `pri_nom` en la tabla `pacientes` y actualiza las vistas SQL dependientes.
     *
     * Flujo del proceso:
     * 1. Verifica que exista `pacientes.nombres` y no exista `pacientes.pri_nom`, renombrando la columna.
     * 2. Recrea las 4 vistas SQL que consultan la tabla `pacientes` apuntando a `p.pri_nom` para mantener integridad en reportes y backups (`mysqldump`).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public function up(): void
    {
        if (Schema::hasTable('pacientes') && Schema::hasColumn('pacientes', 'nombres') && ! Schema::hasColumn('pacientes', 'pri_nom')) {
            Schema::table('pacientes', function (Blueprint $table) {
                $table->renameColumn('nombres', 'pri_nom');
            });
        }

        if (Schema::hasTable('pacientes') && Schema::hasColumn('pacientes', 'pri_nom')) {
            $this->actualizarVistas('pri_nom');
        }
    }

    /**
     * Revierte el renombre de `pri_nom` a `nombres` en `pacientes` y restaura las vistas SQL dependientes.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    public function down(): void
    {
        if (Schema::hasTable('pacientes') && Schema::hasColumn('pacientes', 'pri_nom') && ! Schema::hasColumn('pacientes', 'nombres')) {
            Schema::table('pacientes', function (Blueprint $table) {
                $table->renameColumn('pri_nom', 'nombres');
            });
        }

        if (Schema::hasTable('pacientes') && Schema::hasColumn('pacientes', 'nombres')) {
            $this->actualizarVistas('nombres');
        }
    }

    /**
     * Recrea las vistas de dashboard y reporte de ecografías usando la columna de primer nombre indicada.
     *
     * @param  string  $columnaNombre  Nombre de la columna en `pacientes` (`pri_nom` o `nombres`).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-15
     */
    private function actualizarVistas(string $columnaNombre): void
    {
        DB::statement("
            CREATE OR REPLACE VIEW v_dashboard_pendientes_lectura_top_base AS
            SELECT
                e.id,
                e.medico_id,
                e.sede_id,
                e.created_at,
                e.study_id,
                e.accession_no,
                e.study_desc,
                e.mods_in_study,
                ep.fechor_lectura,
                ep.activo,
                cp.id AS producto_id,
                cp.nom_produc,
                cp.requi_lectura,
                cp.estado AS cp_estado,
                e.estado AS e_estado,
                p.num_docu,
                p.{$columnaNombre} AS {$columnaNombre},
                p.seg_nom,
                p.pri_ape,
                p.seg_ape,
                s.nom_sede
            FROM estudios e
            INNER JOIN estudios_productos ep ON ep.estudio_id = e.id
            INNER JOIN config_productos cp ON cp.id = ep.producto_id
            INNER JOIN pacientes p ON p.id = e.paciente_id
            INNER JOIN config_sedes s ON s.id = e.sede_id
            WHERE ep.activo = 1
                AND cp.requi_lectura = 1
                AND cp.estado = 1
                AND e.estado = 1
                AND ep.fechor_lectura IS NULL
        ");

        DB::statement("
            CREATE OR REPLACE VIEW v_dashboard_pendientes_top_base AS
            SELECT
                e.id,
                e.medico_id,
                e.sede_id,
                e.created_at,
                e.study_id,
                e.accession_no,
                e.study_desc,
                e.mods_in_study,
                ep.fechor_lectura,
                ep.fechor_trascrito,
                ep.activo,
                cp.id AS producto_id,
                cp.nom_produc,
                cp.requi_lectura,
                cp.estado AS cp_estado,
                e.estado AS e_estado,
                p.num_docu,
                p.{$columnaNombre} AS {$columnaNombre},
                p.seg_nom,
                p.pri_ape,
                p.seg_ape,
                s.nom_sede
            FROM estudios e
            INNER JOIN estudios_productos ep ON ep.estudio_id = e.id
            INNER JOIN config_productos cp ON cp.id = ep.producto_id
            INNER JOIN pacientes p ON p.id = e.paciente_id
            INNER JOIN config_sedes s ON s.id = e.sede_id
            WHERE ep.activo = 1
                AND cp.requi_lectura = 1
                AND cp.estado = 1
                AND e.estado = 1
        ");

        DB::statement("
            CREATE OR REPLACE VIEW v_dashboard_pendientes_transcripcion_top_base AS
            SELECT
                e.id,
                e.medico_id,
                e.sede_id,
                e.created_at,
                e.study_id,
                e.accession_no,
                e.study_desc,
                e.mods_in_study,
                ep.fechor_lectura,
                ep.fechor_trascrito,
                ep.activo,
                cp.id AS producto_id,
                cp.nom_produc,
                cp.requi_lectura,
                cp.estado AS cp_estado,
                e.estado AS e_estado,
                p.num_docu,
                p.{$columnaNombre} AS {$columnaNombre},
                p.seg_nom,
                p.pri_ape,
                p.seg_ape,
                s.nom_sede
            FROM estudios e
            INNER JOIN estudios_productos ep ON ep.estudio_id = e.id
            INNER JOIN config_productos cp ON cp.id = ep.producto_id
            INNER JOIN pacientes p ON p.id = e.paciente_id
            INNER JOIN config_sedes s ON s.id = e.sede_id
            WHERE ep.activo = 1
                AND cp.requi_lectura = 1
                AND cp.estado = 1
                AND e.estado = 1
                AND ep.fechor_lectura IS NOT NULL
                AND ep.fechor_trascrito IS NULL
        ");

        DB::statement("
            CREATE OR REPLACE VIEW view_reporte_ecografias AS
            SELECT
                ep.id AS id,
                e.id AS ecografia_id,
                e.sede_id AS sede_id,
                s.nom_sede AS nom_sede,
                e.fec_cita_sahi,
                e.fec_regis_cita_sahi,
                ep.created_at AS fecha_creacion_producto,
                ep.fechor_lectura,
                e.atencion_id,
                e.paciente_id,
                e.contrato,
                ep.lectura,
                ep.opinion,
                ep.estado AS estado_producto,
                u_reg.id AS usua_regis_id,
                u_reg.name AS quien_registro,
                u_med.id AS medico_id,
                u_med.name AS medico,
                p.num_docu AS documento_paciente,
                p.{$columnaNombre} AS nombre_paciente,
                cp.cod_cups,
                cp.nom_produc,
                cas.nom_admin_salud AS eps,
                e.plan,
                e.estado AS estado_ecografia,
                e.quien_ordena,
                e.ubicacion,
                e.cama
            FROM ecografias_productos ep
            JOIN ecografias e ON ep.ecografia_id = e.id
            LEFT JOIN config_sedes s ON e.sede_id = s.id
            JOIN pacientes p ON e.paciente_id = p.id
            JOIN users u_reg ON e.usua_regis_id = u_reg.id
            LEFT JOIN users u_med ON e.medico_id = u_med.id
            LEFT JOIN config_admin_salud cas ON e.admin_salud_id = cas.id
            JOIN config_productos cp ON ep.producto_id = cp.id
        ");
    }
};
