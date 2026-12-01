<?php

namespace App\Http\Controllers\Ecografias;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecografias\EnviarPortalEcografiaRequest;
use App\Http\Requests\Ecografias\ListarEcografiasNotificarRequest;
use App\Http\Requests\Ecografias\NotificarEmailEcografiaRequest;
use App\Services\Ecografias\EcografiaNotificacionService;
use Illuminate\Http\JsonResponse;

class EcografiaNotificacionController extends Controller
{
    /**
     * Inyecta el servicio de notificación de ecografías y configura la autorización por permiso.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function __construct(
        private readonly EcografiaNotificacionService $ecografiaNotificacionService,
    ) {
        $this->middleware("auth");
        $this->middleware("permission:ecografias.notificar,web");
    }

    /**
     * Lista las ecografías leídas según los filtros suministrados para impresión, notificación o envío al portal.
     *
     * Flujo del proceso:
     * 1. Valida los filtros opcionales de sede, documento, nombre y fechas.
     * 2. Delega la consulta al servicio de notificación de ecografías.
     * 3. Retorna la respuesta JSON con el código HTTP correspondiente.
     *
     * @param  ListarEcografiasNotificarRequest  $request  Solicitud validada con filtros de búsqueda.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function listarEcografias(ListarEcografiasNotificarRequest $request): JsonResponse
    {
        $result = $this->ecografiaNotificacionService->listarEcografias($request->validated());

        return response()->json($result, $result["status"]);
    }

    /**
     * Genera el PDF de lectura de la ecografía y notifica al paciente por correo electrónico.
     *
     * Flujo del proceso:
     * 1. Valida los datos de la ecografía y el correo destinatario.
     * 2. Delega al servicio la generación del PDF, sincronización opcional al portal y envío del correo.
     * 3. Retorna el resultado en JSON con el código HTTP correspondiente.
     *
     * @param  NotificarEmailEcografiaRequest  $request  Solicitud validada con datos del reporte y destinatario.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function notificarEmail(NotificarEmailEcografiaRequest $request): JsonResponse
    {
        $result = $this->ecografiaNotificacionService->notificarEmail($request->validated());

        return response()->json($result, $result["status"]);
    }

    /**
     * Genera el PDF de lectura de la ecografía y lo envía directamente al portal de pacientes.
     *
     * Flujo del proceso:
     * 1. Valida los metadatos necesarios del informe y paciente.
     * 2. Delega al servicio la generación del PDF temporal y el envío firmado con HMAC al portal.
     * 3. Retorna la respuesta JSON con el código HTTP correspondiente.
     *
     * @param  EnviarPortalEcografiaRequest  $request  Solicitud validada con datos del informe ecográfico.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function enviarPortalPacientes(EnviarPortalEcografiaRequest $request): JsonResponse
    {
        $result = $this->ecografiaNotificacionService->enviarPortalPacientes($request->validated());

        return response()->json($result, $result["status"]);
    }
}
