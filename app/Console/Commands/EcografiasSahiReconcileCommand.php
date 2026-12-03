<?php

namespace App\Console\Commands;

use App\Helpers\SahiConnectionHelper;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\Interface\Sahi\ProProducto;
use App\Services\Interfaces\SAHIEcografiasEnviarService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EcografiasSahiReconcileCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Uso:
     * - php artisan ecografias:sahi-reconcile --minutes=10 --limit=200
     */
    protected $signature = 'ecografias:sahi-reconcile {--minutes=10 : Minutos mínimos en estado ENVIANDO} {--limit=200 : Máximo de ecografías_productos a procesar por corrida}';

    /**
     * The console command description.
     */
    protected $description = 'Reconciliar envíos SAHI atascados (ENVIANDO) verificando si ya existen en SAHI y marcando ENVIADO/ERROR.';

    /**
     * Ejecuta la reconciliación de envíos SAHI atascados en estado ENVIANDO.
     *
     * Flujo del proceso:
     * 1. Parsea opciones de minutos de corte y límite máximo de registros.
     * 2. Consulta registros en estado ENVIANDO con tiempo mayor al umbral.
     * 3. Si hay registros, realiza una comprobación de conectividad preventiva con SQL Server (SAHI).
     * 4. Si SQL Server está caído o inalcanzable, aborta la ejecución con advertencia para evitar marcar errores falsos.
     * 5. Para cada registro, configura la sede en SAHI, resuelve el IdProducto por CUPS y delega a `SAHIEcografiasEnviarService::findExistingEsquemaParaEcografia()` para marcar ENVIADO o ERROR sin colisionar entre ecografías de la misma atención.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    public function handle(): int
    {
        $minutes = max(1, (int) $this->option('minutes'));
        $limit = max(1, (int) $this->option('limit'));

        $cutoff = now()->subMinutes($minutes);

        $stuck = EcografiaProducto::query()
            ->with(['ecografia.sede', 'configProducto:id,cod_cups'])
            ->select(['id', 'ecografia_id', 'producto_id', 'estado_envio_sahi', 'fechor_envio_sahi'])
            ->where('estado_envio_sahi', '=', 'ENVIANDO')
            ->whereNotNull('fechor_envio_sahi')
            ->where('fechor_envio_sahi', '<=', $cutoff)
            ->orderBy('fechor_envio_sahi', 'asc')
            ->limit($limit)
            ->get();

        if ($stuck->isEmpty()) {
            $this->info("No hay registros ENVIANDO con más de {$minutes} min.");

            return self::SUCCESS;
        }

        // Verificación preventiva de conectividad con SQL Server antes de reconciliar
        try {
            DB::connection('sqlsrv')->getPdo();
        } catch (\Throwable $e) {
            $this->warn('No es posible conectar con SQL Server (SAHI): '.$e->getMessage().'. Abortando reconciliación para evitar falsos errores.');
            Log::warning('EcografiasSahiReconcileCommand abortado: SQL Server inalcanzable.', ['error' => $e->getMessage()]);

            return self::FAILURE;
        }

        $this->info("Procesando {$stuck->count()} ecografias_productos ENVIANDO (cutoff: {$cutoff}).");

        $enviarService = app(SAHIEcografiasEnviarService::class);
        $updatedSent = 0;
        $updatedError = 0;

        foreach ($stuck as $ep) {
            try {
                // Resolver atención desde ecografias (MySQL)
                $atencionId = $ep->ecografia?->atencion_id;
                if (! $atencionId) {
                    $this->markError($ep->id, 'No se pudo resolver atencion_id para reconciliar SAHI.');
                    $updatedError++;

                    continue;
                }

                if (! $ep->producto_id) {
                    $this->markError($ep->id, 'No se pudo resolver producto_id para reconciliar SAHI.');
                    $updatedError++;

                    continue;
                }

                if ($ep->ecografia?->sede) {
                    SahiConnectionHelper::configureForSede($ep->ecografia->sede);
                }

                // Resolver IdProducto real en SAHI por CUPS (con fallback a producto_id local)
                $sahiProductoId = (int) $ep->producto_id;
                $codCups = trim((string) ($ep->configProducto?->cod_cups ?? ''));
                if ($codCups !== '') {
                    $pro = ProProducto::select('IdProducto')
                        ->where('CodProducto', $codCups)
                        ->orWhere('CodLegal', $codCups)
                        ->first();
                    if ($pro && (int) $pro->IdProducto > 0) {
                        $sahiProductoId = (int) $pro->IdProducto;
                    }
                }

                // Verificar si ya existe un esquema 150 propio de esta ecografía en SAHI
                $existing = $enviarService->findExistingEsquemaParaEcografia(
                    (int) $ep->ecografia_id,
                    (int) $atencionId,
                    $sahiProductoId
                );

                if ($existing) {
                    DB::transaction(function () use ($ep, $existing) {
                        EcografiaProducto::where('id', $ep->id)
                            ->where('estado_envio_sahi', 'ENVIANDO')
                            ->update([
                                'estado_envio_sahi' => 'ENVIADO',
                                // no sobreescribir si ya tiene timestamp
                                'fechor_envio_sahi' => DB::raw('COALESCE(fechor_envio_sahi, NOW())'),
                                'sahi_esquema_149' => $existing['IdEsquemaEncabezado149'],
                                'sahi_esquema_150' => $existing['IdEsquemaEncabezado150'],
                                'error_envio_sahi' => null,
                            ]);
                    });
                    $updatedSent++;
                } else {
                    $this->markError($ep->id, 'No se encontró evidencia propia en SAHI para esta ecografía tras ENVIANDO.');
                    $updatedError++;
                }
            } catch (\Throwable $e) {
                Log::error('Error en ecografias:sahi-reconcile.', [
                    'ecografia_producto_id' => $ep->id,
                    'exception' => $e->getMessage(),
                ]);
                $this->markError($ep->id, 'Error reconciliando SAHI: '.$e->getMessage());
                $updatedError++;
            }
        }

        $this->info("Listo. Marcados ENVIADO: {$updatedSent}. Marcados ERROR: {$updatedError}.");

        return self::SUCCESS;
    }

    /**
     * Marca un producto de ecografía como ERROR de envío a SAHI con el mensaje indicado.
     *
     * @param  int  $ecografiaProductoId  Identificador del producto de ecografía.
     * @param  string  $message  Mensaje de error a registrar.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function markError(int $ecografiaProductoId, string $message): void
    {
        try {
            DB::transaction(function () use ($ecografiaProductoId, $message) {
                EcografiaProducto::where('id', $ecografiaProductoId)
                    ->where('estado_envio_sahi', 'ENVIANDO')
                    ->update([
                        'estado_envio_sahi' => 'ERROR',
                        'fechor_envio_sahi' => DB::raw('COALESCE(fechor_envio_sahi, NOW())'),
                        'error_envio_sahi' => $message,
                    ]);
            });
        } catch (\Throwable $e) {
            Log::warning('No se pudo marcar ERROR en reconcile SAHI.', [
                'ecografia_producto_id' => $ecografiaProductoId,
                'message' => $message,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
