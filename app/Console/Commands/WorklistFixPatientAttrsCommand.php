<?php

namespace App\Console\Commands;

use App\Helpers\DicomDatasetBuilder;
use App\Models\Configuracion\ConfigSede;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class WorklistFixPatientAttrsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'worklist:fix-patient-attrs
        {--sede= : ID opcional de sede hospitalaria a reparar}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Rellena pat_attrs en pacsdb.patient para pacientes que quedaron con pat_attrs IS NULL en Dcm4chee';

    /**
     * Ejecuta la reparación de pat_attrs en las sedes configuradas con PACS Dcm4chee.
     *
     * Flujo del proceso:
     * 1. Obtiene las sedes con conexión PACS configurada (o la sede indicada por --sede).
     * 2. Se conecta dinámicamente a mysql_sucursal para cada sede.
     * 3. Consulta pacientes en pacsdb.patient con pat_attrs IS NULL.
     * 4. Genera el BLOB DICOM con DicomDatasetBuilder::buildPatientAttrs() y actualiza cada fila.
     *
     * @return int Código de salida del comando (0: éxito, 1: error)
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    public function handle(): int
    {
        $sedeId = $this->option('sede') ? (int) $this->option('sede') : null;

        $sedesQuery = ConfigSede::query()
            ->whereNotNull('ip_dcm')
            ->where('ip_dcm', '!=', '')
            ->whereNotNull('bd_dcm')
            ->where('bd_dcm', '!=', '');

        if ($sedeId !== null && $sedeId > 0) {
            $sedesQuery->where('id', $sedeId);
        }

        $sedes = $sedesQuery->get();
        if ($sedes->isEmpty()) {
            $this->error('No hay sedes con PACS Dcm4chee configurado.');

            return 1;
        }

        $conexionOriginal = Config::get('database.default');
        $totalReparados = 0;

        foreach ($sedes as $sede) {
            $this->info("Revisando sede [{$sede->id}] {$sede->nom_sede} ({$sede->ip_dcm}/{$sede->bd_dcm})...");

            try {
                Config::set('database.connections.mysql_sucursal', [
                    'driver' => 'mysql',
                    'host' => $sede->ip_dcm,
                    'port' => $sede->puerto_dcm ?: 3306,
                    'database' => $sede->bd_dcm,
                    'username' => $sede->usuario_dcm,
                    'password' => $sede->password_dcm,
                    'charset' => 'latin1',
                    'collation' => 'latin1_swedish_ci',
                    'options' => [
                        \PDO::ATTR_TIMEOUT => 4,
                        \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    ],
                ]);

                DB::purge('mysql_sucursal');
                $pacsConn = DB::connection('mysql_sucursal');

                $pacientesSinAttrs = $pacsConn->table('patient')
                    ->whereNull('pat_attrs')
                    ->get(['pk', 'pat_id', 'pat_name', 'pat_birthdate', 'pat_sex']);

                if ($pacientesSinAttrs->isEmpty()) {
                    $this->line('  Sin pacientes con pat_attrs NULL.');

                    continue;
                }

                $reparadosSede = 0;
                foreach ($pacientesSinAttrs as $pac) {
                    $patAttrsBinary = DicomDatasetBuilder::buildPatientAttrs([
                        'pat_name' => $pac->pat_name ?? '',
                        'pat_id' => $pac->pat_id ?? '',
                        'pat_birthdate' => $pac->pat_birthdate ?? '',
                        'pat_sex' => $pac->pat_sex ?: 'O',
                    ]);

                    $pacsConn->table('patient')
                        ->where('pk', $pac->pk)
                        ->update([
                            'pat_attrs' => $patAttrsBinary,
                            'updated_time' => now(),
                        ]);

                    $reparadosSede++;
                    $totalReparados++;
                }

                $this->info("  Reparados {$reparadosSede} paciente(s) en {$sede->nom_sede}.");
            } catch (\Throwable $e) {
                $this->warn("  Error conectando a {$sede->nom_sede}: {$e->getMessage()}");
            } finally {
                Config::set('database.default', $conexionOriginal);
            }
        }

        $this->newLine();
        $this->info("Proceso finalizado. Total de pacientes reparados: {$totalReparados}.");

        return 0;
    }
}
