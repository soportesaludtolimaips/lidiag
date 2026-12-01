<?php

namespace App\Http\Controllers\Ecografias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecografias\EcografiaAnularRequest;
use App\Http\Requests\Ecografias\EcografiaCambiarRecaudoRequest;
use App\Http\Requests\Ecografias\EcografiaFiltroRequest;
use App\Http\Requests\Ecografias\EcografiaGenerarReporteRequest;
use App\Http\Requests\Ecografias\EcografiaReasignarMedicoRequest;
use App\Http\Requests\Ecografias\EcografiaStoreRequest;
use App\Http\Requests\Ecografias\EcografiaUpdateRequest;
use App\Services\Ecografias\EcografiaService;
use App\Services\Ecografias\PlantillaEcografiaService;
use Illuminate\Http\JsonResponse;

class EcografiaController extends Controller
{
    /**
     * Inyecta los servicios de ecografías y plantillas, y configura los middlewares.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function __construct(
        private readonly EcografiaService $ecografiaService,
        private readonly PlantillaEcografiaService $plantillaEcografiaService,
    ) {
        $this->middleware('auth');
        $this->middleware('permission:ecografias.index,web')->only(['index', 'show', 'filtarEcografias']);
        $this->middleware('permission:ecografias.admision,web')->only(['store', 'update', 'destroy', 'cambiarTipoRecaudo']);
        $this->middleware('permission:ecografias.reasignar,web')->only(['reasignarMedico']);
        $this->middleware('permission:ecografias.anular,web')->only(['anularEcografia']);
        $this->middleware('permission:ecografias.reporte|ecografias.notificar,web')->only(['generarReporte']);
    }

    /**
     * Lista todas las ecografías aplicando los filtros de búsqueda recibidos.
     *
     * @param  EcografiaFiltroRequest  $request  Solicitud validada con los filtros de búsqueda.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function index(EcografiaFiltroRequest $request): JsonResponse
    {
        $result = $this->ecografiaService->all($request->validated());

        return response()->json($result, $result['status']);
    }

    /**
     * Filtra las ecografías según los criterios de búsqueda recibidos.
     *
     * @param  EcografiaFiltroRequest  $request  Solicitud validada con los filtros de búsqueda.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function filtarEcografias(EcografiaFiltroRequest $request): JsonResponse
    {
        $result = $this->ecografiaService->filtarEcografias($request->validated());

        return response()->json($result, $result['status']);
    }

    /**
     * Almacena una nueva ecografía validando los datos de entrada.
     *
     * @param  EcografiaStoreRequest  $request  Solicitud validada con los datos de la ecografía.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function store(EcografiaStoreRequest $request): JsonResponse
    {
        $result = $this->ecografiaService->create($request->validated());

        return response()->json($result, $result['status']);
    }

    /**
     * Muestra los detalles de una ecografía específica.
     *
     * @param  int  $id  Identificador de la ecografía.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function show(int $id): JsonResponse
    {
        $result = $this->ecografiaService->find($id);

        return response()->json($result, $result['status']);
    }

    /**
     * Actualiza los datos de una ecografía específica.
     *
     * @param  EcografiaUpdateRequest  $request  Solicitud validada con los datos a actualizar.
     * @param  int  $id  Identificador de la ecografía.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function update(EcografiaUpdateRequest $request, int $id): JsonResponse
    {
        $result = $this->ecografiaService->update($id, $request->validated());

        return response()->json($result, $result['status']);
    }

    /**
     * Elimina una ecografía específica.
     *
     * @param  int  $id  Identificador de la ecografía a eliminar.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function destroy(int $id): JsonResponse
    {
        $result = $this->ecografiaService->delete($id);

        return response()->json($result, $result['status']);
    }

    /**
     * Anula una ecografía registrando el motivo de anulación.
     *
     * @param  EcografiaAnularRequest  $request  Solicitud validada con el motivo de anulación.
     * @param  int  $id  Identificador de la ecografía a anular.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function anularEcografia(EcografiaAnularRequest $request, int $id): JsonResponse
    {
        $result = $this->ecografiaService->anular($id, $request->validated('motivo_anula'));

        return response()->json($result, $result['status']);
    }

    /**
     * Genera el reporte Word de una ecografía.
     *
     * @param  EcografiaGenerarReporteRequest  $request  Solicitud validada con los parámetros del reporte.
     * @param  int  $ecografia_id  Identificador de la ecografía.
     *
     * @returns {JsonResponse}
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2025-05-14
     */
    public function generarReporte(EcografiaGenerarReporteRequest $request, int $ecografia_id): JsonResponse
    {
        $data = $request->validated();
        $data['ecografia_id'] = $ecografia_id;

        $result = $this->plantillaEcografiaService->editWord($data);

        return response()->json($result, $result['status']);
    }

    /**
     * Actualiza la forma de recaudo de una ecografía.
     *
     * @param  EcografiaCambiarRecaudoRequest  $request  Solicitud validada con el nuevo tipo de recaudo.
     * @param  int  $id  Identificador de la ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function cambiarTipoRecaudo(EcografiaCambiarRecaudoRequest $request, int $id): JsonResponse
    {
        $result = $this->ecografiaService->cambiarTipoRecaudo($id, (int) $request->validated('tipo_recaudo_id'));

        return response()->json($result, $result['status']);
    }

    /**
     * Reasigna una ecografía pendiente de lectura a otro médico activo.
     *
     * @param  EcografiaReasignarMedicoRequest  $request  Solicitud validada con el nuevo médico y motivo opcional.
     * @param  int  $id  Identificador de la ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function reasignarMedico(EcografiaReasignarMedicoRequest $request, int $id): JsonResponse
    {
        $result = $this->ecografiaService->reasignarMedico(
            $id,
            (int) $request->validated('medico_id'),
            $request->validated('motivo')
        );

        return response()->json($result, $result['status']);
    }
}
