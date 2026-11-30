<?php

namespace App\Http\Controllers\Interface;

use App\Http\Controllers\Controller;
use App\Services\Interfaces\SAHIRxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Controlador para la consulta de atenciones y productos de Rayos X (RX) desde SAHI.
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-11-30
 */
class SAHIRxController extends Controller
{
    /**
     * Inyecta el servicio de Rayos X para integración con SAHI.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function __construct(
        private readonly SAHIRxService $sahiRxService,
    ) {}

    /**
     * Lista los productos de las últimas 20 atenciones de Rayos X en SAHI por número de atención,
     * documento de paciente, nombres o rango de fechas.
     *
     * Flujo del proceso:
     * 1. Extrae los parámetros de búsqueda de la solicitud (atencion_id, bus_nom_num_docu, bus_fech_ini, bus_fecha_fin, sede_id).
     * 2. Delega al servicio SAHIRxService la resolución de las últimas 20 atenciones y productos.
     * 3. Retorna la respuesta en formato JSON estructurado con el código de estado HTTP correspondiente.
     *
     * @param  Request  $request  Solicitud HTTP con los filtros de búsqueda.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function listarProductosAtencion(Request $request): JsonResponse
    {
        $criterio = $request->input("atencion_id")
            ?? $request->input("bus_nom_num_docu")
            ?? $request->input("idAtencion");

        $sedeId = $request->input("sede_id") ? (int) $request->input("sede_id") : null;

        $result = $this->sahiRxService->listarProductosAtencion(
            $criterio,
            $request->input("bus_fech_ini"),
            $request->input("bus_fecha_fin"),
            $sedeId
        );

        return response()->json($result, $result["status"]);
    }
}
