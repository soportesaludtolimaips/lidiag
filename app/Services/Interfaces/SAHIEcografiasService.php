<?php

namespace App\Services\Interfaces;

use App\Helpers\SahiConnectionHelper;
use App\Models\Configuracion\ConfigProducto;
use App\Models\Configuracion\ConfigSede;
use App\Models\Consentimientos\ConsentimientoPlantilla;
use App\Models\Consentimientos\EcografiaConsentimiento;
use App\Models\Interface\Sahi\facFacturaDet;
use App\Models\Interface\Sahi\FacMovimientoDet;
use App\Models\Worklist\WorklistOrden;
use App\Services\BaseService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SAHIEcografiasService extends BaseService
{
    /**
     * Lista y enriquece los productos de atención de SAHI para admisión de ecografías.
     * Soporta búsqueda por número de atención, número de documento, nombres de paciente
     * o rango de fechas (FecIngreso).
     *
     * Flujo del proceso:
     * 1. Configura la conexión a la base de datos de la sede si se suministra $sedeId.
     * 2. Resuelve los IDs de atención de SAHI según los criterios de búsqueda (atención, documento, nombres o fechas).
     * 3. Si no se encuentran atenciones o no hay criterios válidos, retorna una lista vacía exitosa.
     * 4. Consulta facturas (facFacturaDet) y órdenes/cargos (facMovimientoDet) de SAHI para las atenciones filtrando por grupos de ecografía/diagnóstico.
     * 5. Mapea el médico que ordenó el procedimiento desde hceProceOrden agrupado por atención.
     * 6. Cruza con los catálogos y admisiones existentes en LIDiag (ecografias, ecografias_productos, consentimientos y worklist).
     * 7. Retorna la colección estructurada y enriquecida para el módulo de admisión de ecografías.
     *
     * @param  int|string|null  $criterio  ID de atención, número de documento o nombre del paciente.
     * @param  string|null  $fechaIni  Fecha de inicio en formato YYYY-MM-DD.
     * @param  string|null  $fechaFin  Fecha de fin en formato YYYY-MM-DD.
     * @param  int|null  $sedeId  Identificador opcional de la sede activa.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2024-04-04
     */
    public function listarProductosAtencion(int|string|null $criterio = null, ?string $fechaIni = null, ?string $fechaFin = null, ?int $sedeId = null): array
    {
        try {
            if ($sedeId && $sedeId > 0) {
                $sede = ConfigSede::find($sedeId);
                if (! $sede || $sede->interface_software !== 'SAHI') {
                    return $this->success([], 'La sede seleccionada no tiene configurada interfaz con SAHI. Modo autónomo local activado.');
                }
                SahiConnectionHelper::configureForSede($sede);
            } else {
                return $this->success([], 'No se ha seleccionado una sede válida.');
            }

            $atencionIds = $this->resolverAtencionesIds($criterio, $fechaIni, $fechaFin);

            if (empty($atencionIds)) {
                return $this->success([]);
            }

            $gruposPermitidos = [44, 195, 156, 190, 204, 191];

            $quienOrdenoMap = DB::connection('sqlsrv')
                ->table('hceProceOrden')
                ->whereIn('IdAtencion', $atencionIds)
                ->orderByDesc('IdOrdenPro')
                ->get(['IdAtencion', 'NomResponsable'])
                ->groupBy('IdAtencion')
                ->map(fn ($group) => $group->first()->NomResponsable)
                ->all();

            $consulta1 = facFacturaDet::select([
                'admAtencion.IdAtencion',
                DB::raw("CONVERT(char(10), admAtencion.FecIngreso, 120) AS FecIngreso"),
                'genTipoDoc.IdTipoDoc',
                'genTipoDoc.CodTipoDoc',
                'genTipoDoc.NomTipoDoc',
                'admCliente.NumDocumento',
                'admCliente.PrimerNombre',
                'admCliente.SegundoNombre',
                'admCliente.PrimerApellido',
                'admCliente.SegundoApellido',
                DB::raw("CONVERT(char(10), admCliente.FecNacimiento, 120) AS FecNacimiento"),
                'admCliente.IdSexo',
                'admCliente.DirCasa',
                'admCliente.TelCasa',
                'proProducto.NomProducto',
                'proProducto.IdProducto',
                'proProducto.CodProducto',
                'proProducto.CodLegal',
                DB::raw("facFacturaDet.ValTotal AS 'ValProduc'"),
                'facFacturaDet.Cantidad',
                'conContrato.CodCon',
                'conContrato.DesContrato',
                'conPlan.DesPlan',
                'genTercero.NomTercero',
                DB::raw("COALESCE(genUbiAct.NomUbicacion, genUbiIng.NomUbicacion, '') AS NomUbicacion"),
                DB::raw("COALESCE(admCama.CodCama, '') AS Cama"),
            ])
                ->join('facFactura', 'facFacturaDet.IdFactura', '=', 'facFactura.IdFactura')
                ->join('proProducto', 'facFacturaDet.IdProducto', '=', 'proProducto.IdProducto')
                ->join('admAtencion', 'facFactura.IdDestino', '=', 'admAtencion.IdAtencion')
                ->leftJoin('admCama', 'admAtencion.IdCamaActual', '=', 'admCama.IdCama')
                ->leftJoin('genUbicacion as genUbiAct', 'admAtencion.IdUbicacionActual', '=', 'genUbiAct.IdUbicacion')
                ->leftJoin('genUbicacion as genUbiIng', 'admAtencion.IdUbicacionIng', '=', 'genUbiIng.IdUbicacion')
                ->join('admCliente', 'admAtencion.IdCliente', '=', 'admCliente.IdCliente')
                ->join('AdmAtencionContrato', 'admAtencion.IdAtencion', '=', 'AdmAtencionContrato.IdAtencion')
                ->join('conContrato', 'AdmAtencionContrato.IdContrato', '=', 'conContrato.IdContrato')
                ->join('conPlan', 'AdmAtencionContrato.IdPlan', '=', 'conPlan.IdPlan')
                ->join('genTercero', 'conContrato.IdTercero', '=', 'genTercero.IdTercero')
                ->join('genTipoDoc', 'admCliente.IdTipoDoc', '=', 'genTipoDoc.IdTipoDoc')
                ->whereIn('admAtencion.IdAtencion', $atencionIds)
                ->where('facFacturaDet.Cantidad', '>', 0)
                ->whereIn('proProducto.IdGrupo', $gruposPermitidos);

            $consulta2 = FacMovimientoDet::select([
                'admAtencion.IdAtencion',
                DB::raw("CONVERT(char(10), admAtencion.FecIngreso, 120) AS FecIngreso"),
                'genTipoDoc.IdTipoDoc',
                'genTipoDoc.CodTipoDoc',
                'genTipoDoc.NomTipoDoc',
                'admCliente.NumDocumento',
                'admCliente.PrimerNombre',
                'admCliente.SegundoNombre',
                'admCliente.PrimerApellido',
                'admCliente.SegundoApellido',
                DB::raw("CONVERT(char(10), admCliente.FecNacimiento, 120) AS FecNacimiento"),
                'admCliente.IdSexo',
                'admCliente.DirCasa',
                'admCliente.TelCasa',
                'proProducto.NomProducto',
                'proProducto.IdProducto',
                'proProducto.CodProducto',
                'proProducto.CodLegal',
                DB::raw("facMovimientoDet.ValVenta AS 'ValProduc'"),
                'facMovimientoDet.Cantidad',
                'conContrato.CodCon',
                'conContrato.DesContrato',
                'conPlan.DesPlan',
                'genTercero.NomTercero',
                DB::raw("COALESCE(genUbiAct.NomUbicacion, genUbiIng.NomUbicacion, '') AS NomUbicacion"),
                DB::raw("COALESCE(admCama.CodCama, '') AS Cama"),
            ])
                ->join('facMovimiento', 'facMovimientoDet.IdMovimiento', '=', 'facMovimiento.IdMovimiento')
                ->join('proProducto', 'facMovimientoDet.IdProducto', '=', 'proProducto.IdProducto')
                ->join('admAtencion', 'facMovimiento.IdDestino', '=', 'admAtencion.IdAtencion')
                ->leftJoin('admCama', 'admAtencion.IdCamaActual', '=', 'admCama.IdCama')
                ->leftJoin('genUbicacion as genUbiAct', 'admAtencion.IdUbicacionActual', '=', 'genUbiAct.IdUbicacion')
                ->leftJoin('genUbicacion as genUbiIng', 'admAtencion.IdUbicacionIng', '=', 'genUbiIng.IdUbicacion')
                ->join('admCliente', 'admAtencion.IdCliente', '=', 'admCliente.IdCliente')
                ->join('AdmAtencionContrato', 'admAtencion.IdAtencion', '=', 'AdmAtencionContrato.IdAtencion')
                ->join('conContrato', 'AdmAtencionContrato.IdContrato', '=', 'conContrato.IdContrato')
                ->join('conPlan', 'AdmAtencionContrato.IdPlan', '=', 'conPlan.IdPlan')
                ->join('genTercero', 'conContrato.IdTercero', '=', 'genTercero.IdTercero')
                ->join('genTipoDoc', 'admCliente.IdTipoDoc', '=', 'genTipoDoc.IdTipoDoc')
                ->whereIn('admAtencion.IdAtencion', $atencionIds)
                ->where('facMovimientoDet.Cantidad', '>', 0)
                ->whereIn('proProducto.IdGrupo', $gruposPermitidos);

            $atencionesSahi = $consulta1->union($consulta2)->get();

            $atencionesSahi->transform(function ($row) use ($quienOrdenoMap) {
                $row->quien_ordeno = $quienOrdenoMap[$row->IdAtencion] ?? null;

                return $row;
            });

            $moduloEcografiasId = 2;
            $cods = $atencionesSahi
                ->flatMap(fn ($r) => [
                    trim((string) ($r->CodProducto ?? '')),
                    trim((string) ($r->CodLegal ?? '')),
                ])
                ->filter()
                ->unique()
                ->values();

            $configProductosLista = ConfigProducto::query()
                ->select(['id', 'cod_cups', 'modulo_id'])
                ->whereIn('cod_cups', $cods->all())
                ->orderByRaw('CASE WHEN modulo_id = ? THEN 0 ELSE 1 END', [$moduloEcografiasId])
                ->orderBy('id')
                ->get();

            $productoIdsTodos = $configProductosLista->pluck('id')->unique()->values();

            $plantillasPorProductoId = ConsentimientoPlantilla::query()
                ->select(['id', 'producto_id'])
                ->where('config_modulo_id', $moduloEcografiasId)
                ->where('vigente', true)
                ->whereIn('producto_id', $productoIdsTodos->all())
                ->get()
                ->keyBy('producto_id');

            $configProductoPorCups = [];
            foreach ($configProductosLista->groupBy(fn ($cp) => trim((string) $cp->cod_cups)) as $cup => $grupo) {
                $conPlantilla = $grupo->first(fn ($cp) => $plantillasPorProductoId->has($cp->id));
                $preferido = $conPlantilla ?? $grupo->first();
                $configProductoPorCups[$cup] = [
                    'id' => (int) $preferido->id,
                    'tiene_plantilla' => (bool) $conPlantilla,
                ];
            }

            $tieneUbicacion = Schema::hasColumn('ecografias', 'ubicacion');
            $tieneCama = Schema::hasColumn('ecografias', 'cama');

            $selectLocal = [
                'ecografias.id as ecografia_id',
                'ecografias.medico_id',
                'ecografias.paciente_id',
                'ecografias.atencion_id',
                'ecografias.estado as estado_ecografia',
                'ecografias.created_at as eco_created_at',
                'ep.producto_id',
                'ep.id as ecografia_producto_id',
                'ep.medico_id as prod_medico_id',
                'ep.estado as estado_producto',
                'ep.lectura',
                'ep.opinion',
                'ep.fechor_lectura',
                'ep.estado_envio_sahi',
                'ep.fechor_envio_sahi',
                'ep.error_envio_sahi',
                'ep.sahi_esquema_149',
                'ep.sahi_esquema_150',
                'cp.cod_cups',
            ];

            if ($tieneUbicacion) {
                $selectLocal[] = 'ecografias.ubicacion';
            }
            if ($tieneCama) {
                $selectLocal[] = 'ecografias.cama';
            }

            $localQuery = DB::table('ecografias')
                ->join('ecografias_productos as ep', 'ep.ecografia_id', '=', 'ecografias.id')
                ->leftJoin('config_productos as cp', 'cp.id', '=', 'ep.producto_id')
                ->whereNull('ecografias.deleted_at')
                ->whereNull('ep.deleted_at')
                ->whereIn('ecografias.atencion_id', $atencionIds);

            if ($sedeId && $sedeId > 0 && Schema::hasColumn('ecografias', 'sede_id')) {
                $localQuery->where('ecografias.sede_id', $sedeId);
            }

            $localCollection = $localQuery->select($selectLocal)
                ->orderByRaw("CASE WHEN ecografias.estado = 'ANULADO' OR ep.estado = 'ANULADO' THEN 1 ELSE 0 END")
                ->orderByDesc('ecografias.id')
                ->orderByDesc('ep.id')
                ->get();

            $localByAtencion = $localCollection->groupBy(fn ($item) => (string) $item->atencion_id);

            $ecografiaProductoIds = $localCollection->pluck('ecografia_producto_id')->filter()->values();
            $consentimientos = EcografiaConsentimiento::query()
                ->select(['id', 'ecografia_producto_id', 'estado'])
                ->where('vigente', true)
                ->whereIn('ecografia_producto_id', $ecografiaProductoIds->all())
                ->get()
                ->keyBy('ecografia_producto_id');

            $ordenesWorklist = [];
            if ($ecografiaProductoIds->isNotEmpty()) {
                $ordenesWorklist = WorklistOrden::whereIn('ecografia_producto_id', $ecografiaProductoIds->all())
                    ->whereIn('estado', ['PENDIENTE', 'ADQUIRIDO', 'COMPLETADO'])
                    ->orderBy('id', 'desc')
                    ->get()
                    ->keyBy('ecografia_producto_id');
            }

            $atencionesAgrupadas = $this->agruparProductosPorAtencion(
                $atencionesSahi,
                $atencionIds,
                $localByAtencion,
                $configProductoPorCups,
                $consentimientos,
                $ordenesWorklist
            );

            return $this->success($atencionesAgrupadas);
        } catch (\Throwable $e) {
            Log::error('Error consultando atenciones de ecografías en SAHI: '.$e->getMessage(), [
                'criterio' => $criterio,
                'fechaIni' => $fechaIni,
                'fechaFin' => $fechaFin,
                'sedeId' => $sedeId,
                'trace' => $e->getTraceAsString(),
            ]);

            $mensajeUsuario = 'No fue posible conectar con el servidor SAHI (SQL Server)';
            if (str_contains($e->getMessage(), 'Login failed') || str_contains($e->getMessage(), 'Access denied')) {
                $mensajeUsuario .= ': Error de autenticación en la base de datos de SAHI.';
            } elseif (str_contains($e->getMessage(), 'Connection refused') || str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), '08001')) {
                $mensajeUsuario .= ': El servidor no responde o no es accesible en la red.';
            } else {
                $mensajeUsuario .= ': '.$e->getMessage();
            }

            return $this->error($mensajeUsuario, 503);
        }
    }

    /**
     * Resuelve una lista de IDs de atención en SAHI según criterios de búsqueda.
     *
     * @param  int|string|null  $criterio  Número de atención, cédula o nombres de paciente.
     * @param  string|null  $fechaIni  Fecha de inicio (YYYY-MM-DD).
     * @param  string|null  $fechaFin  Fecha de fin (YYYY-MM-DD).
     * @return array<int>
     */
    private function resolverAtencionesIds(int|string|null $criterio = null, ?string $fechaIni = null, ?string $fechaFin = null): array
    {
        $criterio = trim((string) $criterio);

        if (empty($criterio) && empty($fechaIni) && empty($fechaFin)) {
            return [];
        }

        $atencionIds = [];

        if (! empty($criterio)) {
            if (is_numeric($criterio)) {
                $directo = DB::connection('sqlsrv')
                    ->table('admAtencion')
                    ->where('IdAtencion', (int) $criterio)
                    ->value('IdAtencion');

                if ($directo) {
                    $atencionIds[] = (int) $directo;
                }

                $queryDoc = DB::connection('sqlsrv')
                    ->table('admAtencion')
                    ->join('admCliente', 'admCliente.IdCliente', '=', 'admAtencion.IdCliente')
                    ->where('admCliente.NumDocumento', $criterio)
                    ->where('admAtencion.IndActivado', 1);

                if ($fechaIni) {
                    $queryDoc->whereRaw('admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)', ["{$fechaIni} 00:00:00"]);
                }
                if ($fechaFin) {
                    $queryDoc->whereRaw('admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)', ["{$fechaFin} 23:59:59"]);
                }

                $porDoc = $queryDoc->orderByDesc('admAtencion.IdAtencion')
                    ->limit(20)
                    ->pluck('admAtencion.IdAtencion')
                    ->all();

                $atencionIds = array_values(array_unique(array_merge($atencionIds, $porDoc)));
            } else {
                $tokens = array_filter(explode(' ', $criterio));
                $queryNombre = DB::connection('sqlsrv')
                    ->table('admAtencion')
                    ->join('admCliente', 'admCliente.IdCliente', '=', 'admAtencion.IdCliente')
                    ->where('admAtencion.IndActivado', 1)
                    ->select('admAtencion.IdAtencion');

                foreach ($tokens as $token) {
                    $queryNombre->where(function ($sub) use ($token) {
                        $sub->where('admCliente.PrimerNombre', 'LIKE', "%{$token}%")
                            ->orWhere('admCliente.SegundoNombre', 'LIKE', "%{$token}%")
                            ->orWhere('admCliente.PrimerApellido', 'LIKE', "%{$token}%")
                            ->orWhere('admCliente.SegundoApellido', 'LIKE', "%{$token}%");
                    });
                }

                if ($fechaIni) {
                    $queryNombre->whereRaw('admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)', ["{$fechaIni} 00:00:00"]);
                }
                if ($fechaFin) {
                    $queryNombre->whereRaw('admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)', ["{$fechaFin} 23:59:59"]);
                }

                $atencionIds = $queryNombre->orderByDesc('admAtencion.IdAtencion')
                    ->limit(20)
                    ->pluck('admAtencion.IdAtencion')
                    ->all();
            }
        } else {
            // Cuando la búsqueda es puramente por rango de fechas (sin documento/nombre),
            // filtramos las atenciones buscando directamente en movimientos y facturas que contengan
            // productos de los grupos asistenciales permitidos. Esto evita escanear miles de atenciones
            // ajenas a ecografías y asegura que los resultados devueltos tengan estudios válidos.
            $gruposPermitidos = [44, 195, 156, 190, 204, 191];

            $queryMov = DB::connection('sqlsrv')
                ->table('facMovimientoDet')
                ->join('facMovimiento', 'facMovimientoDet.IdMovimiento', '=', 'facMovimiento.IdMovimiento')
                ->join('proProducto', 'facMovimientoDet.IdProducto', '=', 'proProducto.IdProducto')
                ->join('admAtencion', 'facMovimiento.IdDestino', '=', 'admAtencion.IdAtencion')
                ->whereIn('proProducto.IdGrupo', $gruposPermitidos)
                ->where('facMovimientoDet.Cantidad', '>', 0);

            $queryFac = DB::connection('sqlsrv')
                ->table('facFacturaDet')
                ->join('facFactura', 'facFacturaDet.IdFactura', '=', 'facFactura.IdFactura')
                ->join('proProducto', 'facFacturaDet.IdProducto', '=', 'proProducto.IdProducto')
                ->join('admAtencion', 'facFactura.IdDestino', '=', 'admAtencion.IdAtencion')
                ->whereIn('proProducto.IdGrupo', $gruposPermitidos)
                ->where('facFacturaDet.Cantidad', '>', 0);

            if ($fechaIni) {
                $queryMov->whereRaw('admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)', ["{$fechaIni} 00:00:00"]);
                $queryFac->whereRaw('admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)', ["{$fechaIni} 00:00:00"]);
            }
            if ($fechaFin) {
                $queryMov->whereRaw('admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)', ["{$fechaFin} 23:59:59"]);
                $queryFac->whereRaw('admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)', ["{$fechaFin} 23:59:59"]);
            }

            $idsMov = $queryMov->select('admAtencion.IdAtencion')->distinct()->pluck('admAtencion.IdAtencion')->all();
            $idsFac = $queryFac->select('admAtencion.IdAtencion')->distinct()->pluck('admAtencion.IdAtencion')->all();

            $atencionIds = array_values(array_unique(array_merge($idsMov, $idsFac)));
            rsort($atencionIds);
            $atencionIds = array_slice($atencionIds, 0, 50);

            // Fallback preventivo por si no hubiese movimientos ni facturas en ese rango
            if (empty($atencionIds)) {
                $queryFechas = DB::connection('sqlsrv')
                    ->table('admAtencion')
                    ->select('admAtencion.IdAtencion');

                if ($fechaIni) {
                    $queryFechas->whereRaw('admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)', ["{$fechaIni} 00:00:00"]);
                }
                if ($fechaFin) {
                    $queryFechas->whereRaw('admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)', ["{$fechaFin} 23:59:59"]);
                }

                $atencionIds = $queryFechas->orderByDesc('admAtencion.IdAtencion')
                    ->limit(30)
                    ->pluck('admAtencion.IdAtencion')
                    ->all();
            }
        }

        return $atencionIds;
    }

    /**
     * Agrupa los productos consultados en SAHI por atención, resolviendo su estado local en LIDiag sin colisiones.
     *
     * Flujo del proceso:
     * 1. Indexa las filas de SAHI por `IdAtencion` respetando el orden de `$atencionIds`.
     * 2. Empareja 1 a 1 cada producto de SAHI con los registros locales de LIDiag consumiendo cada `ecografia_producto_id` una sola vez.
     * 3. Calcula métricas consolidadas de la atención (total de productos, cantidades, valor total y estado resumen).
     *
     * @param  Collection<int, object>  $atencionesSahi  Filas crudas devueltas por SAHI.
     * @param  array<int>  $atencionIds  IDs de atención ordenados según la búsqueda.
     * @param  Collection<string, Collection<int, object>>  $localByAtencion  Admisiones locales agrupadas por atención.
     * @param  array<string, array{id:int,tiene_plantilla:bool}>  $configProductoPorCups  Mapa de configuración de productos por CUPS.
     * @param  Collection<int, EcografiaConsentimiento>  $consentimientos  Consentimientos vigentes indexados por `ecografia_producto_id`.
     * @param  Collection<int, WorklistOrden>|array  $ordenesWorklist  Órdenes Worklist activas indexadas por `ecografia_producto_id`.
     * @return array<int, array<string, mixed>>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    private function agruparProductosPorAtencion(
        Collection $atencionesSahi,
        array $atencionIds,
        Collection $localByAtencion,
        array $configProductoPorCups,
        Collection $consentimientos,
        Collection|array $ordenesWorklist
    ): array {
        $porAtencion = $atencionesSahi->groupBy(fn ($row) => (string) $row->IdAtencion);
        $resultado = [];

        foreach ($atencionIds as $atencionIdRaw) {
            $atencionKey = (string) $atencionIdRaw;
            $rows = $porAtencion->get($atencionKey);
            if (! $rows || $rows->isEmpty()) {
                continue;
            }

            $localRows = $localByAtencion->get($atencionKey, collect());
            $consumedLocalIds = [];
            $productos = [];
            $pacienteId = null;
            $ubicacionLocal = null;
            $camaLocal = null;
            $valorTotal = 0.0;
            $cantidadTotal = 0.0;
            $totalAgendados = 0;
            $totalPendientes = 0;
            $totalLeidos = 0;
            $totalAnulados = 0;
            $ecografiasIds = [];
            $textosBusqueda = [];

            foreach ($rows as $row) {
                $match = $this->resolverMatchLocalProducto($row, $localRows, $consumedLocalIds);
                $prod = $this->construirProductoAtencion(
                    $row,
                    $match,
                    $configProductoPorCups,
                    $consentimientos,
                    $ordenesWorklist
                );

                if (! $pacienteId && ! empty($match?->paciente_id)) {
                    $pacienteId = (int) $match->paciente_id;
                }
                if (! $ubicacionLocal && ! empty($match?->ubicacion)) {
                    $ubicacionLocal = (string) $match->ubicacion;
                }
                if (! $camaLocal && ! empty($match?->cama)) {
                    $camaLocal = (string) $match->cama;
                }

                $valorTotal += $prod['val_total'];
                $cantidadTotal += $prod['Cantidad'];

                if ($prod['ya_agendado']) {
                    $totalAgendados++;
                    if (! empty($prod['ecografia_id'])) {
                        $ecografiasIds[] = (int) $prod['ecografia_id'];
                    }
                    if ($prod['estado_ecografia'] === 'LEIDO') {
                        $totalLeidos++;
                    }
                } else {
                    $totalPendientes++;
                    if ($prod['estado_ecografia'] === 'ANULADO') {
                        $totalAnulados++;
                    }
                }

                $textosBusqueda[] = trim("{$prod['CodProducto']} {$prod['NomProducto']}");
                $productos[] = $prod;
            }

            $base = $rows->first();
            $ecografiasIds = array_values(array_unique($ecografiasIds));
            $estadoResumen = $this->resolverEstadoResumenAtencion(
                $totalAgendados,
                $totalPendientes,
                $totalLeidos,
                $totalAnulados
            );

            $resultado[] = [
                'IdAtencion' => $base->IdAtencion,
                'FecIngreso' => $base->FecIngreso,
                'IdTipoDoc' => $base->IdTipoDoc,
                'CodTipoDoc' => $base->CodTipoDoc,
                'NomTipoDoc' => $base->NomTipoDoc,
                'NumDocumento' => $base->NumDocumento,
                'PrimerNombre' => $base->PrimerNombre,
                'SegundoNombre' => $base->SegundoNombre,
                'PrimerApellido' => $base->PrimerApellido,
                'SegundoApellido' => $base->SegundoApellido,
                'FecNacimiento' => $base->FecNacimiento,
                'IdSexo' => $base->IdSexo,
                'DirCasa' => $base->DirCasa,
                'TelCasa' => $base->TelCasa,
                'CodCon' => $base->CodCon,
                'DesContrato' => $base->DesContrato,
                'DesPlan' => $base->DesPlan,
                'NomTercero' => $base->NomTercero,
                'NomUbicacion' => $base->NomUbicacion,
                'Cama' => $base->Cama,
                'ubicacion' => ! empty($base->NomUbicacion) ? $base->NomUbicacion : $ubicacionLocal,
                'cama' => ! empty($base->Cama) ? $base->Cama : $camaLocal,
                'quien_ordeno' => $base->quien_ordeno ?? null,
                'paciente_id' => $pacienteId,
                'id' => $ecografiasIds[0] ?? null,
                'ecografia_id' => $ecografiasIds[0] ?? null,
                'ecografias_ids' => $ecografiasIds,
                'estado_ecografia' => $estadoResumen,
                'total_productos' => count($productos),
                'cantidad_total' => $cantidadTotal,
                'valor_total' => $valorTotal,
                'total_agendados' => $totalAgendados,
                'total_pendientes' => $totalPendientes,
                'total_leidos' => $totalLeidos,
                'productos_busqueda' => implode(' | ', array_filter($textosBusqueda)),
                'productos' => $productos,
            ];
        }

        return $resultado;
    }

    /**
     * Empareja una fila de producto SAHI con su registro local en LIDiag sin reutilizar filas ya emparejadas.
     *
     * Flujo del proceso:
     * 1. Excluye registros locales ya consumidos por otro producto de la misma atención.
     * 2. Prioriza registros activos (no anulados) por coincidencia de código CUPS y luego por ID de producto.
     * 3. Si no hay activos, busca coincidencias anuladas para informar el estado histórico sin bloquear re-admisión.
     *
     * @param  object  $row  Fila de producto proveniente de SAHI.
     * @param  Collection<int, object>  $localRows  Colección de productos locales de la atención.
     * @param  array<int, bool>  $consumedLocalIds  Mapa de `ecografia_producto_id` ya asignados.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    private function resolverMatchLocalProducto(object $row, Collection $localRows, array &$consumedLocalIds): ?object
    {
        if ($localRows->isEmpty()) {
            return null;
        }

        $productoId = (int) ($row->IdProducto ?? 0);
        $codProducto = trim((string) ($row->CodProducto ?? $row->CodLegal ?? ''));

        $disponibles = $localRows->reject(
            fn ($item) => isset($consumedLocalIds[(int) $item->ecografia_producto_id])
        );

        $coincide = function ($item) use ($codProducto, $productoId): bool {
            $localCups = trim((string) ($item->cod_cups ?? ''));
            if ($codProducto !== '' && $localCups !== '' && $localCups === $codProducto) {
                return true;
            }

            return $productoId > 0 && (int) ($item->producto_id ?? 0) === $productoId;
        };

        $activos = $disponibles->filter(
            fn ($item) => ($item->estado_ecografia ?? '') !== 'ANULADO' && ($item->estado_producto ?? '') !== 'ANULADO'
        );

        $match = $activos->first($coincide) ?? $disponibles->first($coincide);

        if ($match) {
            $consumedLocalIds[(int) $match->ecografia_producto_id] = true;
        }

        return $match;
    }

    /**
     * Construye la estructura normalizada de un producto dentro de una atención agrupada.
     *
     * @param  object  $row  Fila cruda del producto en SAHI.
     * @param  object|null  $match  Registro local emparejado en LIDiag si existe.
     * @param  array<string, array{id:int,tiene_plantilla:bool}>  $configProductoPorCups  Mapa de configuración por CUPS.
     * @param  Collection<int, EcografiaConsentimiento>  $consentimientos  Consentimientos vigentes por `ecografia_producto_id`.
     * @param  Collection<int, WorklistOrden>|array  $ordenesWorklist  Órdenes Worklist activas por `ecografia_producto_id`.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    private function construirProductoAtencion(
        object $row,
        ?object $match,
        array $configProductoPorCups,
        Collection $consentimientos,
        Collection|array $ordenesWorklist
    ): array {
        $codProducto = trim((string) ($row->CodProducto ?? $row->CodLegal ?? ''));
        $cfg = $codProducto !== '' && isset($configProductoPorCups[$codProducto])
            ? $configProductoPorCups[$codProducto]
            : null;

        $epId = $match?->ecografia_producto_id ? (int) $match->ecografia_producto_id : null;
        $estadoEco = $match?->estado_ecografia ?? null;
        $estadoProd = $match?->estado_producto ?? null;
        $yaAgendado = (bool) ($epId && $estadoEco !== 'ANULADO' && $estadoProd !== 'ANULADO');
        $estadoEfectivo = ($estadoEco === 'EN PROCESO' && $estadoProd === 'LEIDO')
            ? 'LEIDO'
            : ($estadoProd && $estadoEco !== 'ANULADO' ? $estadoProd : $estadoEco);

        $valProduc = (float) ($row->ValProduc ?? 0);
        $cantidad = max(1.0, (float) ($row->Cantidad ?? 1));

        $tienePlantilla = (bool) ($cfg['tiene_plantilla'] ?? false);
        $consentimientoId = null;
        $consentimientoEstado = null;
        $consentimientoBloquea = false;

        if ($epId && isset($consentimientos[$epId])) {
            $c = $consentimientos[$epId];
            $consentimientoId = (int) $c->id;
            $consentimientoEstado = (string) $c->estado;
            $consentimientoBloquea = $tienePlantilla && $c->estado === 'PENDIENTE_PACIENTE';
        }

        return [
            'IdAtencion' => $row->IdAtencion,
            'IdProducto' => $row->IdProducto,
            'CodProducto' => $row->CodProducto,
            'CodLegal' => $row->CodLegal,
            'NomProducto' => $row->NomProducto,
            'ValProduc' => $valProduc,
            'Cantidad' => $cantidad,
            'val_total' => $valProduc * $cantidad,
            'config_producto_id' => $cfg['id'] ?? ($match?->producto_id ? (int) $match->producto_id : null),
            'tiene_plantilla_consentimiento' => $tienePlantilla,
            'id' => $match?->ecografia_id ? (int) $match->ecografia_id : null,
            'ecografia_id' => $match?->ecografia_id ? (int) $match->ecografia_id : null,
            'created_at' => $match?->eco_created_at ?? null,
            'medico_id' => $match?->prod_medico_id ?? $match?->medico_id ?? null,
            'estado_ecografia' => $estadoEfectivo,
            'estado_producto' => $estadoProd,
            'ya_agendado' => $yaAgendado,
            'lectura' => $match?->lectura ?? null,
            'opinion' => $match?->opinion ?? null,
            'fechor_lectura' => $match?->fechor_lectura ?? null,
            'ecografia_producto_id' => $epId,
            'estado_envio_sahi' => $match?->estado_envio_sahi ?? null,
            'fechor_envio_sahi' => $match?->fechor_envio_sahi ?? null,
            'error_envio_sahi' => $match?->error_envio_sahi ?? null,
            'sahi_esquema_149' => $match?->sahi_esquema_149 ?? null,
            'sahi_esquema_150' => $match?->sahi_esquema_150 ?? null,
            'orden_worklist' => ($epId && isset($ordenesWorklist[$epId])) ? $ordenesWorklist[$epId] : null,
            'consentimiento_id' => $consentimientoId,
            'consentimiento_estado' => $consentimientoEstado,
            'consentimiento_bloquea' => $consentimientoBloquea,
        ];
    }

    /**
     * Determina el estado resumen consolidado de una atención agrupada.
     *
     * @param  int  $totalAgendados  Cantidad de productos agendados activamente.
     * @param  int  $totalPendientes  Cantidad de productos aún pendientes de agendar.
     * @param  int  $totalLeidos  Cantidad de productos agendados en estado LEIDO.
     * @param  int  $totalAnulados  Cantidad de productos cuyo último registro fue ANULADO.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-07
     */
    private function resolverEstadoResumenAtencion(
        int $totalAgendados,
        int $totalPendientes,
        int $totalLeidos,
        int $totalAnulados
    ): string {
        if ($totalAgendados === 0) {
            return $totalAnulados > 0 ? 'ANULADO' : 'PENDIENTE';
        }

        if ($totalPendientes > 0) {
            return 'PARCIAL';
        }

        if ($totalLeidos === $totalAgendados) {
            return 'LEIDO';
        }

        return 'EN PROCESO';
    }
}
