<?php

namespace App\Http\Controllers\Interface;

use App\Http\Controllers\Controller;
use App\Http\Requests\Interfaces\EliminarEcografiaRequest;
use App\Http\Requests\Interfaces\EnviarEcografiaRequest;
use App\Services\Interfaces\SAHIEcografiasEnviarService;
use Illuminate\Http\JsonResponse;

class SAHIEcografiasEnviarController extends Controller
{
    /**
     * Inyecta el servicio de envío de ecografías a SAHI.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function __construct(
        private readonly SAHIEcografiasEnviarService $sahiEcografiasEnviarService,
    ) {}

    /**
     * Consulta el estado de envío a SAHI de un producto de ecografía.
     *
     * @param  int  $ecografia_producto_id  Identificador del producto de ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function estadoPorEcografiaProducto(int $ecografia_producto_id): JsonResponse
    {
        $result = $this->sahiEcografiasEnviarService->estadoPorEcografiaProducto($ecografia_producto_id);

        return response()->json($result, $result['status']);
    }

    /**
     * Envía a SAHI el estudio de un producto de ecografía indicado.
     *
     * @param  EnviarEcografiaRequest  $request  Solicitud validada con el ID del producto de ecografía.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function enviarPorEcografiaProducto(EnviarEcografiaRequest $request): JsonResponse
    {
        $force = (bool) $request->input('force', false);
        $result = $this->sahiEcografiasEnviarService->enviarPorEcografiaProducto(
            (int) $request->validated('ecografia_producto_id'),
            $force
        );

        return response()->json($result, $result['status']);
    }

    /**
     * Elimina de SAHI el registro de un producto de ecografía previamente enviado.
     *
     * @param  EliminarEcografiaRequest  $request  Solicitud validada.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-30
     */
    public function eliminarDeSahi(EliminarEcografiaRequest $request): JsonResponse
    {
        $result = $this->sahiEcografiasEnviarService->eliminarDeSahiPorEcografiaProducto(
            (int) $request->validated('ecografia_producto_id'),
            $request->validated('motivo')
        );

        return response()->json($result, $result['status']);
    }
}
