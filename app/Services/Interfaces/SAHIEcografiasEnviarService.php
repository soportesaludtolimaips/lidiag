<?php

namespace App\Services\Interfaces;

use App\Helpers\SahiConnectionHelper;
use App\Models\Configuracion\ConfigSede;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\Interface\Sahi\ASI_USUA;
use App\Models\Interface\Sahi\Atencion;
use App\Models\Interface\Sahi\HceEsquema;
use App\Models\Interface\Sahi\hceEsquemaDetMemo;
use App\Models\Interface\Sahi\hceEsquemaDetProc;
use App\Models\Interface\Sahi\hceEsquemaEncabeza;
use App\Models\Interface\Sahi\hceEsquemasdeAte;
use App\Models\Interface\Sahi\ProProducto;
use App\Models\Interface\Sahi\sisTabla;
use App\Models\User;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SAHIEcografiasEnviarService extends BaseService
{
    /**
     * Retorna el estado de envío a SAHI de un producto de ecografía.
     *
     * @param  int  $ecografiaProductoId  Identificador del producto de ecografía.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-01-29
     */
    /**
     * Construye el identificador único de estudio almacenado en `hceEsquemaEncabeza.IdEstudio` para evitar
     * colisiones entre múltiples ecografías de una misma atención hospitalaria.
     *
     * @param  int  $ecografiaId  Identificador de la ecografía en LIDiag.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    private function formatEstudioTag(int $ecografiaId): string
    {
        return "LID-ECO-{$ecografiaId}";
    }

    /**
     * Retorna el estado de envío a SAHI de un producto de ecografía, limpiando automáticamente vínculos
     * compartidos heredados si el esquema almacenado pertenece legítimamente a otra ecografía.
     *
     * @param  int  $ecografiaProductoId  Identificador del producto de ecografía.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    public function estadoPorEcografiaProducto(int $ecografiaProductoId): array
    {
        $ecoProd = EcografiaProducto::with('ecografia.sede')
            ->select([
                'id',
                'ecografia_id',
                'fechor_lectura',
                'estado_envio_sahi',
                'fechor_envio_sahi',
                'error_envio_sahi',
                'sahi_esquema_149',
                'sahi_esquema_150',
            ])->find($ecografiaProductoId);

        if (! $ecoProd) {
            return $this->notFound('No se encontró el producto de ecografía en LIDiag.');
        }

        if ($ecoProd->sahi_esquema_150) {
            $duenoReal = $this->resolverDuenoLegitimoEsquema(
                (int) $ecoProd->sahi_esquema_150,
                $ecoProd->ecografia?->sede
            );

            if ($duenoReal !== null && $duenoReal !== (int) $ecoProd->ecografia_id) {
                $this->desvincularFalsoEnvioSahi((int) $ecoProd->ecografia_id, (int) $ecoProd->sahi_esquema_150);
                $ecoProd->refresh();
            }
        }

        return $this->success([
            'ecografia_producto_id' => $ecoProd->id,
            'estado_envio_sahi' => $ecoProd->estado_envio_sahi,
            'fechor_envio_sahi' => $ecoProd->fechor_envio_sahi,
            'error_envio_sahi' => $ecoProd->error_envio_sahi,
            'sahi_esquema_149' => $ecoProd->sahi_esquema_149,
            'sahi_esquema_150' => $ecoProd->sahi_esquema_150,
        ], 'Estado SAHI consultado.');
    }

    /**
     * Envía (o reenvía) un producto de ecografía al sistema SAHI.
     *
     * @param  int  $ecografiaProductoId  Identificador del producto de ecografía.
     *
     * @returns {array}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-01-29
     */
    public function enviarPorEcografiaProducto(int $ecografiaProductoId, bool $force = false): array
    {
        $ecoProd = EcografiaProducto::with(['ecografia.tipoRecaudo', 'ecografia.sede'])->where('id', $ecografiaProductoId)->first();

        if (! $ecoProd) {
            return $this->notFound('No se encontró el producto de ecografía en LIDiag.');
        }

        // Si el tipo de recaudo no envía a SAHI (Particular, Cortesía) y NO tiene una atención SAHI numérica real
        $tipoRecaudo = $ecoProd->ecografia?->tipoRecaudo;
        $atencionId = $ecoProd->ecografia?->atencion_id;
        $tieneAtencionSahi = ! empty($atencionId) && is_numeric($atencionId) && (int) $atencionId > 0;

        if ($tipoRecaudo && ! $tipoRecaudo->envia_sahi && ! $tieneAtencionSahi) {
            return $this->success([
                'ecografia_producto_id' => $ecoProd->id,
                'omitido_sahi' => true,
                'tipo_recaudo' => $tipoRecaudo->nombre,
            ], "Procedimiento con recaudo '{$tipoRecaudo->nombre}' configurado para envío exclusivo al portal paciente (no transmite a SAHI).");
        }

        // Si este producto heredó erróneamente un esquema perteneciente a otra ecografía, limpiarlo antes de evaluar
        if ($ecoProd->sahi_esquema_150) {
            $duenoReal = $this->resolverDuenoLegitimoEsquema(
                (int) $ecoProd->sahi_esquema_150,
                $ecoProd->ecografia?->sede
            );

            if ($duenoReal !== null && $duenoReal !== (int) $ecoProd->ecografia_id) {
                $this->desvincularFalsoEnvioSahi((int) $ecoProd->ecografia_id, (int) $ecoProd->sahi_esquema_150);
                $ecoProd->refresh();
            }
        }

        if (! $force && $ecoProd->estado_envio_sahi === 'ENVIADO') {
            return $this->success([
                'ecografia_producto_id' => $ecoProd->id,
                'sahi_esquema_149' => $ecoProd->sahi_esquema_149,
                'sahi_esquema_150' => $ecoProd->sahi_esquema_150,
                'fechor_envio_sahi' => $ecoProd->fechor_envio_sahi,
            ], 'La ecografía ya fue enviada a SAHI.');
        }

        $enProcesoReciente = $ecoProd->estado_envio_sahi === 'ENVIANDO'
            && $ecoProd->fechor_envio_sahi
            && Carbon::parse($ecoProd->fechor_envio_sahi)->gt(now()->subMinutes(2));

        if (! $force && $enProcesoReciente) {
            return $this->error('La ecografía ya está en proceso de envío a SAHI.', 409, [
                'ecografia_producto_id' => $ecoProd->id,
                'fechor_envio_sahi' => $ecoProd->fechor_envio_sahi,
            ]);
        }

        $result = $this->sendToSahiByEcografiaProductoId((int) $ecoProd->id, $force);

        if (! ($result['ok'] ?? false)) {
            $status = (int) ($result['status'] ?? 500);

            return $this->error(
                $result['message'] ?? 'Error enviando ecografía a SAHI.',
                $status,
                $result['data'] ?? null
            );
        }

        return $this->success($result['data'] ?? null, $result['message'] ?? 'Ecografía enviada a SAHI correctamente.');
    }

    /**
     * Elimina un estudio de ecografía de SAHI y limpia el estado en LIDiag.
     *
     * Flujo del proceso:
     * 1. Busca el EcografiaProducto y verifica que esté en estado ENVIADO o con IDs de esquemas.
     * 2. Verifica que sahi_esquema_149 y sahi_esquema_150 existan.
     * 3. Configura la conexión SAHI según la sede de la ecografía.
     * 4. Dentro de una transacción en SQL Server elimina:
     *    hceEsquemaDetProc -> hceEsquemaDetMemo -> hceEsquemasdeAte -> hceEsquemaEncabeza.
     * 5. Limpia los campos SAHI en todos los ecografias_productos asociados a esos esquemas en MySQL.
     *
     * @param  int  $ecografiaProductoId  ID del EcografiaProducto a eliminar de SAHI.
     * @param  string|null  $motivo  Motivo opcional de la eliminación.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function eliminarDeSahiPorEcografiaProducto(int $ecografiaProductoId, ?string $motivo = null): array
    {
        $ecoProd = EcografiaProducto::with('ecografia.sede')->find($ecografiaProductoId);

        if (! $ecoProd) {
            return $this->error("No se encontró el producto de ecografía en LIDiag.", 404);
        }

        if ($ecoProd->estado_envio_sahi !== "ENVIADO" && ! $ecoProd->sahi_esquema_149 && ! $ecoProd->sahi_esquema_150) {
            return $this->error("El producto de ecografía no se encuentra enviado en SAHI.", 422);
        }

        $id149 = $ecoProd->sahi_esquema_149 ? (int) $ecoProd->sahi_esquema_149 : null;
        $id150 = $ecoProd->sahi_esquema_150 ? (int) $ecoProd->sahi_esquema_150 : null;
        $ids = array_values(array_unique(array_filter([$id149, $id150])));

        if (empty($ids)) {
            return $this->error("No se encontraron identificadores de esquema SAHI para eliminar.", 422);
        }

        $sede = $ecoProd->ecografia?->sede ?? null;

        // Protección: si este esquema fue asignado por colisión y le pertenece a otra ecografía,
        // desvincularlo localmente sin borrar el estudio de la otra fecha en SAHI.
        if ($id150) {
            $duenoReal = $this->resolverDuenoLegitimoEsquema($id150, $sede);
            if ($duenoReal !== null && $duenoReal !== (int) $ecoProd->ecografia_id) {
                $this->desvincularFalsoEnvioSahi((int) $ecoProd->ecografia_id, $id150);

                Log::warning("Se desvinculó esquema SAHI compartido sin eliminar estudio de otra ecografía.", [
                    "ecografia_producto_id" => $ecografiaProductoId,
                    "ecografia_id" => $ecoProd->ecografia_id,
                    "dueno_real_ecografia_id" => $duenoReal,
                    "esquema_ids" => $ids,
                    "motivo" => $motivo,
                ]);

                return $this->success(null, "El registro local apuntaba a un esquema de otra ecografía (ID #{$duenoReal}) y fue desvinculado de forma segura sin eliminar el estudio ajeno en SAHI.");
            }
        }

        SahiConnectionHelper::configureForSede($sede);
        $atencionSahi = $ecoProd->ecografia?->atencion_id;
        $tieneAtencionNum = ! empty($atencionSahi) && is_numeric($atencionSahi) && (int) $atencionSahi > 0;

        try {
            DB::connection("sqlsrv")->transaction(function () use ($ids, $tieneAtencionNum, $atencionSahi) {
                DB::connection("sqlsrv")
                    ->table("hceEsquemaDetProc")
                    ->whereIn("IdEsquemaEncabezado", $ids)
                    ->delete();

                DB::connection("sqlsrv")
                    ->table("hceEsquemaDetMemo")
                    ->whereIn("IdEsquemaEncabezado", $ids)
                    ->delete();

                $qAte = DB::connection("sqlsrv")
                    ->table("hceEsquemasdeAte")
                    ->whereIn("IdEsquemadeAtencion", $ids)
                    ->whereIn("IdEsquema", [149, 150]);
                if ($tieneAtencionNum) {
                    $qAte->where("IdAtencion", (int) $atencionSahi);
                }
                $qAte->delete();

                $qEnc = DB::connection("sqlsrv")
                    ->table("hceEsquemaEncabeza")
                    ->whereIn("IdEsquemaEncabezado", $ids)
                    ->whereIn("IdEsquema", [149, 150]);
                if ($tieneAtencionNum) {
                    $qEnc->where("idAtencion", (int) $atencionSahi);
                }
                $qEnc->delete();
            });
        } catch (\Throwable $e) {
            Log::error("Error eliminando ecografía de SAHI.", [
                "ecografia_producto_id" => $ecografiaProductoId,
                "esquema_ids" => $ids,
                "motivo" => $motivo,
                "error" => $e->getMessage(),
            ]);

            return $this->error("Error al eliminar el estudio de SAHI: ".$e->getMessage(), 500);
        }

        DB::transaction(function () use ($ecoProd, $ids) {
            EcografiaProducto::where('ecografia_id', $ecoProd->ecografia_id)
                ->where(function ($q) use ($ids) {
                    $q->whereIn('sahi_esquema_149', $ids)
                        ->orWhereIn('sahi_esquema_150', $ids);
                })
                ->update([
                    'estado_envio_sahi' => null,
                    'fechor_envio_sahi' => null,
                    'sahi_esquema_149' => null,
                    'sahi_esquema_150' => null,
                    'error_envio_sahi' => null,
                ]);
        });

        Log::info("Estudio de ecografía eliminado exitosamente de SAHI.", [
            "ecografia_producto_id" => $ecografiaProductoId,
            "ecografia_id" => $ecoProd->ecografia_id,
            "esquema_ids" => $ids,
            "motivo" => $motivo,
        ]);

        return $this->success(null, "Estudio de ecografía eliminado de SAHI correctamente.");
    }

    /**
     * Ejecuta el envío completo del producto de ecografía a SAHI, validando, insertando y actualizando estados.
     *
     * @param  int  $ecografiaProductoId  Identificador del producto de ecografía
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function sendToSahiByEcografiaProductoId(int $ecografiaProductoId, bool $force = false): array
    {
        $ecoProd = null;
        $ecoProds = collect();

        $txResult = DB::transaction(function () use ($ecografiaProductoId) {
            $row = EcografiaProducto::where('id', $ecografiaProductoId)
                ->lockForUpdate()
                ->with(['ecografia.medico', 'medico', 'configProducto'])
                ->first();

            if (! $row) {
                return [null, collect()];
            }

            $all = EcografiaProducto::where('ecografia_id', $row->ecografia_id)
                ->lockForUpdate()
                ->with('configProducto')
                ->get();

            return [$row, $all];
        });

        [$ecoProd, $ecoProds] = $txResult;

        $validated = $this->validateSendPrerequisites($ecoProd, $ecoProds, $force);
        if (! $validated['ok'] || (! empty($validated['already_sent']) && ! $force)) {
            return $validated;
        }

        $ecoProdIds = $validated['eco_prod_ids'];
        $productoIds = $validated['producto_ids'];
        $cupsList = $validated['cups_list'] ?? [];
        $ecoProd = $validated['eco_prod'];
        $ecografia = $validated['ecografia'];
        $medico = $validated['medico'];
        $atencionId = $validated['atencion_id'];
        $memo = $validated['memo'];
        $fecRegistro = $validated['fec_registro'];

        try {
            $sedeEco = $ecografia->sede_id ? ConfigSede::find($ecografia->sede_id) : null;
            SahiConnectionHelper::configureForSede($sedeEco);

            $result = DB::connection('sqlsrv')->transaction(
                fn () => $this->executeSahiInsert($medico, $atencionId, (int) $ecografia->id, $productoIds, $cupsList, $fecRegistro, $memo, $force)
            );

            if (! ($result['ok'] ?? false)) {
                $status = (int) ($result['status'] ?? 500);
                $message = (string) ($result['message'] ?? 'Error enviando ecografía a SAHI.');
                if ($status !== 409) {
                    $this->markEnvioErrorMany($ecoProdIds, $message);
                }

                return ['ok' => false, 'status' => $status, 'message' => $message];
            }

            $this->updateProductsAfterSahiSend($ecoProdIds, $ecoProds, $result);

            return ['ok' => true, 'status' => 200, 'message' => $result['message'] ?? 'Ecografía enviada a SAHI correctamente.', 'data' => $result['data'] ?? null];
        } catch (\Throwable $e) {
            $this->markEnvioErrorMany($ecoProdIds, $e->getMessage());

            return ['ok' => false, 'status' => 500, 'message' => 'Error enviando ecografía a SAHI.', 'data' => ['error' => $e->getMessage()]];
        }
    }

    /**
     * Valida los prerrequisitos del envío a SAHI y marca los productos como ENVIANDO.
     *
     * @param  mixed  $ecoProd  Producto de ecografía a enviar
     * @param  mixed  $ecoProds  Colección de productos de la misma ecografía
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function validateSendPrerequisites($ecoProd, $ecoProds, bool $force = false): array
    {
        if (! $ecoProd) {
            return ['ok' => false, 'status' => 404, 'message' => 'No se encontró el producto de ecografía en LIDiag.'];
        }

        $ecoProdIds = $ecoProds->pluck('id')->filter()->values()->all();

        // Extraer códigos CUPS e IDs de productos para resolver en SAHI
        $cupsList = $ecoProds
            ->map(fn ($p) => trim((string) ($p->configProducto?->cod_cups ?? '')))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $productoIds = $ecoProds->pluck('producto_id')->filter()->unique()->values()->all();

        if (empty($ecoProdIds) || (empty($cupsList) && empty($productoIds))) {
            $this->markEnvioErrorMany($ecoProdIds ?: [$ecoProd->id], 'La ecografía no tiene productos válidos para enviar a SAHI.');

            return ['ok' => false, 'status' => 422, 'message' => 'La ecografía no tiene productos válidos para enviar a SAHI.'];
        }

        $lecturaFuente = $ecoProd;
        if (trim(strip_tags((string) ($ecoProd->lectura ?? '')).strip_tags((string) ($ecoProd->opinion ?? ''))) === '') {
            $conContenido = $ecoProds->first(
                fn ($p) => trim(strip_tags((string) ($p->lectura ?? '')).strip_tags((string) ($p->opinion ?? ''))) !== ''
            );
            if ($conContenido) {
                $lecturaFuente = $conContenido;
            }
        }

        $lecturaPlano = $this->normalizeHtmlToText($lecturaFuente->lectura ?? '');
        $opinionPlano = $this->normalizeHtmlToText($lecturaFuente->opinion ?? '');
        $memo = trim($lecturaPlano)."\n\nOpinion:\n".trim($opinionPlano);

        $tieneLeido = $ecoProds->contains(fn ($p) => $p->estado === 'LEIDO');
        if (! $tieneLeido && trim($lecturaPlano.$opinionPlano) === '') {
            $this->markEnvioErrorMany($ecoProdIds, 'La ecografía aún no tiene lectura registrada para enviar a SAHI.');

            return ['ok' => false, 'status' => 422, 'message' => 'La ecografía aún no tiene lectura registrada para enviar a SAHI.'];
        }

        $allSent = $ecoProds->every(function ($p) {
            return (string) ($p->estado_envio_sahi ?? '') === 'ENVIADO';
        });

        if ($allSent && ! $force) {
            return [
                'ok' => true,
                'already_sent' => true,
                'message' => 'La ecografía ya fue enviada a SAHI.',
                'data' => [
                    'ecografia_producto_id' => $ecoProd->id,
                    'sahi_esquema_149' => $ecoProd->sahi_esquema_149,
                    'sahi_esquema_150' => $ecoProd->sahi_esquema_150,
                    'fechor_envio_sahi' => $ecoProd->fechor_envio_sahi,
                ],
            ];
        }

        DB::transaction(function () use ($ecoProdIds, $force) {
            $query = EcografiaProducto::whereIn('id', $ecoProdIds);
            if (! $force) {
                $query->where(function ($q) {
                    $q->whereNull('estado_envio_sahi')
                        ->orWhere('estado_envio_sahi', '!=', 'ENVIADO');
                });
            }
            $query->update([
                'estado_envio_sahi' => 'ENVIANDO',
                'fechor_envio_sahi' => now(),
                'error_envio_sahi' => null,
            ]);
        });

        $ecografia = $ecoProd->ecografia;
        if (! $ecografia) {
            $this->markEnvioErrorMany($ecoProdIds, 'No se pudo resolver la ecografía asociada al producto.');

            return ['ok' => false, 'status' => 422, 'message' => 'No se pudo resolver la ecografía asociada al producto.'];
        }

        $atencionId = $ecografia->atencion_id;
        if (! $atencionId) {
            $this->markEnvioErrorMany($ecoProdIds, 'La ecografía no tiene atencion_id para enviar a SAHI.');

            return ['ok' => false, 'status' => 422, 'message' => 'La ecografía no tiene atencion_id para enviar a SAHI.'];
        }

        $medico = ($ecoProd->medico && $ecoProd->medico->interface_id)
            ? $ecoProd->medico
            : (($ecografia->medico && $ecografia->medico->interface_id)
                ? $ecografia->medico
                : ($ecoProd->usua_regis_id ? User::find($ecoProd->usua_regis_id) : null));
        if (! $medico || ! $medico->interface_id) {
            $this->markEnvioErrorMany($ecoProdIds, 'El médico no tiene interface_id (SAHI) configurado. Verifique el usuario.');

            return ['ok' => false, 'status' => 422, 'message' => 'El médico no tiene interface_id (SAHI) configurado. Verifique el usuario.'];
        }

        // Formato ISO 8601 con 'T' para evitar errores de conversión en SQL Server con dateformat dmy / Español.
        // Se prioriza la fecha/hora real de lectura del estudio para preservar orden cronológico en la HC de SAHI.
        $fecLecturaCarbon = ! empty($ecoProd->fechor_lectura)
            ? Carbon::parse($ecoProd->fechor_lectura)
            : Carbon::now();
        $fecRegistro = $fecLecturaCarbon->format('Y-m-d\TH:i:s');

        return [
            'ok' => true,
            'eco_prod_ids' => $ecoProdIds,
            'producto_ids' => $productoIds,
            'cups_list' => $cupsList,
            'eco_prod' => $ecoProd,
            'ecografia' => $ecografia,
            'medico' => $medico,
            'atencion_id' => $atencionId,
            'memo' => $memo,
            'fec_registro' => $fecRegistro,
        ];
    }

    /**
     * Ejecuta las inserciones en SAHI dentro de una transacción con lock de aplicación.
     *
     * @param  mixed  $medico  Modelo del médico con interface_id de SAHI
     * @param  int  $atencionId  Identificador de la atención en SAHI
     * @param  int  $ecografiaId  Identificador de la ecografía en Lidiag
     * @param  array  $productoIds  Identificadores de los productos a insertar
     * @param  string  $fecRegistro  Fecha y hora de registro del envío
     * @param  string  $memo  Texto del reporte consolidado para el memo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function executeSahiInsert($medico, int $atencionId, int $ecografiaId, array $productoIds, array $cupsList, string $fecRegistro, string $memo, bool $force = false): array
    {
        $lockKey = "LIDiag:SAHI:Atencion:{$atencionId}:Ecografia:{$ecografiaId}";
        $lockRow = DB::connection('sqlsrv')->selectOne(
            "SET NOCOUNT ON; DECLARE @res INT; EXEC @res = sp_getapplock @Resource = ?, @LockMode = 'Exclusive', @LockOwner = 'Transaction', @LockTimeout = 10000; SELECT @res AS lock_result;",
            [$lockKey]
        );

        $lockResult = null;
        if (is_object($lockRow)) {
            $lockResult = $lockRow->lock_result ?? null;
        }

        if ($lockResult === null || (int) $lockResult < 0) {
            return ['ok' => false, 'status' => 409, 'message' => 'No fue posible obtener lock para el envío a SAHI (posible envío concurrente). Reintente.'];
        }

        // 1. Resolver productos correspondientes en SAHI por código CUPS (CodProducto / CodLegal)
        // Nota crítica: NO buscar por IdProducto local de LIDiag en SAHI porque las secuencias de IDs no coinciden
        // y provocaría asociar productos totalmente distintos (ej. equipos/activos fijos de SAHI).
        $querySAHI = ProProducto::select('IdProducto', 'NomProducto', 'CodLegal', 'CodProducto');
        if (! empty($cupsList)) {
            $querySAHI->where(function ($q) use ($cupsList) {
                $q->whereIn('CodProducto', $cupsList)
                    ->orWhereIn('CodLegal', $cupsList);
            });
        } else {
            // Fallback exclusivo si no hay lista de CUPS
            $querySAHI->whereIn('IdProducto', $productoIds);
        }
        $productosEncontrados = $querySAHI->get();

        // Mapear cada elemento garantizando prioridad por CUPS coincidente
        $productosSAHI = collect();
        foreach ($cupsList as $cup) {
            $match = $productosEncontrados->first(fn ($p) => (string) $p->CodProducto === (string) $cup || (string) $p->CodLegal === (string) $cup);
            if ($match) {
                $productosSAHI->put($match->IdProducto, $match);
            }
        }

        // Si no se encontró por CUPS y no había CUPS válidos, intentar por IdProducto sólo como último recurso
        if ($productosSAHI->isEmpty() && empty($cupsList)) {
            foreach ($productoIds as $pid) {
                if (! $productosSAHI->has($pid)) {
                    $match = $productosEncontrados->first(fn ($p) => (int) $p->IdProducto === (int) $pid);
                    if ($match) {
                        $productosSAHI->put($match->IdProducto, $match);
                    }
                }
            }
        }

        if ($productosSAHI->isEmpty()) {
            return ['ok' => false, 'status' => 422, 'message' => 'No se encontraron productos correspondientes en SAHI (proProducto).'];
        }

        $sahiProductoIds = $productosSAHI->keys()->all();
        $estudioTag = $this->formatEstudioTag($ecografiaId);

        $existingMap = [];
        foreach ($sahiProductoIds as $pid) {
            $ex = $this->findExistingEsquemaParaEcografia($ecografiaId, (int) $atencionId, (int) $pid);
            if ($ex) {
                $existingMap[(int) $pid] = $ex;
            }
        }
        if (count($existingMap) === count($sahiProductoIds) && count($sahiProductoIds) > 0) {
            $first = array_values($existingMap)[0];

            if ($force) {
                $ids149 = collect($existingMap)
                    ->pluck('IdEsquemaEncabezado149')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();
                $ids150 = collect($existingMap)
                    ->pluck('IdEsquemaEncabezado150')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                foreach ($ids149 as $idPadre149) {
                    $updatedMemo = DB::connection('sqlsrv')
                        ->table('hceEsquemaDetMemo')
                        ->where('IdEsquemaEncabezado', (int) $idPadre149)
                        ->where('IdMemo', 1)
                        ->update(['DesMemo' => $memo]);

                    if ($updatedMemo === 0) {
                        $this->insertMemo([
                            'IdMemo' => 1,
                            'IdEsquemaEncabezado' => (int) $idPadre149,
                            'DesMemo' => $memo,
                        ]);
                    }
                }

                // Etiquetar esquemas históricos propios con su IdEstudio para futuras validaciones inequívocas
                $idsEtiquetar = array_values(array_unique(array_merge($ids149, $ids150)));
                if (! empty($idsEtiquetar)) {
                    DB::connection('sqlsrv')
                        ->table('hceEsquemaEncabeza')
                        ->whereIn('IdEsquemaEncabezado', $idsEtiquetar)
                        ->where(function ($q) {
                            $q->whereNull('IdEstudio')->orWhere('IdEstudio', '');
                        })
                        ->update(['IdEstudio' => $estudioTag]);
                }

                return [
                    'ok' => true,
                    'status' => 200,
                    'message' => 'Lectura actualizada y reenviada en SAHI correctamente.',
                    'data' => [
                        'IdEsquemaEncabezado149' => $first['IdEsquemaEncabezado149'],
                        'IdEsquemaEncabezado150' => $first['IdEsquemaEncabezado150'],
                        'IdAtencion' => $atencionId,
                        'IdProductos' => $sahiProductoIds,
                        'already_exists' => true,
                        'updated_memo' => true,
                        'existing_map' => $existingMap,
                    ],
                ];
            }

            return [
                'ok' => true,
                'status' => 200,
                'message' => 'Ya existía un registro en SAHI para esta atención/productos (no se reinsertó).',
                'data' => [
                    'IdEsquemaEncabezado149' => $first['IdEsquemaEncabezado149'],
                    'IdEsquemaEncabezado150' => $first['IdEsquemaEncabezado150'],
                    'IdAtencion' => $atencionId,
                    'IdProductos' => $sahiProductoIds,
                    'already_exists' => true,
                    'existing_map' => $existingMap,
                ],
            ];
        }

        $usuarioSAHI = ASI_USUA::select('ASI_USUA.IdUsuario', 'hcePersonal.IdPersonal', 'hcePersonal.Nompersonal', 'hcePersonal.ApePersonal')
            ->join('hcePersonal', 'ASI_USUA.IdUsuario', 'hcePersonal.IdUsuario')
            ->where('ASI_USUA.IdUsuario', $medico->interface_id)
            ->first();
        if (! $usuarioSAHI) {
            return ['ok' => false, 'status' => 422, 'message' => 'El médico no se encuentra registrado en SAHI. Verifique que el usuario exista y tenga hcePersonal asociado.'];
        }

        $idUsuario = (int) $usuarioSAHI->IdUsuario;
        $idPersonal = (int) $usuarioSAHI->IdPersonal;
        $nomMedico = trim(($usuarioSAHI->Nompersonal ?? '').' '.($usuarioSAHI->ApePersonal ?? ''));

        $ubicacion = Atencion::select('IdUbicacionActual', 'FecIngreso')
            ->where('idAtencion', $atencionId)
            ->first();
        if (! $ubicacion || ! $ubicacion->IdUbicacionActual) {
            return ['ok' => false, 'status' => 422, 'message' => 'No se pudo obtener la ubicación actual (IdUbicacionActual) de la atención en SAHI.'];
        }
        $idUbicacionActual = (int) $ubicacion->IdUbicacionActual;

        if (! empty($ubicacion->FecIngreso)) {
            try {
                $fecIngreso = Carbon::parse($ubicacion->FecIngreso);
                $fecRegCarbon = Carbon::parse(str_replace('T', ' ', $fecRegistro));
                if ($fecRegCarbon->lt($fecIngreso)) {
                    $fecRegistro = Carbon::now()->format('Y-m-d\TH:i:s');
                }
            } catch (\Throwable) {
                // Conservar $fecRegistro si FecIngreso no es parseable
            }
        }

        $consec1 = $this->incrementSisTablaConsecutivo('hceEsquemaEncabeza');
        $this->incrementHceEsquemaConsecutivo(149);

        $this->insertEncabezadoEsquema([
            'IdEsquemaEncabezado' => $consec1,
            'IdEsquema' => 149,
            'idEncabezadoPadre' => $consec1,
            'IdUbicacion' => $idUbicacionActual,
            'idAtencion' => $atencionId,
            'IdUsuarioR' => $idUsuario,
            'FecRegistro' => $fecRegistro,
            'IdEstudio' => $estudioTag,
        ]);

        $this->insertEsquemaAtencion([
            'IdEsquemadeAtencion' => $consec1,
            'IdEsquema' => 149,
            'IdAtencion' => $atencionId,
            'IdUbicacion' => $idUbicacionActual,
            'IdMedico' => $idPersonal,
            'FecEsquema' => $fecRegistro,
            'FecCerrado' => $fecRegistro,
            'IdUsuarioR' => $idUsuario,
        ]);

        $this->insertMemo([
            'IdMemo' => 1,
            'IdEsquemaEncabezado' => $consec1,
            'DesMemo' => $memo,
        ]);

        $this->insertDetalleMedico([
            'IdEsquemaEncabezado' => $consec1,
            'FecRegistro' => $fecRegistro,
            'IdUsuarioR' => $idUsuario,
            'NomMedico' => $nomMedico,
        ]);

        $consec2 = $this->incrementSisTablaConsecutivo('hceEsquemaEncabeza');
        $this->insertEncabezadoEsquema([
            'IdEsquemaEncabezado' => $consec2,
            'IdEsquema' => 150,
            'idEncabezadoPadre' => $consec1,
            'IdUbicacion' => $idUbicacionActual,
            'idAtencion' => $atencionId,
            'IdUsuarioR' => $idUsuario,
            'FecRegistro' => $fecRegistro,
            'IdEstudio' => $estudioTag,
        ]);

        $i = 0;
        foreach ($productosSAHI as $p) {
            $i++;
            $this->insertDetalleProducto([
                'IdDetalleValor' => $i,
                'IdEsquemaEncabezado' => $consec2,
                'IdUsuarioR' => $idUsuario,
                'FecRegistro' => $fecRegistro,
                'IdProducto' => $p->IdProducto,
                'NomProducto' => $p->NomProducto,
                'CodLegal' => $p->CodLegal,
            ]);
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Ecografía enviada a SAHI correctamente.',
            'data' => [
                'IdEsquemaEncabezado149' => $consec1,
                'IdEsquemaEncabezado150' => $consec2,
                'IdAtencion' => $atencionId,
                'IdProductos' => $productoIds,
                'ProductosCount' => count($productoIds),
                'already_exists' => false,
            ],
        ];
    }

    /**
     * Actualiza el estado de los productos de ecografía como ENVIADOS tras el éxito en SAHI.
     *
     * @param  array  $ecoProdIds  Identificadores de los productos a actualizar
     * @param  mixed  $ecoProds  Colección de productos de la ecografía
     * @param  array  $result  Resultado del envío con los consecutivos de SAHI
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function updateProductsAfterSahiSend(array $ecoProdIds, $ecoProds, array $result): void
    {
        DB::transaction(function () use ($ecoProdIds, $ecoProds, $result) {
            $data = $result['data'] ?? [];
            $id149 = $data['IdEsquemaEncabezado149'] ?? null;
            $id150 = $data['IdEsquemaEncabezado150'] ?? null;
            $existingMap = $data['existing_map'] ?? null;

            if (is_array($existingMap) && ! empty($existingMap)) {
                foreach ($ecoProds as $row) {
                    $pid = (int) ($row->producto_id ?? 0);
                    $ex = $pid && isset($existingMap[$pid]) ? $existingMap[$pid] : null;
                    EcografiaProducto::where('id', $row->id)->update([
                        'estado_envio_sahi' => 'ENVIADO',
                        'fechor_envio_sahi' => now(),
                        'sahi_esquema_149' => $ex['IdEsquemaEncabezado149'] ?? $id149,
                        'sahi_esquema_150' => $ex['IdEsquemaEncabezado150'] ?? $id150,
                        'error_envio_sahi' => null,
                    ]);
                }

                return;
            }

            EcografiaProducto::whereIn('id', $ecoProdIds)->update([
                'estado_envio_sahi' => 'ENVIADO',
                'fechor_envio_sahi' => now(),
                'sahi_esquema_149' => $id149,
                'sahi_esquema_150' => $id150,
                'error_envio_sahi' => null,
            ]);
        });
    }

    /**
     * Marca un conjunto de productos de ecografía como ERROR de envío a SAHI.
     *
     * @param  array  $ecografiaProductoIds  Identificadores de los productos a marcar
     * @param  string  $error  Mensaje de error a registrar
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function markEnvioErrorMany(array $ecografiaProductoIds, string $error): void
    {
        $ids = array_values(array_filter(array_map('intval', $ecografiaProductoIds)));
        if (empty($ids)) {
            return;
        }

        try {
            DB::transaction(function () use ($ids, $error) {
                EcografiaProducto::whereIn('id', $ids)
                    ->where(function ($q) {
                        $q->whereNull('estado_envio_sahi')
                            ->orWhere('estado_envio_sahi', '!=', 'ENVIADO');
                    })
                    ->update([
                        'estado_envio_sahi' => 'ERROR',
                        'fechor_envio_sahi' => DB::raw('COALESCE(fechor_envio_sahi, NOW())'),
                        'error_envio_sahi' => $error,
                    ]);
            });
        } catch (\Throwable $e) {
            Log::warning('No se pudo marcar ERROR en ecografias_productos (SAHI).', [
                'ids' => $ids,
                'error' => $error,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Incrementa y persiste el consecutivo de una tabla de SAHI para generar nuevos esquemas.
     *
     * @param  string  $nomTabla  Nombre de la tabla SAHI cuyo consecutivo se incrementa
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function incrementSisTablaConsecutivo(string $nomTabla): int
    {
        $row = sisTabla::where('NomTabla', $nomTabla)
            ->where('IdTabla', '>', 0)
            ->firstOrFail();
        $row->Consecutivo = (int) $row->Consecutivo + 1;
        $row->save();

        return (int) $row->Consecutivo;
    }

    /**
     * Incrementa el consecutivo del esquema padre en la tabla HceEsquema de SAHI.
     *
     * @param  int  $idEsquema  Identificador del esquema en SAHI
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function incrementHceEsquemaConsecutivo(int $idEsquema): void
    {
        $encabezadoPadre = HceEsquema::where('IdEsquema', $idEsquema)->firstOrFail();
        $encabezadoPadre->IdConsecutivoEsq = (int) $encabezadoPadre->IdConsecutivoEsq + 1;
        $encabezadoPadre->save();
    }

    /**
     * Inserta un registro de encabezado de esquema en la tabla hceEsquemaEncabeza de SAHI.
     *
     * @param  array  $data  Datos del encabezado: IdEsquemaEncabezado, IdEsquema, idEncabezadoPadre, IdUbicacion, idAtencion, IdUsuarioR, FecRegistro
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function insertEncabezadoEsquema(array $data): hceEsquemaEncabeza
    {
        $row = new hceEsquemaEncabeza;
        $row->IdEsquemaEncabezado = $data['IdEsquemaEncabezado'];
        $row->IdEsquema = $data['IdEsquema'];
        $row->idEncabezadoPadre = $data['idEncabezadoPadre'];
        $row->ValEsquemaConsecutivo = 1;
        $row->valDetConsecutivo = 0;
        $row->IdUbicacion = $data['IdUbicacion'];
        $row->idAtencion = $data['idAtencion'];
        $row->ValUltimoNroRegistro = 1;
        $row->IndActivado = 1;
        $row->IndHabilitado = 1;
        $row->IdUsuarioR = $data['IdUsuarioR'];
        $row->FecRegistro = $data['FecRegistro'];
        $row->IdProductoR = 0;
        $row->NomProducto = '';
        $row->CodProducto = '';
        $row->IdEstudio = (string) ($data['IdEstudio'] ?? '');
        $row->save();

        return $row;
    }

    /**
     * Inserta el registro de esquema de atención en la tabla hceEsquemasdeAte de SAHI.
     *
     * @param  array  $data  Datos de la relación: IdEsquemadeAtencion, IdEsquema, IdAtencion, IdUbicacion, IdMedico, FecEsquema, FecCerrado, IdUsuarioR
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function insertEsquemaAtencion(array $data): hceEsquemasdeAte
    {
        $row = new hceEsquemasdeAte;
        $row->IdEsquemadeAtencion = $data['IdEsquemadeAtencion'];
        $row->IdEsquema = $data['IdEsquema'];
        $row->IdAtencion = $data['IdAtencion'];
        $row->IdUbicacion = $data['IdUbicacion'];
        $row->idTraslado = 1;
        $row->IdMedico = $data['IdMedico'];
        $row->FecEsquema = $data['FecEsquema'];
        $row->IndHabilitado = 1;
        $row->IndActivado = 1;
        $row->FecCerrado = $data['FecCerrado'];
        $row->IdUsuarioR = $data['IdUsuarioR'];
        $row->save();

        return $row;
    }

    /**
     * Inserta el memo con el texto del reporte en la tabla hceEsquemaDetMemo de SAHI.
     *
     * @param  array  $data  Datos del memo: IdMemo, IdEsquemaEncabezado, DesMemo
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function insertMemo(array $data): hceEsquemaDetMemo
    {
        $row = new hceEsquemaDetMemo;
        $row->IdMemo = $data['IdMemo'];
        $row->IdEsquemaEncabezado = $data['IdEsquemaEncabezado'];
        $row->DesMemo = $data['DesMemo'];
        $row->save();

        return $row;
    }

    /**
     * Inserta el detalle del médico transcriptor en la tabla hceEsquemaDetProc de SAHI.
     *
     * @param  array  $data  Datos del detalle: IdEsquemaEncabezado, FecRegistro, IdUsuarioR, NomMedico
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function insertDetalleMedico(array $data): hceEsquemaDetProc
    {
        $row = new hceEsquemaDetProc;
        $row->IdDetalleValor = 1;
        $row->IdEsquemaEncabezado = $data['IdEsquemaEncabezado'];
        $row->ValNroRegistro = 1;
        $fecTexto = str_replace('T', ' ', (string) $data['FecRegistro']);
        $row->ValVarChar1 = $fecTexto;
        $row->ValVarChar2 = $fecTexto;
        $row->ValVarChar3 = '';
        $row->ValVarChar4 = 'MEMO1';
        $row->ValVarChar5 = '';
        $row->ValVarChar6 = '';
        $row->ValVarChar7 = '0';
        $row->ValVarChar8 = '1551';
        $row->ValVarChar9 = $data['NomMedico'];
        $row->ValVarChar10 = '';
        $row->ValVarChar11 = '';
        $row->ValVarChar12 = '';
        $row->ValVarChar13 = '';
        $row->ValVarChar14 = '';
        $row->ValVarChar15 = '';
        $row->ValVarChar16 = '';
        $row->ValVarChar17 = '';
        $row->ValVarChar18 = '';
        $row->ValVarChar19 = '';
        $row->ValVarChar20 = '';
        $row->IdUsuarioR = $data['IdUsuarioR'];
        $row->FecRegistro = $data['FecRegistro'];
        $row->save();

        return $row;
    }

    /**
     * Inserta el detalle del producto CUPS en la tabla hceEsquemaDetProc de SAHI.
     *
     * @param  array  $data  Datos del producto: IdDetalleValor, IdEsquemaEncabezado, IdUsuarioR, FecRegistro, IdProducto, NomProducto, CodLegal
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function insertDetalleProducto(array $data): hceEsquemaDetProc
    {
        $row = new hceEsquemaDetProc;
        $row->IdDetalleValor = (int) ($data['IdDetalleValor'] ?? 1);
        $row->IdEsquemaEncabezado = $data['IdEsquemaEncabezado'];
        $row->ValNroRegistro = 1;
        $row->ValVarChar1 = (string) $data['IdProducto'];
        $row->ValVarChar2 = (string) $data['NomProducto'];
        $row->ValVarChar3 = (string) $data['CodLegal'];
        $row->ValVarChar4 = '';
        $row->ValVarChar5 = '';
        $row->ValVarChar6 = '';
        $row->ValVarChar7 = '';
        $row->ValVarChar8 = '';
        $row->ValVarChar9 = '';
        $row->ValVarChar10 = '';
        $row->ValVarChar11 = '';
        $row->ValVarChar12 = '';
        $row->ValVarChar13 = '';
        $row->ValVarChar14 = '';
        $row->ValVarChar15 = '';
        $row->ValVarChar16 = '';
        $row->ValVarChar17 = '';
        $row->ValVarChar18 = '';
        $row->ValVarChar19 = '';
        $row->ValVarChar20 = '';
        $row->IdUsuarioR = $data['IdUsuarioR'];
        $row->FecRegistro = $data['FecRegistro'];
        $row->save();

        return $row;
    }

    /**
     * Busca si ya existe en SAHI un esquema 150 perteneciente específicamente a la ecografía indicada,
     * evitando colisiones con otros estudios del mismo procedimiento dentro de la misma atención.
     *
     * @param  int  $ecografiaId  Identificador de la ecografía en LIDiag.
     * @param  int  $atencionId  Identificador de la atención en SAHI.
     * @param  int  $productoId  Identificador del producto en SAHI (`ProProducto.IdProducto`).
     * @return array{IdEsquemaEncabezado149:int,IdEsquemaEncabezado150:int}|null
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    public function findExistingEsquemaParaEcografia(int $ecografiaId, int $atencionId, int $productoId): ?array
    {
        $estudioTag = $this->formatEstudioTag($ecografiaId);

        // 1. Búsqueda inequívoca por etiqueta IdEstudio asignada a esta ecografía (soporta múltiples productos en IdDetalleValor >= 1)
        $row = DB::connection('sqlsrv')
            ->table('hceEsquemaEncabeza as e150')
            ->join('hceEsquemaDetProc as d', 'd.IdEsquemaEncabezado', '=', 'e150.IdEsquemaEncabezado')
            ->where('e150.IdEsquema', 150)
            ->where('e150.idAtencion', $atencionId)
            ->where('e150.IdEstudio', $estudioTag)
            ->where('d.ValNroRegistro', 1)
            ->where('d.ValVarChar1', (string) $productoId)
            ->orderByDesc('e150.IdEsquemaEncabezado')
            ->first([
                'e150.IdEsquemaEncabezado as IdEsquemaEncabezado150',
                'e150.idEncabezadoPadre as IdEsquemaEncabezado149',
            ]);

        // 2. Fallback para registros históricos sin IdEstudio, excluyendo esquemas de otras ecografías
        if (! $row) {
            $ocupadosPorOtras = $this->obtenerEsquemasOcupadosPorOtrasEcografias($ecografiaId, $atencionId);

            $query = DB::connection('sqlsrv')
                ->table('hceEsquemaEncabeza as e150')
                ->join('hceEsquemaDetProc as d', 'd.IdEsquemaEncabezado', '=', 'e150.IdEsquemaEncabezado')
                ->where('e150.IdEsquema', 150)
                ->where('e150.idAtencion', $atencionId)
                ->where(function ($q) use ($estudioTag) {
                    $q->whereNull('e150.IdEstudio')
                        ->orWhere('e150.IdEstudio', '')
                        ->orWhere('e150.IdEstudio', $estudioTag);
                })
                ->where('d.ValNroRegistro', 1)
                ->where('d.ValVarChar1', (string) $productoId);

            if (! empty($ocupadosPorOtras)) {
                $query->whereNotIn('e150.IdEsquemaEncabezado', $ocupadosPorOtras);
            }

            $row = $query
                ->orderByDesc('e150.IdEsquemaEncabezado')
                ->first([
                    'e150.IdEsquemaEncabezado as IdEsquemaEncabezado150',
                    'e150.idEncabezadoPadre as IdEsquemaEncabezado149',
                ]);
        }

        if (! $row) {
            return null;
        }

        $id149 = (int) ($row->IdEsquemaEncabezado149 ?? 0);
        $id150 = (int) ($row->IdEsquemaEncabezado150 ?? 0);
        if ($id149 <= 0 || $id150 <= 0) {
            return null;
        }

        $parentOk = DB::connection('sqlsrv')
            ->table('hceEsquemaEncabeza')
            ->where('IdEsquemaEncabezado', $id149)
            ->where('IdEsquema', 149)
            ->exists();

        if (! $parentOk) {
            return null;
        }

        return [
            'IdEsquemaEncabezado149' => $id149,
            'IdEsquemaEncabezado150' => $id150,
        ];
    }

    /**
     * Obtiene los IDs de `sahi_esquema_150` en la atención que pertenecen legítimamente a otras ecografías,
     * resolviendo colisiones heredadas por timestamp respecto a `FecRegistro` en SAHI.
     *
     * @param  int  $ecografiaId  Ecografía actual que solicita el envío.
     * @param  int  $atencionId  Atención de SAHI compartida.
     * @return array<int>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    private function obtenerEsquemasOcupadosPorOtrasEcografias(int $ecografiaId, int $atencionId): array
    {
        $filas = EcografiaProducto::query()
            ->join('ecografias as e', 'e.id', '=', 'ecografias_productos.ecografia_id')
            ->where('e.atencion_id', (string) $atencionId)
            ->whereNotNull('ecografias_productos.sahi_esquema_150')
            ->get([
                'ecografias_productos.ecografia_id',
                'ecografias_productos.sahi_esquema_150',
                'ecografias_productos.fechor_envio_sahi',
                'ecografias_productos.fechor_lectura',
            ]);

        $porEsquema = $filas->groupBy('sahi_esquema_150');
        $ocupados = [];

        foreach ($porEsquema as $esquema150 => $grupo) {
            $ecoIds = $grupo->pluck('ecografia_id')->map(fn ($id) => (int) $id)->unique()->values();
            if ($ecoIds->count() === 1) {
                $unicoDueno = $ecoIds->first();
                if ($unicoDueno !== $ecografiaId) {
                    $ocupados[] = (int) $esquema150;
                }

                continue;
            }

            if ($ecoIds->contains($ecografiaId)) {
                $duenoReal = $this->resolverDuenoLegitimoDesdeGrupo((int) $esquema150, $grupo);
                if ($duenoReal !== null && $duenoReal !== $ecografiaId) {
                    $ocupados[] = (int) $esquema150;
                }
            } else {
                $ocupados[] = (int) $esquema150;
            }
        }

        return array_values(array_unique($ocupados));
    }

    /**
     * Determina la ecografía legítimamente dueña de un `sahi_esquema_150` cuando existen múltiples registros
     * locales apuntando al mismo esquema en MySQL.
     *
     * @param  int  $esquema150  ID del esquema 150 en SAHI.
     * @param  ConfigSede|null  $sede  Sede para configurar conexión `sqlsrv`.
     * @return int|null Identificador de la `ecografia_id` dueña o null si no fue posible determinarlo.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    private function resolverDuenoLegitimoEsquema(int $esquema150, ?ConfigSede $sede = null): ?int
    {
        $grupo = EcografiaProducto::query()
            ->where('sahi_esquema_150', $esquema150)
            ->get(['ecografia_id', 'fechor_envio_sahi', 'fechor_lectura']);

        $ecoIds = $grupo->pluck('ecografia_id')->map(fn ($id) => (int) $id)->unique()->values();
        if ($ecoIds->count() <= 1) {
            return $ecoIds->first();
        }

        try {
            SahiConnectionHelper::configureForSede($sede);

            return $this->resolverDuenoLegitimoDesdeGrupo($esquema150, $grupo);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resuelve el dueño legítimo comparando `IdEstudio` y proximidad de `FecRegistro` en `sqlsrv`
     * frente a `fechor_envio_sahi`/`fechor_lectura` del grupo candidato.
     *
     * @param  int  $esquema150  ID del esquema 150.
     * @param  Collection<int, object>  $grupo  Registros candidatos en MySQL.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    private function resolverDuenoLegitimoDesdeGrupo(int $esquema150, $grupo): ?int
    {
        $encabezado = DB::connection('sqlsrv')
            ->table('hceEsquemaEncabeza')
            ->where('IdEsquemaEncabezado', $esquema150)
            ->where('IdEsquema', 150)
            ->first(['IdEstudio', 'FecRegistro']);

        if (! $encabezado) {
            return null;
        }

        $idEstudio = trim((string) ($encabezado->IdEstudio ?? ''));
        if (preg_match('/^LID-ECO-(\d+)$/', $idEstudio, $m)) {
            return (int) $m[1];
        }

        if (empty($encabezado->FecRegistro)) {
            return null;
        }

        $fecSahi = Carbon::parse($encabezado->FecRegistro);
        $mejorEcoId = null;
        $menorDiferencia = PHP_INT_MAX;

        foreach ($grupo as $cand) {
            $fechaCandidato = $cand->fechor_envio_sahi ?: $cand->fechor_lectura;
            if (empty($fechaCandidato)) {
                continue;
            }
            $diff = abs($fecSahi->diffInSeconds(Carbon::parse($fechaCandidato), false));
            if ($diff < $menorDiferencia) {
                $menorDiferencia = $diff;
                $mejorEcoId = (int) $cand->ecografia_id;
            }
        }

        return $mejorEcoId;
    }

    /**
     * Limpia localmente en MySQL un vínculo SAHI heredado por error para una ecografía que no es su dueña.
     *
     * @param  int  $ecografiaId  Identificador de la ecografía a desvincular.
     * @param  int  $esquema150  Identificador del esquema 150 compartido erróneamente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-03
     */
    private function desvincularFalsoEnvioSahi(int $ecografiaId, int $esquema150): void
    {
        DB::transaction(function () use ($ecografiaId, $esquema150) {
            EcografiaProducto::where('ecografia_id', $ecografiaId)
                ->where('sahi_esquema_150', $esquema150)
                ->update([
                    'estado_envio_sahi' => null,
                    'fechor_envio_sahi' => null,
                    'sahi_esquema_149' => null,
                    'sahi_esquema_150' => null,
                    'error_envio_sahi' => null,
                ]);
        });
    }

    /**
     * Convierte HTML simple a texto plano limpiando etiquetas y normalizando saltos de línea.
     *
     * @param  string  $value  Cadena HTML a convertir
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    private function normalizeHtmlToText(string $value): string
    {
        $v = trim($value);
        if ($v === '') {
            return '';
        }

        $v = preg_replace('/<\s*br\s*\/?>/i', "\n", $v);
        $v = preg_replace('/<\/\s*(?:p|div|h[1-6])\s*>/i', "\n\n", $v);
        $v = str_ireplace(['&nbsp;', '&#160;'], ' ', $v);
        $v = strip_tags($v);
        $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $v = preg_replace('/\x{00A0}/u', ' ', $v);
        $v = preg_replace("/\r\n|\r/", "\n", $v);
        $v = preg_replace("/\n{3,}/", "\n\n", $v);

        return trim($v);
    }
}
