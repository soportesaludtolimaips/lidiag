<?php

namespace App\Http\Controllers\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Configuracion\ConfigEspecialidadRequest;
use App\Services\Configuracion\ConfigEspecialidadService;
use Illuminate\Http\JsonResponse;

class ConfigEspecialidadController extends Controller
{
    /**
     * Inyecta el servicio de especialidades y configura los middlewares de permisos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function __construct(
        private readonly ConfigEspecialidadService $configEspecialidadService,
    ) {
        $this->middleware('auth:sanctum')->except(['index', 'activas']);
        $this->middleware('permission:config.especialidades.index')->only(['index']);
        $this->middleware('permission:config.especialidades.create')->only(['store']);
        $this->middleware('permission:config.especialidades.edit')->only(['update']);
        $this->middleware('permission:config.especialidades.destroy')->only(['destroy']);
    }

    /**
     * Lista todas las especialidades registradas.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function index(): JsonResponse
    {
        $result = $this->configEspecialidadService->all();

        return response()->json($result, (int) $result['status']);
    }

    /**
     * Lista únicamente las especialidades activas (para selectores de usuarios).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function activas(): JsonResponse
    {
        $result = $this->configEspecialidadService->activas();

        return response()->json($result, (int) $result['status']);
    }

    /**
     * Crea una nueva especialidad.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function store(ConfigEspecialidadRequest $request): JsonResponse
    {
        $result = $this->configEspecialidadService->create($request->validated());

        return response()->json($result, (int) $result['status']);
    }

    /**
     * Actualiza una especialidad existente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function update(ConfigEspecialidadRequest $request, int $id): JsonResponse
    {
        $result = $this->configEspecialidadService->update($id, $request->validated());

        return response()->json($result, (int) $result['status']);
    }

    /**
     * Elimina una especialidad existente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-29
     */
    public function destroy(int $id): JsonResponse
    {
        $result = $this->configEspecialidadService->delete($id);

        return response()->json($result, (int) $result['status']);
    }
}
