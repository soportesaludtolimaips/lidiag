<?php

namespace App\Console\Commands;

use App\Models\Configuracion\ConfigSede;
use App\Models\Estudio\EstudioProducto;
use App\Services\Estudios\PlantillaEstudioService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class EstudiosGenerarReportesPdfCommand extends Command
{
    /**
     * Nombre y firma del comando de consola.
     *
     * Uso:
     * - php artisan estudios:generar-pdfs --sede=1 --from=2026-12-01 --to=2026-12-14
     * - php artisan estudios:generar-pdfs --sede=1 --from=2026-12-01 --to=2026-12-14 --field=fec_estudio --dry-run
     */
    protected $signature = 'estudios:generar-pdfs
        {--sede= : ID de la sede (obligatorio)}
        {--from= : Fecha inicial en formato YYYY-MM-DD (obligatorio)}
        {--to= : Fecha final en formato YYYY-MM-DD (obligatorio)}
        {--field=fechor_trascrito : Campo de fecha para filtrar (fechor_trascrito, fechor_lectura, fec_estudio, created_at)}
        {--dry-run : Muestra los registros encontrados sin generar archivos PDF}';

    /**
     * Descripción del comando de consola.
     */
    protected $description = 'Genera los reportes PDF de lectura del módulo Estudios por sede y rango de fechas.';

    /**
     * Ejecuta la generación en lote de reportes PDF de lectura para el módulo Estudios.
     *
     * Flujo del proceso:
     * 1. Valida los parámetros obligatorios (--sede, --from, --to) y el campo de fecha (--field).
     * 2. Verifica que la sede exista y tenga configurada su plantilla de lectura.
     * 3. Consulta los registros de estudios_productos con lectura registrada en el rango indicado.
     * 4. Si se especifica --dry-run, lista la vista previa sin generar archivos.
     * 5. Invoca PlantillaEstudioService::editWord() para cada estudio y muestra el resumen final.
     *
     * @param  PlantillaEstudioService  $plantillaEstudioService  Servicio generador de Word/PDF de estudios.
     * @return int Código de salida del comando (0 = éxito, 1 = fallo).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-14
     */
    public function handle(PlantillaEstudioService $plantillaEstudioService): int
    {
        $sedeId = $this->option('sede');
        $fromRaw = $this->option('from');
        $toRaw = $this->option('to');
        $field = (string) $this->option('field');
        $dryRun = (bool) $this->option('dry-run');

        if (! $sedeId || ! is_numeric($sedeId)) {
            $this->error('Debe indicar un ID de sede válido con --sede=<id>.');

            return self::FAILURE;
        }

        $sede = ConfigSede::find((int) $sedeId);
        if (! $sede) {
            $this->error("No existe la sede con ID {$sedeId}.");

            return self::FAILURE;
        }

        if (! $fromRaw || ! $toRaw) {
            $this->error('Debe indicar las fechas con --from=YYYY-MM-DD y --to=YYYY-MM-DD.');

            return self::FAILURE;
        }

        try {
            $from = Carbon::createFromFormat('Y-m-d', (string) $fromRaw)->startOfDay();
            $to = Carbon::createFromFormat('Y-m-d', (string) $toRaw)->endOfDay();
        } catch (\Throwable) {
            $this->error('Formato de fecha inválido. Use YYYY-MM-DD.');

            return self::FAILURE;
        }

        if ($to->lt($from)) {
            $this->error('La fecha final (--to) no puede ser menor que la fecha inicial (--from).');

            return self::FAILURE;
        }

        $allowedFields = [
            'fechor_trascrito' => 'estudios_productos.fechor_trascrito',
            'fechor_lectura' => 'estudios_productos.fechor_lectura',
            'fec_estudio' => 'estudios.fec_estudio',
            'created_at' => 'estudios_productos.created_at',
        ];

        if (! array_key_exists($field, $allowedFields)) {
            $this->error('Campo --field inválido. Opciones: '.implode(', ', array_keys($allowedFields)));

            return self::FAILURE;
        }

        $dateColumn = $allowedFields[$field];

        $items = EstudioProducto::query()
            ->with([
                'estudio.paciente',
                'producto',
            ])
            ->join('estudios', 'estudios.id', '=', 'estudios_productos.estudio_id')
            ->where('estudios.sede_id', $sede->id)
            ->where('estudios_productos.activo', 1)
            ->whereNotNull('estudios_productos.lectura')
            ->where('estudios_productos.lectura', '!=', '')
            ->whereBetween($dateColumn, [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])
            ->select('estudios_productos.*')
            ->orderBy('estudios_productos.id')
            ->get();

        $this->info("Sede: {$sede->nom_sede} (ID: {$sede->id})");
        $this->info("Rango ({$field}): {$from->toDateString()} a {$to->toDateString()}");
        $this->info("Registros encontrados: {$items->count()}");

        if ($items->isEmpty()) {
            return self::SUCCESS;
        }

        if ($dryRun) {
            $rows = $items->map(function (EstudioProducto $ep) {
                $est = $ep->estudio;
                $pac = $est?->paciente;

                return [
                    $ep->id,
                    $pac?->num_docu ?? 'N/A',
                    trim(($pac?->nombres ?? '').' '.($pac?->pri_ape ?? '')),
                    $ep->producto?->nom_produc ?? 'N/A',
                    $est?->fec_estudio ?? '',
                    $ep->fechor_trascrito ?? '',
                ];
            })->all();

            $this->table(
                ['EP ID', 'Documento', 'Paciente', 'Producto', 'Fec. Estudio', 'Fec. Transcrito'],
                $rows
            );

            return self::SUCCESS;
        }

        $backupDir = storage_path('app/reporte_lecturas_backups');
        if (! is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $bar = $this->output->createProgressBar($items->count());
        $bar->start();

        $generados = 0;
        $errores = 0;

        foreach ($items as $ep) {
            $est = $ep->estudio;
            $pac = $est?->paciente;

            $edad = '';
            if (! empty($pac?->fec_naci)) {
                try {
                    $edad = (string) Carbon::parse($pac->fec_naci)->age.' años';
                } catch (\Throwable) {
                    $edad = '';
                }
            }

            $nombrePaciente = trim(implode(' ', array_filter([
                $pac?->nombres ?? '',
                $pac?->seg_nom ?? '',
                $pac?->pri_ape ?? '',
                $pac?->seg_ape ?? '',
            ])));

            $payload = [
                'sede_id' => $sede->id,
                'estudio_producto_id' => $ep->id,
                'medico_id' => $ep->medico_id ?? $est?->medico_id,
                'nom_pacien' => $nombrePaciente,
                'num_docu' => $pac?->num_docu ?? '',
                'sexo' => $pac?->sexo ?? '',
                'edad' => $edad,
                'eps' => $est?->eps ?? '',
                'contrato' => $est?->contrato ?? '',
                'plan' => $est?->plan ?? '',
                'servicio' => $est?->servicio ?? '',
                'medico_ordena' => $est?->medico_ordena ?? '',
                'fec_estudio' => $est?->fec_estudio ?? '',
                'fechor_lectura' => $ep->fechor_lectura ?? '',
                'fechor_trascrito' => $ep->fechor_trascrito ?? '',
                'ubicacion' => $est?->ubicacion ?? '',
                'cama' => $est?->cama ?? '',
                'nom_produc' => $ep->producto?->nom_produc ?? '',
                'lectura' => $ep->lectura ?? '',
            ];

            $res = $plantillaEstudioService->editWord($payload);

            if (! empty($res['success'])) {
                $archivo = $res['data']['output_name']
                    ?? $res['data']['plantilla']
                    ?? $res['data']['archivo']
                    ?? (is_string($res['data'] ?? null) ? $res['data'] : null);
                if (is_string($archivo) && $archivo !== '') {
                    $origenPdf = storage_path('app/reporte_lecturas/'.$archivo);
                    $origenDocx = storage_path('app/reporte_lecturas/'.str_replace('.pdf', '.docx', $archivo));
                    $destinoPdf = $backupDir.DIRECTORY_SEPARATOR.$archivo;

                    if (file_exists($origenPdf)) {
                        @rename($origenPdf, $destinoPdf);
                    }
                    if (file_exists($origenDocx)) {
                        @unlink($origenDocx);
                    }
                }
                $generados++;
            } else {
                $errores++;
                $this->newLine();
                $this->warn("Error en estudio_producto_id={$ep->id}: ".($res['message'] ?? 'Error desconocido'));
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Proceso finalizado. Generados: {$generados} | Errores: {$errores}");

        return $errores > 0 ? self::FAILURE : self::SUCCESS;
    }
}
