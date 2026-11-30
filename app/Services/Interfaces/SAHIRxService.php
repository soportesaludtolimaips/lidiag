<?php

namespace App\Services\Interfaces;

use App\Helpers\SahiConnectionHelper;
use App\Models\Admisiones\AdminAdmision;
use App\Models\Configuracion\ConfigProducto;
use App\Models\Configuracion\ConfigSede;
use App\Models\Interface\Sahi\facFacturaDet;
use App\Models\Interface\Sahi\FacMovimientoDet;
use App\Models\Worklist\WorklistOrden;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Servicio para consulta de atenciones y productos en SAHI adaptado al módulo de Rayos X (RX).
 *
 * Flujo del proceso:
 * 1. Conecta en modo SELECT-only a SQL Server de la sede seleccionada.
 * 2. Resuelve las últimas 20 atenciones cronológicas del paciente o rango de búsqueda.
 * 3. Consulta facturas y movimientos de procedimientos radiológicos en SAHI.
 * 4. Enriquece los resultados con el estado de admisiones y Worklist en LIDiag.
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-11-30
 */
class SAHIRxService extends BaseService
{
    /**
     * Lista y enriquece los productos de las últimas 20 atenciones de SAHI para admisión de Rayos X.
     * Soporta búsqueda por número de atención, número de documento, nombres de paciente
     * o rango de fechas (FecIngreso).
     *
     * @param  int|string|null  $criterio  ID de atención, número de documento o nombre del paciente.
     * @param  string|null  $fechaIni  Fecha de inicio en formato YYYY-MM-DD.
     * @param  string|null  $fechaFin  Fecha de fin en formato YYYY-MM-DD.
     * @param  int|null  $sedeId  Identificador opcional de la sede activa.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function listarProductosAtencion(int|string|null $criterio = null, ?string $fechaIni = null, ?string $fechaFin = null, ?int $sedeId = null): array
    {
        try {
            if ($sedeId && $sedeId > 0) {
                $sede = ConfigSede::find($sedeId);
                if (! $sede || strtoupper(trim((string) $sede->interface_software)) !== "SAHI") {
                    return $this->success([], "La sede seleccionada no tiene configurada interfaz con SAHI. Modo autónomo local activado.");
                }
                SahiConnectionHelper::configureForSede($sede);
            } else {
                return $this->success([], "No se ha seleccionado una sede válida.");
            }

            $atencionIds = $this->resolverAtencionesIds($criterio, $fechaIni, $fechaFin);

            if (empty($atencionIds)) {
                return $this->success([], "No se encontraron atenciones en SAHI para el criterio ingresado.");
            }

            // Grupos asistenciales en SAHI correspondientes a imagenología / radiología
            $gruposPermitidos = [44, 156, 190, 191, 195, 204, 225, 243];

            $quienOrdenoMap = DB::connection("sqlsrv")
                ->table("hceProceOrden")
                ->whereIn("IdAtencion", $atencionIds)
                ->orderByDesc("IdOrdenPro")
                ->get(["IdAtencion", "NomResponsable"])
                ->groupBy("IdAtencion")
                ->map(fn ($group) => $group->first()->NomResponsable)
                ->all();

            $consulta1 = facFacturaDet::select([
                "admAtencion.IdAtencion",
                DB::raw("CONVERT(char(10), admAtencion.FecIngreso, 120) AS FecIngreso"),
                "genTipoDoc.IdTipoDoc",
                "genTipoDoc.CodTipoDoc",
                "genTipoDoc.NomTipoDoc",
                "admCliente.NumDocumento",
                "admCliente.PrimerNombre",
                "admCliente.SegundoNombre",
                "admCliente.PrimerApellido",
                "admCliente.SegundoApellido",
                DB::raw("CONVERT(char(10), admCliente.FecNacimiento, 120) AS FecNacimiento"),
                "admCliente.IdSexo",
                "admCliente.DirCasa",
                "admCliente.TelCasa",
                "proProducto.NomProducto",
                "proProducto.IdProducto",
                "proProducto.CodProducto",
                "proProducto.CodLegal",
                DB::raw("facFacturaDet.ValTotal AS 'ValProduc'"),
                "facFacturaDet.Cantidad",
                "conContrato.CodCon",
                "conContrato.DesContrato",
                "conPlan.DesPlan",
                "genTercero.NomTercero",
                DB::raw("COALESCE(genUbiAct.NomUbicacion, genUbiIng.NomUbicacion, '') AS NomUbicacion"),
                DB::raw("COALESCE(admCama.CodCama, '') AS Cama"),
            ])
                ->join("facFactura", "facFacturaDet.IdFactura", "=", "facFactura.IdFactura")
                ->join("proProducto", "facFacturaDet.IdProducto", "=", "proProducto.IdProducto")
                ->join("admAtencion", "facFactura.IdDestino", "=", "admAtencion.IdAtencion")
                ->leftJoin("admCama", "admAtencion.IdCamaActual", "=", "admCama.IdCama")
                ->leftJoin("genUbicacion as genUbiAct", "admAtencion.IdUbicacionActual", "=", "genUbiAct.IdUbicacion")
                ->leftJoin("genUbicacion as genUbiIng", "admAtencion.IdUbicacionIng", "=", "genUbiIng.IdUbicacion")
                ->join("admCliente", "admAtencion.IdCliente", "=", "admCliente.IdCliente")
                ->join("AdmAtencionContrato", "admAtencion.IdAtencion", "=", "AdmAtencionContrato.IdAtencion")
                ->join("conContrato", "AdmAtencionContrato.IdContrato", "=", "conContrato.IdContrato")
                ->join("conPlan", "AdmAtencionContrato.IdPlan", "=", "conPlan.IdPlan")
                ->join("genTercero", "conContrato.IdTercero", "=", "genTercero.IdTercero")
                ->join("genTipoDoc", "admCliente.IdTipoDoc", "=", "genTipoDoc.IdTipoDoc")
                ->whereIn("admAtencion.IdAtencion", $atencionIds)
                ->where("facFacturaDet.Cantidad", ">", 0)
                ->whereIn("proProducto.IdGrupo", $gruposPermitidos);

            $consulta2 = FacMovimientoDet::select([
                "admAtencion.IdAtencion",
                DB::raw("CONVERT(char(10), admAtencion.FecIngreso, 120) AS FecIngreso"),
                "genTipoDoc.IdTipoDoc",
                "genTipoDoc.CodTipoDoc",
                "genTipoDoc.NomTipoDoc",
                "admCliente.NumDocumento",
                "admCliente.PrimerNombre",
                "admCliente.SegundoNombre",
                "admCliente.PrimerApellido",
                "admCliente.SegundoApellido",
                DB::raw("CONVERT(char(10), admCliente.FecNacimiento, 120) AS FecNacimiento"),
                "admCliente.IdSexo",
                "admCliente.DirCasa",
                "admCliente.TelCasa",
                "proProducto.NomProducto",
                "proProducto.IdProducto",
                "proProducto.CodProducto",
                "proProducto.CodLegal",
                DB::raw("facMovimientoDet.ValVenta AS 'ValProduc'"),
                "facMovimientoDet.Cantidad",
                "conContrato.CodCon",
                "conContrato.DesContrato",
                "conPlan.DesPlan",
                "genTercero.NomTercero",
                DB::raw("COALESCE(genUbiAct.NomUbicacion, genUbiIng.NomUbicacion, '') AS NomUbicacion"),
                DB::raw("COALESCE(admCama.CodCama, '') AS Cama"),
            ])
                ->join("facMovimiento", "facMovimientoDet.IdMovimiento", "=", "facMovimiento.IdMovimiento")
                ->join("proProducto", "facMovimientoDet.IdProducto", "=", "proProducto.IdProducto")
                ->join("admAtencion", "facMovimiento.IdDestino", "=", "admAtencion.IdAtencion")
                ->leftJoin("admCama", "admAtencion.IdCamaActual", "=", "admCama.IdCama")
                ->leftJoin("genUbicacion as genUbiAct", "admAtencion.IdUbicacionActual", "=", "genUbiAct.IdUbicacion")
                ->leftJoin("genUbicacion as genUbiIng", "admAtencion.IdUbicacionIng", "=", "genUbiIng.IdUbicacion")
                ->join("admCliente", "admAtencion.IdCliente", "=", "admCliente.IdCliente")
                ->join("AdmAtencionContrato", "admAtencion.IdAtencion", "=", "AdmAtencionContrato.IdAtencion")
                ->join("conContrato", "AdmAtencionContrato.IdContrato", "=", "conContrato.IdContrato")
                ->join("conPlan", "AdmAtencionContrato.IdPlan", "=", "conPlan.IdPlan")
                ->join("genTercero", "conContrato.IdTercero", "=", "genTercero.IdTercero")
                ->join("genTipoDoc", "admCliente.IdTipoDoc", "=", "genTipoDoc.IdTipoDoc")
                ->whereIn("admAtencion.IdAtencion", $atencionIds)
                ->where("facMovimientoDet.Cantidad", ">", 0)
                ->whereIn("proProducto.IdGrupo", $gruposPermitidos);

            $atencionesSahi = $consulta1->union($consulta2)->get();

            $atencionesSahi->transform(function ($row) use ($quienOrdenoMap) {
                $row->quien_ordeno = $quienOrdenoMap[$row->IdAtencion] ?? null;

                return $row;
            });

            // Catálogo local de productos en LIDIAG
            $cods = $atencionesSahi
                ->map(fn ($r) => trim((string) ($r->CodProducto ?? "")))
                ->filter()
                ->unique()
                ->values();

            $configProductos = ConfigProducto::query()
                ->select(["id", "cod_cups", "nom_produc", "modulo_id"])
                ->whereIn("cod_cups", $cods->all())
                ->get()
                ->keyBy("cod_cups");

            // Trazabilidad local en admin_admisiones
            $admisionesLocales = collect();
            if (Schema::hasTable("admin_admisiones")) {
                $strAtenciones = array_map("strval", $atencionIds);
                $queryAdm = AdminAdmision::query()
                    ->whereIn("atencion", $strAtenciones);

                if ($sedeId && $sedeId > 0) {
                    $queryAdm->where("sede_id", $sedeId);
                }

                $admisionesLocales = $queryAdm->get()->keyBy(fn ($a) => (string) $a->atencion);
            }

            // Órdenes activas en Worklist de la sede
            $docNums = $atencionesSahi->pluck("NumDocumento")->filter()->unique()->values()->all();
            $ordenesWorklist = collect();
            if (! empty($docNums)) {
                $ordenesWorklist = WorklistOrden::query()
                    ->where("sede_id", $sedeId)
                    ->whereIn("estado", ["PENDIENTE", "ADQUIRIDO", "COMPLETADO"])
                    ->whereHas("paciente", function ($q) use ($docNums) {
                        $q->whereIn("num_docu", $docNums);
                    })
                    ->orderByDesc("id")
                    ->get()
                    ->groupBy(fn ($o) => (string) $o->paciente?->num_docu);
            }

            $resultado = $atencionesSahi->map(function ($row) use ($configProductos, $admisionesLocales, $ordenesWorklist) {
                $cod = trim((string) ($row->CodProducto ?? ""));
                $cfg = $cod && isset($configProductos[$cod]) ? $configProductos[$cod] : null;

                $row->config_producto_id = $cfg?->id ? (int) $cfg->id : null;
                $row->es_modulo_rx = $cfg ? ((int) $cfg->modulo_id === 1) : false;

                // Cruce con admin_admisiones
                $strAtencion = (string) $row->IdAtencion;
                $admision = $admisionesLocales->get($strAtencion);
                $row->admision_id = $admision?->id;
                $row->estado_admision = $admision?->estado;
                $row->accession_no = $admision?->accession_no;
                $row->study_iuid = $admision?->study_iuid;

                // Cruce con orden activa en worklist
                $doc = (string) $row->NumDocumento;
                $ordenesPaciente = $ordenesWorklist->get($doc);
                $ordenMatch = $ordenesPaciente?->first(function ($o) use ($row) {
                    return (int) $o->producto_id === (int) $row->config_producto_id
                        || (string) $o->accession_no === (string) $row->accession_no;
                }) ?? $ordenesPaciente?->first();

                $row->orden_worklist = $ordenMatch ? [
                    "id" => $ordenMatch->id,
                    "accession_no" => $ordenMatch->accession_no,
                    "station_aet" => $ordenMatch->station_aet,
                    "modality" => $ordenMatch->modality,
                    "estado" => $ordenMatch->estado,
                ] : null;

                return $row;
            });

            return $this->success($resultado);
        } catch (\Throwable $e) {
            Log::error("Error consultando atenciones de Rayos X en SAHI: ".$e->getMessage(), [
                "criterio" => $criterio,
                "fechaIni" => $fechaIni,
                "fechaFin" => $fechaFin,
                "sedeId" => $sedeId,
                "trace" => $e->getTraceAsString(),
            ]);

            $mensajeUsuario = "No fue posible conectar con el servidor SAHI (SQL Server)";
            if (str_contains($e->getMessage(), "Login failed") || str_contains($e->getMessage(), "Access denied")) {
                $mensajeUsuario .= ": Error de autenticación en la base de datos de SAHI.";
            } elseif (str_contains($e->getMessage(), "Connection refused") || str_contains($e->getMessage(), "timed out") || str_contains($e->getMessage(), "08001")) {
                $mensajeUsuario .= ": El servidor no responde o no es accesible en la red.";
            } else {
                $mensajeUsuario .= ": ".$e->getMessage();
            }

            return $this->error($mensajeUsuario, 503);
        }
    }

    /**
     * Resuelve una lista de hasta 20 IDs de atención en SAHI según criterios de búsqueda.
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
                $directo = DB::connection("sqlsrv")
                    ->table("admAtencion")
                    ->where("IdAtencion", (int) $criterio)
                    ->value("IdAtencion");

                if ($directo) {
                    $atencionIds[] = (int) $directo;
                }

                $queryDoc = DB::connection("sqlsrv")
                    ->table("admAtencion")
                    ->join("admCliente", "admCliente.IdCliente", "=", "admAtencion.IdCliente")
                    ->where("admCliente.NumDocumento", $criterio);

                if ($fechaIni) {
                    $queryDoc->whereRaw("admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)", ["{$fechaIni} 00:00:00"]);
                }
                if ($fechaFin) {
                    $queryDoc->whereRaw("admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)", ["{$fechaFin} 23:59:59"]);
                }

                $porDoc = $queryDoc->orderByDesc("admAtencion.IdAtencion")
                    ->limit(20)
                    ->pluck("admAtencion.IdAtencion")
                    ->all();

                $atencionIds = array_values(array_unique(array_merge($atencionIds, $porDoc)));
            } else {
                $tokens = array_filter(explode(" ", $criterio));
                $queryNombre = DB::connection("sqlsrv")
                    ->table("admAtencion")
                    ->join("admCliente", "admCliente.IdCliente", "=", "admAtencion.IdCliente")
                    ->select("admAtencion.IdAtencion");

                foreach ($tokens as $token) {
                    $queryNombre->where(function ($sub) use ($token) {
                        $sub->where("admCliente.PrimerNombre", "LIKE", "%{$token}%")
                            ->orWhere("admCliente.SegundoNombre", "LIKE", "%{$token}%")
                            ->orWhere("admCliente.PrimerApellido", "LIKE", "%{$token}%")
                            ->orWhere("admCliente.SegundoApellido", "LIKE", "%{$token}%");
                    });
                }

                if ($fechaIni) {
                    $queryNombre->whereRaw("admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)", ["{$fechaIni} 00:00:00"]);
                }
                if ($fechaFin) {
                    $queryNombre->whereRaw("admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)", ["{$fechaFin} 23:59:59"]);
                }

                $atencionIds = $queryNombre->orderByDesc("admAtencion.IdAtencion")
                    ->limit(20)
                    ->pluck("admAtencion.IdAtencion")
                    ->all();
            }
        } else {
            // Búsqueda por rango de fechas acotada a procedimientos de imagenología
            $gruposPermitidos = [44, 156, 190, 191, 195, 204, 225, 243];

            $queryMov = DB::connection("sqlsrv")
                ->table("facMovimientoDet")
                ->join("facMovimiento", "facMovimientoDet.IdMovimiento", "=", "facMovimiento.IdMovimiento")
                ->join("proProducto", "facMovimientoDet.IdProducto", "=", "proProducto.IdProducto")
                ->join("admAtencion", "facMovimiento.IdDestino", "=", "admAtencion.IdAtencion")
                ->whereIn("proProducto.IdGrupo", $gruposPermitidos)
                ->where("facMovimientoDet.Cantidad", ">", 0);

            $queryFac = DB::connection("sqlsrv")
                ->table("facFacturaDet")
                ->join("facFactura", "facFacturaDet.IdFactura", "=", "facFactura.IdFactura")
                ->join("proProducto", "facFacturaDet.IdProducto", "=", "proProducto.IdProducto")
                ->join("admAtencion", "facFactura.IdDestino", "=", "admAtencion.IdAtencion")
                ->whereIn("proProducto.IdGrupo", $gruposPermitidos)
                ->where("facFacturaDet.Cantidad", ">", 0);

            if ($fechaIni) {
                $queryMov->whereRaw("admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)", ["{$fechaIni} 00:00:00"]);
                $queryFac->whereRaw("admAtencion.FecIngreso >= CONVERT(datetime, ?, 120)", ["{$fechaIni} 00:00:00"]);
            }
            if ($fechaFin) {
                $queryMov->whereRaw("admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)", ["{$fechaFin} 23:59:59"]);
                $queryFac->whereRaw("admAtencion.FecIngreso <= CONVERT(datetime, ?, 120)", ["{$fechaFin} 23:59:59"]);
            }

            $idsMov = $queryMov->orderByDesc("admAtencion.IdAtencion")->limit(20)->pluck("admAtencion.IdAtencion")->all();
            $idsFac = $queryFac->orderByDesc("admAtencion.IdAtencion")->limit(20)->pluck("admAtencion.IdAtencion")->all();

            $atencionIds = array_slice(array_values(array_unique(array_merge($idsMov, $idsFac))), 0, 20);
        }

        return $atencionIds;
    }
}
