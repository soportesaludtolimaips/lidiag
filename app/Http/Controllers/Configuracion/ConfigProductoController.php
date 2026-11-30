<?php

namespace App\Http\Controllers\Configuracion;

use App\Http\Controllers\Controller;
use App\Http\Requests\Configuracion\ConfigProductoRequest;
use App\Services\Configuracion\ConfigProductoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConfigProductoController extends Controller
{
    /**
     * Inyecta el servicio de productos y configura los middlewares de permisos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function __construct(
        private readonly ConfigProductoService $configProductoService,
    ) {
        $this->middleware('auth:sanctum')->except(['index', 'show', 'todos']);
        // Catálogo público/lectura: index/show/todos quedan abiertos a usuarios autenticados para asignación de estudios
        // $this->middleware('permission:config.productos.index')->only(['index']);
        $this->middleware('permission:config.productos.create')->only(['store']);
        $this->middleware('permission:config.productos.edit')->only(['update']);
        $this->middleware('permission:config.productos.destroy')->only(['destroy']);
    }

    /**
     * Lista todos los productos de configuración ordenados por nombre, opcionalmente filtrados por módulo.
     *
     * @param  Request  $request  Petición HTTP con posibles filtros (modulo_id).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function index(Request $request): JsonResponse
    {
        $moduloId = $request->query('modulo_id') ? (int) $request->query('modulo_id') : null;
        $result = $this->configProductoService->all($moduloId);

        return response()->json($result, (int) $result["status"]);
    }

    /**
     * Alias para listar todos los productos (compatibilidad con endpoints del frontend).
     *
     * @param  Request  $request  Petición HTTP con posibles filtros (modulo_id).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function todos(Request $request): JsonResponse
    {
        return $this->index($request);
    }

    /**
     * Muestra los detalles de un producto de configuración.
     *
     * @param  mixed  $id  Identificador del producto.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function show(mixed $id): JsonResponse
    {
        if (! is_numeric($id)) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Identificador de producto inválido.',
                'status' => 404,
            ], 404);
        }

        $result = $this->configProductoService->find((int) $id);

        return response()->json($result, (int) $result["status"]);
    }

    /**
     * Crea un nuevo producto de configuración.
     *
     * @param  ConfigProductoRequest  $request  Solicitud validada con los datos.
     *
     * @returns JsonResponse
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2024-04-04
     */
    public function store(ConfigProductoRequest $request): JsonResponse
    {
        $result = $this->configProductoService->create($request->validated());

        return response()->json($result, (int) $result["status"]);
    }

    /**
     * Actualiza un producto de configuración existente.
     *
     * @param  ConfigProductoRequest  $request  Solicitud validada con los datos.
     * @param  int  $id  Identificador del producto.
     *
     * @returns JsonResponse
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2024-04-04
     */
    public function update(ConfigProductoRequest $request, int $id): JsonResponse
    {
        $result = $this->configProductoService->update($id, $request->validated());

        return response()->json($result, (int) $result["status"]);
    }

    /**
     * Elimina un producto de configuración existente.
     *
     * @param  int  $id  Identificador del producto.
     *
     * @returns JsonResponse
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2024-04-04
     */
    public function destroy(int $id): JsonResponse
    {
        $result = $this->configProductoService->delete($id);

        return response()->json($result, (int) $result["status"]);
    }
}
