<?php

namespace App\Services;

use App\Helpers\AuditLogger;
use App\Models\Agenda\AgendaCita;
use App\Models\Citas\WhatsAppConversation;
use App\Models\Citas\WhatsAppMensaje;
use App\Models\Configuracion\ConfigSede;
use App\Models\Configuracion\ConfigSedeWhatsappNumber;
use App\Models\Configuracion\ConfigServicio;
use App\Models\Configuracion\ConfigWhatsapp;
use App\Models\General\Paciente;
use App\Models\Interface\Sahi\Paciente as SahiPaciente;
use App\Models\User;
use App\Notifications\Citas\CitaSolicitadaNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class WhatsAppFlowService
{
    protected $whatsAppService;

    protected const SEPARADOR = "\n━━━━━━━━━━━━━━━━━━\n";

    protected const EXTENSIONES_PERMITIDAS = ['jpg', 'jpeg', 'png', 'pdf'];

    /**
     * Inicializa el flujo inyectando el servicio de WhatsApp encargado del envío de mensajes.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function __construct(WhatsAppService $whatsAppService)
    {
        $this->whatsAppService = $whatsAppService;
    }

    /**
     * Procesa un mensaje entrante de WhatsApp y dirige la conversación según el paso actual.
     *
     * @param  string  $telefono  Número de teléfono del remitente
     * @param  string  $mensaje  Contenido del mensaje de texto recibido
     * @param  string  $tipoMensaje  Tipo de mensaje recibido (text, image, document, etc.)
     * @param  string|null  $mediaPath  Ruta local del archivo multimedia adjunto
     * @param  array|null  $mediaInfo  Información adicional del medio adjunto
     * @param  string|null  $phoneNumberId  Identificador del número de WhatsApp que recibió el mensaje
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    public function procesarMensaje(
        string $telefono,
        string $mensaje = '',
        string $tipoMensaje = 'text',
        ?string $mediaPath = null,
        ?array $mediaInfo = null,
        ?string $phoneNumberId = null
    ): ?array {
        try {
            Log::info('WhatsApp mensaje recibido', [
                'telefono' => $telefono,
                'tipo' => $tipoMensaje,
                'media_path' => $mediaPath,
            ]);

            $telefono = $this->formatearTelefono($telefono);
            $mensaje = trim($mensaje);
            $mensajeLower = mb_strtolower($mensaje);

            $conv = $this->obtenerOCrearConversacion($telefono, $phoneNumberId);
            $conv->update(['ultimo_mensaje' => now()]);
            $paso = $conv->paso;

            $rateKey = "whatsapp_rate_{$telefono}";
            $rateCount = (int) Cache::get($rateKey, 0);
            if ($rateCount > 20) {
                Log::warning('WhatsApp rate limit excedido', ['telefono' => $telefono, 'count' => $rateCount]);

                return $this->text("⏳ Está enviando mensajes muy rápido. Espere un momento y vuelva a intentar.");
            }
            Cache::put($rateKey, $rateCount + 1, now()->addMinute());

            $this->logMensaje($conv, 'paciente', $tipoMensaje, $mensaje !== '' ? $mensaje : null, $mediaPath);

            // Interceptación de botones interactivos de recordatorio de citas
            if (str_starts_with($mensajeLower, 'cita_confirmar_')) {
                $citaId = (int) str_replace('cita_confirmar_', '', $mensajeLower);
                $cita = AgendaCita::with(['paciente', 'sede'])->find($citaId);
                if ($cita) {
                    $cita->update([
                        'estado' => 'confirmada',
                        'recordatorio_24h_enviado' => true,
                    ]);
                    $fecha = $cita->fecha_hora_inicio ? $cita->fecha_hora_inicio->format('d/m/Y') : '';
                    $hora = $cita->fecha_hora_inicio ? $cita->fecha_hora_inicio->format('H:i') : '';
                    $sede = $cita->sede?->nom_sede ?? 'Sede principal';

                    $resp = $this->text("✅ ¡Excelente! Su cita para el *{$fecha}* a las *{$hora}* en *{$sede}* ha sido *CONFIRMADA* exitosamente.\n\nLe recordamos presentarse con 15 minutos de anticipación y su documento de identidad original.");
                    $this->logMensaje($conv, 'bot', 'text', $resp['text']);

                    return $resp;
                }
            }

            if (str_starts_with($mensajeLower, 'cita_cancelar_')) {
                $citaId = (int) str_replace('cita_cancelar_', '', $mensajeLower);
                $cita = AgendaCita::find($citaId);
                if ($cita) {
                    $cita->update([
                        'estado' => 'cancelada',
                        'motivo_rechazo' => 'Cancelada por el paciente vía botón interactivo WhatsApp',
                    ]);
                    $resp = $this->text("❌ Su cita ha sido *CANCELADA* según su solicitud.\n\nSi desea agendar una nueva cita en el futuro, escriba *hola* en este chat para iniciar el asistente.");
                    $this->logMensaje($conv, 'bot', 'text', $resp['text']);

                    return $resp;
                }
            }

            $navCommands = ['0', 'menu', 'menú', 'atras', 'volver', 'atrás', 'hola', 'hi', 'inicio'];

            if (in_array($mensajeLower, $navCommands, true)) {
                $resultado = $this->manejarNavegacion($conv, $mensajeLower, $paso);
                if ($resultado) {
                    $this->logMensaje($conv, 'bot', $resultado['type'] ?? 'text', $resultado['text'] ?? null);

                    return $resultado;
                }
            }

            $respuesta = match ($paso) {
                'inicio' => $this->iniciarConversacion($conv),
                'seleccionar_sede' => $this->procesarSeleccionSede($conv, $mensaje),
                'seleccionar_servicio' => $this->procesarSeleccionServicio($conv, $mensaje),
                'confirmar_resumen' => $this->procesarConfirmarResumen($conv, $mensaje),
                'pedir_documento' => $this->procesarDocumento($conv, $mensaje),
                'corregir_telefono' => $this->procesarCorregirTelefono($conv, $mensaje),
                'confirmar_datos_completos' => $this->procesarConfirmarDatosCompletos($conv, $mensaje),
                'pedir_nombres' => $this->procesarNombres($conv, $mensaje),
                'pedir_primer_apellido' => $this->procesarPrimerApellido($conv, $mensaje),
                'pedir_segundo_apellido' => $this->procesarSegundoApellido($conv, $mensaje),
                'confirmar_datos_paciente' => $this->procesarConfirmarDatos($conv, $mensaje),
                'confirmar_direccion' => $this->procesarConfirmarDireccion($conv, $mensaje),
                'editar_direccion' => $this->procesarEditarDireccion($conv, $mensaje),
                'confirmar_telefono1' => $this->procesarConfirmarTelefono1($conv, $mensaje),
                'editar_telefono1' => $this->procesarEditarTelefono1($conv, $mensaje),
                'confirmar_telefono2' => $this->procesarConfirmarTelefono2($conv, $mensaje),
                'editar_telefono2' => $this->procesarEditarTelefono2($conv, $mensaje),
                'pedir_direccion' => $this->procesarDireccion($conv, $mensaje),
                'pedir_telefono1' => $this->procesarTelefono1($conv, $mensaje),
                'pedir_telefono2' => $this->procesarTelefono2($conv, $mensaje),
                'pedir_foto_cedula_frente' => $this->procesarFotoCedulaFrente($conv, $mensaje, $tipoMensaje, $mediaPath),
                'pedir_foto_cedula_dorso' => $this->procesarFotoCedulaDorso($conv, $mensaje, $tipoMensaje, $mediaPath),
                'pedir_orden' => $this->procesarOrden($conv, $mensaje, $tipoMensaje, $mediaPath),
                'pedir_autorizacion' => $this->procesarAutorizacion($conv, $mensaje, $tipoMensaje, $mediaPath),
                'confirmar_solicitud' => $this->procesarConfirmarSolicitud($conv, $mensaje),
                'cita_creada' => $this->text("✅ Su cita ya fue creada. En 24 horas recibirá notificación."),
                default => $this->iniciarConversacion($conv),
            };

            $this->logMensaje($conv, 'bot', $respuesta['type'] ?? 'text', $respuesta['text'] ?? null);

            return $respuesta;
        } catch (\Throwable $e) {
            Log::error('WhatsAppFlow error: '.$e->getMessage(), [
                'telefono' => $telefono,
                'paso' => $paso ?? 'unknown',
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->text("❌ Ocurrió un error inesperado. Por favor intente de nuevo más tarde.");
        }
    }

    /**
     * Registra en la base de datos un mensaje intercambiado en la conversación de WhatsApp.
     *
     * @param  WhatsAppConversation  $conv  Conversación a la que pertenece el mensaje
     * @param  string  $role  Rol del emisor (paciente o bot)
     * @param  string  $tipo  Tipo de mensaje (text, image, document, etc.)
     * @param  string|null  $contenido  Contenido del mensaje de texto
     * @param  string|null  $mediaUrl  Ruta del archivo multimedia adjunto
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function logMensaje(WhatsAppConversation $conv, string $role, string $tipo, ?string $contenido = null, ?string $mediaUrl = null): void
    {
        try {
            WhatsAppMensaje::create([
                'whatsapp_conversation_id' => $conv->id,
                'role' => $role,
                'tipo' => $tipo,
                'contenido' => $contenido,
                'media_url' => $mediaUrl,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Error al guardar mensaje WhatsApp: '.$e->getMessage());
        }
    }

    /**
     * Construye una respuesta simple de tipo texto para el flujo de WhatsApp.
     *
     * @param  string  $mensaje  Contenido del mensaje a enviar
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function text(string $mensaje): array
    {
        return ['type' => 'text', 'text' => $mensaje];
    }

    /**
     * Determina si el paciente requiere adjuntar fotos de la cédula (solo cuando el documento no existía en el sistema).
     *
     * @param  WhatsAppConversation  $conv  Conversación actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-25
     */
    protected function requiereFotosCedula(WhatsAppConversation $conv): bool
    {
        $datos = $conv->datos ?: [];

        return (bool) ($datos['es_paciente_nuevo'] ?? false);
    }

    /**
     * Obtiene el paso anterior correspondiente al paso actual de la conversación.
     *
     * @param  WhatsAppConversation  $conv  Conversación actual
     * @param  string  $paso  Paso actual de la conversación
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function pasoAnterior(WhatsAppConversation $conv, string $paso): ?string
    {
        return match ($paso) {
            'confirmar_resumen' => 'seleccionar_servicio',
            'pedir_foto_cedula_frente' => 'seleccionar_servicio',
            'pedir_foto_cedula_dorso' => 'pedir_foto_cedula_frente',
            'pedir_orden' => $this->requiereFotosCedula($conv) ? 'pedir_foto_cedula_dorso' : 'seleccionar_servicio',
            'pedir_autorizacion' => 'pedir_orden',
            'confirmar_solicitud' => 'pedir_autorizacion',
            default => null,
        };
    }

    /**
     * Maneja los comandos de navegación globales (atrás, menú, inicio) del flujo.
     *
     * @param  WhatsAppConversation  $conv  Conversación actual
     * @param  string  $comando  Comando de navegación escrito por el usuario
     * @param  string  $paso  Paso actual de la conversación
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function manejarNavegacion(WhatsAppConversation $conv, string $comando, string $paso): ?array
    {
        if (in_array($comando, ['atras', 'volver', 'atrás'], true)) {
            $anterior = $this->pasoAnterior($conv, $paso);
            if ($anterior === 'seleccionar_servicio') {
                return $this->mostrarServicios($conv);
            }
            if ($anterior) {
                $conv->update(['paso' => $anterior]);

                return $this->recordatorioArchivo($anterior);
            }

            return $this->text("ℹ️ No puede retroceder más. Use *0* para volver al menú principal.");
        }

        if (in_array($comando, ['menu', 'menú'], true)) {
            $this->resetearConversacion($conv);

            return $this->iniciarConversacion($conv);
        }

        if ($comando === '0') {
            $pasosConCeroPropio = [
                'pedir_segundo_apellido',
                'pedir_telefono2',
                'editar_telefono2',
                'confirmar_resumen',
                'confirmar_solicitud',
            ];

            if (in_array($paso, $pasosConCeroPropio, true)) {
                return null;
            }

            return $this->iniciarConversacion($conv);
        }

        if (in_array($comando, ['hola', 'hi', 'inicio'], true)) {
            $pasosArchivo = ['pedir_foto_cedula_frente', 'pedir_foto_cedula_dorso', 'pedir_orden', 'pedir_autorizacion'];
            if (in_array($paso, $pasosArchivo, true)) {
                return $this->recordatorioArchivo($paso);
            }

            return $this->iniciarConversacion($conv);
        }

        return null;
    }

    /**
     * Valida la extensión del archivo multimedia adjunto contra las permitidas.
     *
     * @param  string  $mediaPath  Ruta del archivo multimedia a validar
     * @param  string  $mensajePaso  Mensaje del paso a reenviar si la validación falla
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function validarMedia(string $mediaPath, string $mensajePaso): ?array
    {
        $extension = strtolower(pathinfo($mediaPath, PATHINFO_EXTENSION));
        if (! in_array($extension, self::EXTENSIONES_PERMITIDAS, true)) {
            $mensaje = "❌ *Formato no permitido: .{$extension}*\n\n"
                     ."Solo se aceptan archivos con extensión: *JPG, JPEG, PNG o PDF*."
                     .self::SEPARADOR
                     .$mensajePaso;

            return $this->text($mensaje);
        }

        return null;
    }

    /**
     * Genera un mensaje recordatorio con las instrucciones del archivo solicitado en el paso.
     *
     * @param  string  $paso  Paso del flujo para el cual se genera el recordatorio
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function recordatorioArchivo(string $paso): array
    {
        $documento = match ($paso) {
            'pedir_autorizacion' => 'la autorización médica',
            'pedir_orden' => 'la orden médica',
            'pedir_foto_cedula_frente' => 'la foto frontal de la cédula',
            'pedir_foto_cedula_dorso' => 'la foto posterior de la cédula',
            default => 'el archivo solicitado',
        };

        $instrucciones = match ($paso) {
            'pedir_foto_cedula_frente' => "📷 Adjunte la *foto del frente* de su cédula.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_",
            'pedir_foto_cedula_dorso' => "📷 Adjunte la *foto del reverso* de su cédula.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_",
            'pedir_orden' => "📋 Adjunte la imagen o PDF de la *orden médica*.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_",
            'pedir_autorizacion' => "📋 Adjunte la imagen o PDF de la *autorización médica*.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_",
            default => "Adjunte la imagen o PDF.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_",
        };

        $mensaje = "⛔ *No puede saltar este paso.*\n\n"
                 ."Para continuar, debe adjuntar {$documento} como archivo.\n"
                 ."📋 Solo se aceptan: *JPG, JPEG, PNG o PDF*."
                 .self::SEPARADOR
                 .$instrucciones
                 .self::SEPARADOR
                 ."*Comandos:*\n"
                 ."• *0* — Volver al menú\n"
                 ."• *menu* — Reiniciar\n"
                 ."• *atras* — Paso anterior\n"
                 ."• *hola* — Ver esta ayuda";

        return $this->text($mensaje);
    }

    /**
     * Inicia o reinicia la conversación mostrando el mensaje de bienvenida y pidiendo el documento.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp a iniciar
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function iniciarConversacion(WhatsAppConversation $conv): array
    {
        $sedes = ConfigSede::where('estado', true)
            ->whereHas('servicios', fn ($q) => $q->where('estado', true))
            ->orderBy('nom_sede')
            ->get();

        if ($sedes->isEmpty()) {
            $this->resetearConversacion($conv);

            return $this->text("Lo sentimos, actualmente no hay sedes con servicios disponibles.");
        }

        $this->resetearConversacion($conv);
        $conv = $conv->fresh();

        $conv->update(['paso' => 'pedir_documento']);

        $mensaje = $this->obtenerMensajeBienvenida($conv);

        return $this->text($mensaje);
    }

    /**
     * Obtiene el mensaje de bienvenida configurado para la sede y servicio de la conversación.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function obtenerMensajeBienvenida(WhatsAppConversation $conv): string
    {
        $sedeId = $conv->sede_id;
        $servicioId = null;

        $datos = $conv->datos ?: [];
        if (isset($datos['servicio_id'])) {
            $servicioId = $datos['servicio_id'];
        }

        $config = ConfigWhatsapp::paraSedeYservicio($sedeId, $servicioId)->first();

        if ($config && ! empty($config->mensaje_bienvenida)) {
            return $config->mensaje_bienvenida;
        }

        return "📄 *Bienvenido al sistema de citas de Salud Tolima*\n\n".
               "Por favor, ingrese su *número de documento*:";
    }

    /**
     * Muestra la lista de sedes disponibles para que el paciente seleccione una.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function mostrarSedes(WhatsAppConversation $conv): array
    {
        $sedes = ConfigSede::where('estado', true)
            ->whereHas('servicios', function ($q) {
                $q->where('estado', true);
            })
            ->orderBy('nom_sede')
            ->get();

        if ($sedes->isEmpty()) {
            return $this->text("Lo sentimos, actualmente no hay sedes con servicios disponibles.");
        }

        $rows = [];
        foreach ($sedes as $i => $sede) {
            $rows[] = [
                'id' => (string) ($i + 1),
                'title' => mb_substr($this->tituloSede($sede), 0, 24),
                'description' => $this->descripcionSede($sede),
            ];
        }

        $conv->update(['paso' => 'seleccionar_sede']);

        return [
            'type' => 'list',
            'header' => '🏥 Sistema de Citas',
            'body' => "Seleccione la *sede* donde desea su cita.",
            'button' => 'Ver sedes',
            'footer' => 'Toque una opción para continuar',
            'sections' => [
                [
                    'title' => 'Sedes disponibles',
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * Extrae el nombre corto de la sede a partir del nombre completo separado por guiones.
     *
     * @param  ConfigSede  $sede  Sede de la cual se extrae el título
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function tituloSede(ConfigSede $sede): string
    {
        $partes = explode(' - ', $sede->nom_sede, 2);

        return trim($partes[0]);
    }

    /**
     * Construye la descripción de la sede con el hospital y el número de servicios activos.
     *
     * @param  ConfigSede  $sede  Sede de la cual se construye la descripción
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function descripcionSede(ConfigSede $sede): string
    {
        $partes = explode(' - ', $sede->nom_sede, 2);
        $hospital = isset($partes[1]) ? trim($partes[1]) : '';

        $count = $sede->servicios()->where('estado', true)->count();
        $servicios = $count === 1 ? '1 servicio' : "{$count} servicios";

        $desc = $servicios;
        if (! empty($hospital)) {
            $desc = "{$hospital} · {$servicios}";
        }

        return mb_substr($desc, 0, 72);
    }

    /**
     * Procesa la selección de sede del paciente y muestra los servicios disponibles.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $opcion  Opción numérica seleccionada por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarSeleccionSede(WhatsAppConversation $conv, string $opcion): array
    {
        $opcion = trim($opcion);
        $numero = is_numeric($opcion) ? (int) $opcion : 0;

        $sedes = ConfigSede::where('estado', true)
            ->whereHas('servicios', function ($q) {
                $q->where('estado', true);
            })
            ->orderBy('nom_sede')
            ->get();

        if ($numero < 1 || $numero > $sedes->count()) {
            return $this->mostrarSedes($conv);
        }

        $sede = $sedes[$numero - 1];

        $conv->update(['sede_id' => $sede->id]);

        return $this->mostrarServicios($conv->fresh());
    }

    /**
     * Muestra la lista de servicios disponibles en la sede seleccionada por el paciente.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function mostrarServicios(WhatsAppConversation $conv): array
    {
        $sedeId = $conv->sede_id;
        $servicios = ConfigServicio::where('estado', true)
            ->where('sede_id', $sedeId)
            ->orderBy('nombre')
            ->get();

        if ($servicios->isEmpty()) {
            return $this->text("Lo sentimos, la sede seleccionada no tiene servicios disponibles.");
        }

        $sede = ConfigSede::find($sedeId);

        if (! $sede) {
            $conv->update(['paso' => 'seleccionar_sede']);

            return $this->text("Lo sentimos, la sede seleccionada ya no está disponible. Por favor, seleccione otra.");
        }

        $rows = [];
        foreach ($servicios as $i => $serv) {
            $rows[] = [
                'id' => (string) ($i + 1),
                'title' => mb_substr($serv->nombre, 0, 24),
                'description' => mb_substr($this->descripcionServicio($serv), 0, 72),
            ];
        }

        $conv->update(['paso' => 'seleccionar_servicio']);

        return [
            'type' => 'list',
            'header' => "🏥 {$sede->nom_sede}",
            'body' => "Sede seleccionada correctamente.\n\nSeleccione el *servicio* para su cita.",
            'button' => 'Ver servicios',
            'footer' => 'Toque una opción para continuar',
            'sections' => [
                [
                    'title' => 'Servicios disponibles',
                    'rows' => $rows,
                ],
            ],
        ];
    }

    /**
     * Construye la descripción del servicio con el número de estudios disponibles.
     *
     * @param  ConfigServicio  $serv  Servicio del cual se construye la descripción
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function descripcionServicio(ConfigServicio $serv): string
    {
        $count = $serv->productos()->count();
        if ($count === 0) {
            return 'Servicio médico';
        }

        return $count === 1 ? '1 estudio disponible' : "{$count} estudios disponibles";
    }

    /**
     * Procesa la selección de servicio del paciente y muestra el resumen de la solicitud.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $opcion  Opción numérica seleccionada por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarSeleccionServicio(WhatsAppConversation $conv, string $opcion): array
    {
        $opcion = trim($opcion);
        $numero = is_numeric($opcion) ? (int) $opcion : 0;

        $servicios = ConfigServicio::where('estado', true)
            ->where('sede_id', $conv->sede_id)
            ->orderBy('nombre')
            ->get();

        if ($numero < 1 || $numero > $servicios->count()) {
            return $this->mostrarServicios($conv);
        }

        $servicio = $servicios[$numero - 1];

        $datos = $conv->datos ?: [];
        $datos['servicio_id'] = $servicio->id;
        $datos['servicio_nombre'] = $servicio->nombre;
        $conv->update(['datos' => $datos]);

        $this->whatsAppService->enviarMensaje($conv->telefono, "✅ *Servicio seleccionado: {$servicio->nombre}*");

        $sede = ConfigSede::find($conv->sede_id);
        $sedeNombre = $sede?->nom_sede ?? '—';
        $conv->update(['paso' => 'confirmar_resumen']);

        $requiereCedula = $this->requiereFotosCedula($conv);

        $mensaje = "🏥 *Sede:* {$sedeNombre}\n"
                 ."🩺 *Servicio:* {$servicio->nombre}\n"
                 .self::SEPARADOR
                 ."A continuación necesitaremos que adjunte:\n";

        if ($requiereCedula) {
            $mensaje .= "1. 📷 Foto del *frente* de su cédula\n"
                     ."2. 📷 Foto del *reverso* de su cédula\n"
                     ."3. 📄 *Orden* médica\n"
                     ."4. 📄 *Autorización* médica\n";
        } else {
            $mensaje .= "1. 📄 *Orden* médica\n"
                     ."2. 📄 *Autorización* médica\n";
        }

        $nombreServicioLower = mb_strtolower($servicio->nombre);
        if (str_contains($nombreServicioLower, 'ecograf') || str_contains($nombreServicioLower, 'biopsia')) {
            $mensaje .= "\n💡 *Nota para Biopsias / BACAF:*\n"
                     ."Si su orden médica es para Biopsia o BACAF, recuerde que se requiere enviar el paquete de *3 órdenes y 3 autorizaciones* (Procedimiento + Patología + Guía ecográfica) y el reporte previo.\n";
        }

        $mensaje .= self::SEPARADOR
                 ."¿Está listo para continuar?";

        return [
            'type' => 'button',
            'body' => $mensaje,
            'header' => '📋 Resumen de solicitud',
            'footer' => 'Seleccione una opción para continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, continuar'],
                ['id' => '0', 'title' => 'Cambiar servicio'],
            ],
        ];
    }

    /**
     * Procesa la confirmación del resumen de solicitud antes de pedir los documentos.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente al resumen mostrado
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarResumen(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'continuar', 'listo'], true)) {
            if ($this->requiereFotosCedula($conv)) {
                $conv->update(['paso' => 'pedir_foto_cedula_frente']);

                return $this->text("📷 *Envíe la foto del frente de su cédula.*\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_");
            }

            $conv->update(['paso' => 'pedir_orden']);

            return $this->text("📋 *Envíe la orden médica.*\nAdjunte la imagen o PDF de la orden.\n_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_");
        }

        if (in_array($respuesta, ['0', 'no', 'cancelar', 'menu', 'cambiar'], true)) {
            return $this->mostrarServicios($conv);
        }

        return [
            'type' => 'button',
            'body' => "Opción no válida. ¿Está listo para continuar con su solicitud?",
            'header' => '📋 Resumen de solicitud',
            'footer' => 'Seleccione una opción para continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, continuar'],
                ['id' => '0', 'title' => 'Cambiar servicio'],
            ],
        ];
    }

    /**
     * Procesa el número de documento del paciente, buscándolo o creándolo si no existe.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $documento  Número de documento ingresado por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarDocumento(WhatsAppConversation $conv, string $documento): array
    {
        $documento = trim($documento);

        if (empty($documento) || strlen($documento) < 4) {
            return $this->text("❌ Número de documento inválido. Por favor ingrese su número de documento.");
        }

        if (! preg_match('/^\d{4,15}$/', $documento)) {
            return $this->text("❌ El número de documento solo debe contener números (4 a 15 dígitos).\nEjemplo: *1234567890*");
        }

        $paciente = $this->buscarPaciente($documento, $conv->telefono);
        $esRegistroIncompleto = $paciente && strcasecmp(trim((string) $paciente->pri_nom), 'Pendiente') === 0;

        $datos = $conv->datos ?: [];
        $datos['num_docu'] = $documento;

        if ($paciente && ! $esRegistroIncompleto) {
            $datos['es_paciente_nuevo'] = false;
            $datos['paciente_id'] = $paciente->id;
            $datos['pri_nom'] = $paciente->pri_nom;
            $datos['seg_nom'] = $paciente->seg_nom ?? '';
            $datos['pri_ape'] = $paciente->pri_ape;
            $datos['seg_ape'] = $paciente->seg_ape;
            $datos['direccion'] = $paciente->direccion ?? '';
            $datos['tel'] = $paciente->tel ?? '';
            $datos['cel'] = $paciente->cel ?? '';

            if (! $paciente->cel) {
                $paciente->update(['cel' => $conv->telefono]);
                $datos['cel'] = $conv->telefono;
            }

            $conv->update([
                'datos' => $datos,
                'paso' => 'confirmar_datos_completos',
            ]);

            $nombreMostrar = Paciente::formatearNombreCompleto(
                $paciente->pri_nom,
                $paciente->seg_nom,
                $paciente->pri_ape,
                $paciente->seg_ape
            );
            $body = "📄 *Documento: {$documento}*\n";
            $body .= "👤 *{$nombreMostrar}*\n";
            if ($paciente->direccion) {
                $body .= "📍 {$paciente->direccion}\n";
            }
            if ($paciente->tel) {
                $body .= "📞 {$paciente->tel}";
            }
            $body .= self::SEPARADOR;
            $body .= "¿Son correctos sus datos?";

            return [
                'type' => 'button',
                'body' => $body,
                'header' => '✅ Datos encontrados',
                'footer' => 'Verifique antes de continuar',
                'buttons' => [
                    ['id' => '1', 'title' => 'Sí, correcto'],
                    ['id' => '2', 'title' => 'No, editar'],
                ],
            ];
        }

        if (! $paciente) {
            $paciente = Paciente::create([
                'tipo_documento_id' => 1,
                'num_docu' => $documento,
                'pri_nom' => 'Pendiente',
                'cel' => $conv->telefono,
            ]);
        }

        $datos['es_paciente_nuevo'] = true;
        $datos['paciente_id'] = $paciente->id;
        $datos['pri_nom'] = 'Pendiente';
        $datos['pri_ape'] = '';
        $datos['seg_ape'] = '';

        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_nombres',
        ]);

        return $this->text("📄 *Documento: {$documento}*\n\nNo encontramos sus datos registrados.\nPor favor, ingrese sus *nombres completos*:");
    }

    /**
     * Procesa y valida los nombres del paciente y avanza al paso del primer apellido.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $nombres  Nombres completos ingresados por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarNombres(WhatsAppConversation $conv, string $nombres): array
    {
        $nombres = trim($nombres);

        if (empty($nombres) || strlen($nombres) < 3) {
            return $this->text("❌ Por favor ingrese sus nombres completos (mínimo 3 caracteres).");
        }

        if (! preg_match('/^[a-zA-ZáéíóúüñÑÁÉÍÓÚÜ\s]+$/', $nombres)) {
            return $this->text("❌ Los nombres solo deben contener letras.\nEjemplo: *Juan Carlos*");
        }

        $datos = $conv->datos ?: [];
        $datos['pri_nom'] = $nombres;
        unset($datos['nombres']);
        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_primer_apellido',
        ]);

        return $this->text("Gracias. Ahora escriba su *primer apellido*:");
    }

    /**
     * Procesa y valida el primer apellido del paciente y avanza al segundo apellido.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $apellido  Primer apellido ingresado por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarPrimerApellido(WhatsAppConversation $conv, string $apellido): array
    {
        $apellido = trim($apellido);

        if (empty($apellido) || strlen($apellido) < 2) {
            return $this->text("❌ Por favor ingrese un apellido válido (mínimo 2 caracteres).");
        }

        if (! preg_match('/^[a-zA-ZáéíóúüñÑÁÉÍÓÚÜ\s]+$/', $apellido)) {
            return $this->text("❌ El apellido solo debe contener letras.\nEjemplo: *García*");
        }

        $datos = $conv->datos ?: [];
        $datos['pri_ape'] = $apellido;
        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_segundo_apellido',
        ]);

        return $this->text("Gracias. Ahora escriba su *segundo apellido* (o escriba *0* si no tiene):");
    }

    /**
     * Procesa el segundo apellido del paciente y muestra la confirmación de datos.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $apellido  Segundo apellido ingresado, o 0 si no tiene
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarSegundoApellido(WhatsAppConversation $conv, string $apellido): array
    {
        $apellido = trim($apellido);

        if ($apellido !== '0' && ! empty($apellido) && ! preg_match('/^[a-zA-ZáéíóúüñÑÁÉÍÓÚÜ\s]+$/', $apellido)) {
            return $this->text("❌ El apellido solo debe contener letras. Escriba *0* si no tiene segundo apellido.");
        }

        $datos = $conv->datos ?: [];
        $datos['seg_ape'] = ($apellido === '0') ? '' : $apellido;

        $conv->update([
            'datos' => $datos,
            'paso' => 'confirmar_datos_paciente',
        ]);

        $nomConfirmar = $datos['pri_nom'] ?? $datos['nombres'] ?? '';
        $body = "*Confirme sus datos:*\n\n"
              ."• Nombres: {$nomConfirmar}\n"
              ."• Primer apellido: {$datos['pri_ape']}\n"
              ."• Segundo apellido: ".($datos['seg_ape'] ?: '—')."\n"
              ."• Documento: {$datos['num_docu']}";

        return [
            'type' => 'button',
            'body' => $body,
            'header' => '✅ Datos del paciente',
            'footer' => 'Verifique antes de continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, correcto'],
                ['id' => '2', 'title' => 'No, corregir'],
            ],
        ];
    }

    /**
     * Procesa la confirmación de los nombres del paciente y avanza a la dirección.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación de datos
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarDatos(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'correcto', 'continuar'])) {
            $datos = $conv->datos ?: [];
            $pacienteId = $datos['paciente_id'] ?? null;

            if ($pacienteId) {
                Paciente::where('id', $pacienteId)->update([
                    'pri_nom' => $datos['pri_nom'] ?? $datos['nombres'] ?? 'Pendiente',
                    'pri_ape' => $datos['pri_ape'],
                    'seg_ape' => $datos['seg_ape'] ?? '',
                ]);
            }

            $conv->update(['paso' => 'pedir_direccion']);

            return $this->text("✅ *Nombres registrados*\n\n📍 *Escriba su dirección de residencia:*");
        }

        $datos = $conv->datos ?: [];
        unset($datos['pri_nom'], $datos['nombres'], $datos['seg_nom'], $datos['pri_ape'], $datos['seg_ape']);
        $conv->update([
            'datos' => $datos,
            'paso' => 'corregir_telefono',
        ]);

        return $this->text("Entendido. Vamos a corregir sus datos paso a paso.\n\n📱 *Escriba su número de teléfono / celular de contacto:*");
    }

    /**
     * Procesa la corrección del teléfono del paciente y avanza a solicitar los nombres.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $telefono  Número de teléfono o celular ingresado
     * @return array Mensaje de respuesta solicitando los nombres
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-25
     */
    protected function procesarCorregirTelefono(WhatsAppConversation $conv, string $telefono): array
    {
        $telefono = trim($telefono);

        if (empty($telefono) || strlen($telefono) < 7) {
            return $this->text("❌ Número inválido. Ingrese un número de teléfono o celular válido (mínimo 7 dígitos).\nEjemplo: *3001234567*");
        }

        if (! preg_match('/^\d{7,10}$/', $telefono)) {
            return $this->text("❌ El teléfono solo debe contener números (7 a 10 dígitos).\nEjemplo: *3001234567*");
        }

        $datos = $conv->datos ?: [];
        $datos['tel'] = $telefono;
        $datos['cel'] = $telefono;

        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_nombres',
        ]);

        return $this->text("✅ *Teléfono registrado*\n\n👤 *Escriba sus nombres completos:*");
    }

    /**
     * Procesa la confirmación de los datos completos del paciente existente y muestra las sedes.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación de datos
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarDatosCompletos(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'correcto', 'continuar'])) {
            $datos = $conv->datos ?: [];
            $pacienteId = $datos['paciente_id'] ?? null;

            if ($pacienteId) {
                Paciente::where('id', $pacienteId)->update([
                    'direccion' => $datos['direccion'] ?? '',
                    'tel' => $datos['tel'] ?? '',
                    'cel' => $datos['cel'] ?? $conv->telefono,
                ]);
            }

            $conv->update(['paso' => 'seleccionar_sede']);

            $this->whatsAppService->enviarMensaje($conv->telefono, "✅ *Datos confirmados*");

            return $this->mostrarSedes($conv->fresh());
        }

        $datos = $conv->datos ?: [];
        unset($datos['pri_nom'], $datos['nombres'], $datos['seg_nom'], $datos['pri_ape'], $datos['seg_ape'], $datos['direccion'], $datos['tel'], $datos['cel']);
        $conv->update(['datos' => $datos, 'paso' => 'corregir_telefono']);

        return $this->text("Entendido. Vamos a corregir sus datos paso a paso.\n\n📱 *Escriba su número de teléfono / celular de contacto:*");
    }

    /**
     * Crea el paciente con los datos recopilados y continúa al flujo de sedes.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function crearPacienteYContinuar(WhatsAppConversation $conv): array
    {
        $datos = $conv->datos ?: [];

        $paciente = Paciente::create([
            'tipo_documento_id' => 1,
            'num_docu' => $datos['num_docu'],
            'pri_nom' => $datos['pri_nom'] ?? $datos['nombres'] ?? 'Pendiente',
            'pri_ape' => $datos['pri_ape'],
            'seg_ape' => $datos['seg_ape'] ?? '',
            'cel' => $conv->telefono,
        ]);

        $datos['paciente_id'] = $paciente->id;
        $datos['requiere_fotos'] = true;

        $conv->update([
            'datos' => $datos,
            'paso' => 'seleccionar_sede',
        ]);

        $respuesta = "✅ *Paciente registrado exitosamente!*";
        $this->whatsAppService->enviarMensaje($conv->telefono, $respuesta);

        return $this->mostrarSedes($conv->fresh());
    }

    /**
     * Muestra la confirmación de la dirección del paciente o pide ingresarla si está vacía.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function mostrarConfirmarDireccion(WhatsAppConversation $conv): array
    {
        $datos = $conv->datos ?: [];
        $direccion = $datos['direccion'] ?? '';

        if (empty($direccion)) {
            $conv->update(['paso' => 'editar_direccion']);

            return $this->text("📍 *Escriba su dirección de residencia:*");
        }

        return [
            'type' => 'button',
            'body' => "📍 *Dirección actual:*\n{$direccion}\n\n¿Es correcta?",
            'header' => 'Confirmar dirección',
            'footer' => 'Verifique antes de continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, correcto'],
                ['id' => '2', 'title' => 'No, cambiar'],
            ],
        ];
    }

    /**
     * Procesa la confirmación de la dirección y avanza a la confirmación del teléfono 1.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación de dirección
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarDireccion(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'correcto', 'continuar'])) {
            $conv->update(['paso' => 'confirmar_telefono1']);

            return $this->mostrarConfirmarTelefono1($conv);
        }

        $conv->update(['paso' => 'editar_direccion']);

        return $this->text("📍 *Escriba la nueva dirección:*");
    }

    /**
     * Valida y guarda la dirección editada por el paciente y avanza al teléfono 1.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $direccion  Dirección ingresada por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarEditarDireccion(WhatsAppConversation $conv, string $direccion): array
    {
        $direccion = trim($direccion);

        if (empty($direccion) || strlen($direccion) < 5) {
            return $this->text("❌ Dirección inválida. Por favor ingrese una dirección válida (mínimo 5 caracteres).");
        }

        if (strlen($direccion) > 200) {
            return $this->text("❌ Dirección demasiado larga (máximo 200 caracteres). Por favor resuma la dirección.");
        }

        $datos = $conv->datos ?: [];
        $datos['direccion'] = $direccion;
        $conv->update(['datos' => $datos, 'paso' => 'confirmar_telefono1']);

        return $this->mostrarConfirmarTelefono1($conv);
    }

    /**
     * Muestra la confirmación del teléfono 1 del paciente o pide ingresarlo si está vacío.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function mostrarConfirmarTelefono1(WhatsAppConversation $conv): array
    {
        $datos = $conv->datos ?: [];
        $tel = $datos['tel'] ?? '';

        if (empty($tel)) {
            $conv->update(['paso' => 'editar_telefono1']);

            return $this->text("📞 *Escriba su número de teléfono 1:*");
        }

        return [
            'type' => 'button',
            'body' => "📞 *Teléfono 1 actual:*\n{$tel}\n\n¿Es correcto?",
            'header' => 'Confirmar teléfono 1',
            'footer' => 'Verifique antes de continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, correcto'],
                ['id' => '2', 'title' => 'No, cambiar'],
            ],
        ];
    }

    /**
     * Procesa la confirmación del teléfono 1 y avanza a la confirmación del teléfono 2.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación del teléfono
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarTelefono1(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'correcto', 'continuar'])) {
            $conv->update(['paso' => 'confirmar_telefono2']);

            return $this->mostrarConfirmarTelefono2($conv);
        }

        $conv->update(['paso' => 'editar_telefono1']);

        return $this->text("📞 *Escriba el nuevo número de teléfono 1:*");
    }

    /**
     * Valida y guarda el teléfono 1 editado por el paciente y vuelve a su confirmación.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $telefono  Número de teléfono 1 ingresado por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarEditarTelefono1(WhatsAppConversation $conv, string $telefono): array
    {
        $telefono = trim($telefono);

        if (empty($telefono) || strlen($telefono) < 7) {
            return $this->text("❌ Número inválido. Por favor ingrese un número de teléfono válido (mínimo 7 dígitos).");
        }

        $datos = $conv->datos ?: [];
        $datos['tel'] = $telefono;
        $conv->update(['datos' => $datos, 'paso' => 'confirmar_telefono1']);

        return $this->mostrarConfirmarTelefono1($conv->fresh());
    }

    /**
     * Muestra la confirmación del teléfono 2 del paciente o pide ingresarlo si está vacío.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function mostrarConfirmarTelefono2(WhatsAppConversation $conv): array
    {
        $datos = $conv->datos ?: [];
        $cel = $datos['cel'] ?? '';

        if (empty($cel)) {
            $conv->update(['paso' => 'editar_telefono2']);

            return $this->text("📱 *Escriba su número de teléfono 2:*\n\n_(Si no tiene, escriba 0 para omitir)_");
        }

        return [
            'type' => 'button',
            'body' => "📱 *Teléfono 2 actual:*\n{$cel}\n\n¿Es correcto?",
            'header' => 'Confirmar teléfono 2',
            'footer' => 'Verifique antes de continuar',
            'buttons' => [
                ['id' => '1', 'title' => 'Sí, correcto'],
                ['id' => '2', 'title' => 'No, cambiar'],
            ],
        ];
    }

    /**
     * Procesa la confirmación del teléfono 2 y guarda el contacto o pide editarlo.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación del teléfono
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarTelefono2(WhatsAppConversation $conv, string $respuesta): array
    {
        $respuesta = trim(mb_strtolower($respuesta));

        if (in_array($respuesta, ['1', 'si', 'sí', 'correcto', 'continuar'])) {
            return $this->guardarContactoYContinuar($conv);
        }

        $conv->update(['paso' => 'editar_telefono2']);

        return $this->text("📱 *Escriba el nuevo número de teléfono 2:*\n\n_(Si no tiene, escriba 0 para omitir)_");
    }

    /**
     * Guarda el teléfono 2 editado por el paciente y continúa al guardado del contacto.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $telefono  Número de teléfono 2 ingresado, o 0 para omitir
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarEditarTelefono2(WhatsAppConversation $conv, string $telefono): array
    {
        $telefono = trim($telefono);

        if ($telefono !== '0' && ! preg_match('/^\d{7,10}$/', $telefono)) {
            return $this->text("❌ El teléfono solo debe contener números (7 a 10 dígitos). Escriba *0* si no tiene otro teléfono.");
        }

        $datos = $conv->datos ?: [];
        $datos['cel'] = ($telefono === '0') ? '' : $telefono;
        $conv->update(['datos' => $datos]);

        return $this->guardarContactoYContinuar($conv->fresh());
    }

    /**
     * Guarda los datos de contacto del paciente en la base de datos y muestra las sedes.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function guardarContactoYContinuar(WhatsAppConversation $conv): array
    {
        $datos = $conv->datos ?: [];
        $pacienteId = $datos['paciente_id'] ?? null;

        if ($pacienteId) {
            Paciente::where('id', $pacienteId)->update([
                'pri_nom' => $datos['pri_nom'] ?? $datos['nombres'] ?? 'Pendiente',
                'pri_ape' => $datos['pri_ape'] ?? '',
                'seg_ape' => $datos['seg_ape'] ?? '',
                'direccion' => $datos['direccion'] ?? '',
                'tel' => $datos['tel'] ?? '',
                'cel' => $datos['cel'] ?? $conv->telefono,
            ]);
        }

        $conv->update(['paso' => 'seleccionar_sede']);

        $this->whatsAppService->enviarMensaje($conv->telefono, "✅ *Datos registrados correctamente!*");

        return $this->mostrarSedes($conv->fresh());
    }

    /**
     * Valida y guarda la dirección de residencia del paciente y pide el teléfono 1.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $direccion  Dirección ingresada por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarDireccion(WhatsAppConversation $conv, string $direccion): array
    {
        $direccion = trim($direccion);

        if (empty($direccion) || strlen($direccion) < 5) {
            return $this->text("❌ Dirección inválida. Por favor ingrese una dirección válida (mínimo 5 caracteres).");
        }

        if (strlen($direccion) > 200) {
            return $this->text("❌ Dirección demasiado larga (máximo 200 caracteres). Por favor resuma la dirección.");
        }

        $datos = $conv->datos ?: [];
        $datos['direccion'] = $direccion;
        $conv->update(['datos' => $datos, 'paso' => 'pedir_telefono1']);

        return $this->text("✅ *Dirección registrada*\n\n📞 *Escriba su número de teléfono 1:*");
    }

    /**
     * Valida y guarda el teléfono 1 del paciente y pide el teléfono 2.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $telefono  Número de teléfono 1 ingresado por el paciente
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarTelefono1(WhatsAppConversation $conv, string $telefono): array
    {
        $telefono = trim($telefono);

        if (empty($telefono) || strlen($telefono) < 7) {
            return $this->text("❌ Número inválido. Ingrese un número de teléfono válido (mínimo 7 dígitos).");
        }

        if (! preg_match('/^\d{7,10}$/', $telefono)) {
            return $this->text("❌ El teléfono solo debe contener números (7 a 10 dígitos).\nEjemplo: *3001234567*");
        }

        $datos = $conv->datos ?: [];
        $datos['tel'] = $telefono;
        $conv->update(['datos' => $datos, 'paso' => 'pedir_telefono2']);

        return $this->text("✅ *Teléfono 1 registrado*\n\n📱 *Escriba su número de teléfono 2* (o *0* si no tiene):");
    }

    /**
     * Valida y guarda el teléfono 2 del paciente y continúa al guardado del contacto.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $telefono  Número de teléfono 2 ingresado, o 0 para omitir
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarTelefono2(WhatsAppConversation $conv, string $telefono): array
    {
        $telefono = trim($telefono);

        if ($telefono !== '0' && ! preg_match('/^\d{7,10}$/', $telefono)) {
            return $this->text("❌ El teléfono solo debe contener números (7 a 10 dígitos). Escriba *0* si no tiene otro teléfono.");
        }

        $datos = $conv->datos ?: [];
        $datos['cel'] = ($telefono === '0') ? '' : $telefono;
        $conv->update(['datos' => $datos]);

        return $this->guardarContactoYContinuar($conv->fresh());
    }

    /**
     * Procesa la foto del frente de la cédula adjuntada por el paciente.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $mensaje  Contenido del mensaje recibido
     * @param  string  $tipoMensaje  Tipo de mensaje recibido (text u otro)
     * @param  string|null  $mediaPath  Ruta del archivo multimedia adjunto
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarFotoCedulaFrente(
        WhatsAppConversation $conv,
        string $mensaje,
        string $tipoMensaje = 'text',
        ?string $mediaPath = null
    ): array {
        if ($tipoMensaje === 'text' || ! $mediaPath) {
            return $this->recordatorioArchivo('pedir_foto_cedula_frente');
        }

        $error = $this->validarMedia($mediaPath, "📷 *Envíe la foto del frente de su cédula.*");
        if ($error) {
            return $error;
        }

        $datos = $conv->datos ?: [];
        $datos['ruta_cedula_frente_media'] = $mediaPath;

        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_foto_cedula_dorso',
        ]);

        $response = "✅ *Foto del frente registrada*";
        $response .= "\n📎 Archivo: ".basename($mediaPath);
        $response .= self::SEPARADOR;
        $response .= "📷 *Envíe la foto del reverso de su cédula.*\n";
        $response .= "_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_";

        return $this->text($response);
    }

    /**
     * Procesa la foto del reverso de la cédula adjuntada por el paciente.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $mensaje  Contenido del mensaje recibido
     * @param  string  $tipoMensaje  Tipo de mensaje recibido (text u otro)
     * @param  string|null  $mediaPath  Ruta del archivo multimedia adjunto
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarFotoCedulaDorso(
        WhatsAppConversation $conv,
        string $mensaje,
        string $tipoMensaje = 'text',
        ?string $mediaPath = null
    ): array {
        if ($tipoMensaje === 'text' || ! $mediaPath) {
            return $this->recordatorioArchivo('pedir_foto_cedula_dorso');
        }

        $error = $this->validarMedia($mediaPath, "📷 *Envíe la foto del reverso de su cédula.*");
        if ($error) {
            return $error;
        }

        $datos = $conv->datos ?: [];
        $datos['ruta_cedula_dorso_media'] = $mediaPath;

        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_orden',
        ]);

        $response = "✅ *Foto del reverso registrada*";
        $response .= "\n📎 Archivo: ".basename($mediaPath);
        $response .= self::SEPARADOR;
        $response .= "📋 *Envíe la orden médica.*\n";
        $response .= "Adjunte la imagen o PDF de la orden.\n";
        $response .= "_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_";

        return $this->text($response);
    }

    /**
     * Procesa la orden médica adjuntada por el paciente y pide la autorización.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $mensaje  Contenido del mensaje recibido
     * @param  string  $tipoMensaje  Tipo de mensaje recibido (text u otro)
     * @param  string|null  $mediaPath  Ruta del archivo multimedia adjunto
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarOrden(
        WhatsAppConversation $conv,
        string $mensaje,
        string $tipoMensaje = 'text',
        ?string $mediaPath = null
    ): array {
        if ($tipoMensaje === 'text' || ! $mediaPath) {
            return $this->recordatorioArchivo('pedir_orden');
        }

        $error = $this->validarMedia($mediaPath, "📋 *Envíe la orden médica.*");
        if ($error) {
            return $error;
        }

        $datos = $conv->datos ?: [];
        $datos['ruta_orden_media'] = $mediaPath;
        unset($datos['numero_orden']);

        $conv->update([
            'datos' => $datos,
            'paso' => 'pedir_autorizacion',
        ]);

        $response = "✅ *Orden registrada*";
        $response .= "\n📎 Archivo: ".basename($mediaPath);
        $response .= self::SEPARADOR;
        $response .= "📋 *Envíe la autorización médica.*\n";
        $response .= "Adjunte la imagen o PDF de la autorización.\n";
        $response .= "_(Solo se aceptan archivos JPG, JPEG, PNG o PDF)_";

        return $this->text($response);
    }

    /**
     * Procesa la autorización médica adjuntada y muestra el resumen final de la solicitud.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $mensaje  Contenido del mensaje recibido
     * @param  string  $tipoMensaje  Tipo de mensaje recibido (text u otro)
     * @param  string|null  $mediaPath  Ruta del archivo multimedia adjunto
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarAutorizacion(
        WhatsAppConversation $conv,
        string $mensaje,
        string $tipoMensaje = 'text',
        ?string $mediaPath = null
    ): array {
        if ($tipoMensaje === 'text' || ! $mediaPath) {
            return $this->recordatorioArchivo('pedir_autorizacion');
        }

        $error = $this->validarMedia($mediaPath, "📋 *Envíe la autorización médica.*");
        if ($error) {
            return $error;
        }

        $datos = $conv->datos ?: [];
        $datos['ruta_autorizacion_media'] = $mediaPath;
        unset($datos['numero_autorizacion']);

        $conv->update([
            'datos' => $datos,
        ]);

        $pacienteId = $datos['paciente_id'] ?? null;
        $paciente = $pacienteId ? Paciente::find($pacienteId) : null;

        if (! $paciente) {
            $this->resetearConversacion($conv);

            return $this->text("❌ Error al procesar el paciente. Por favor contacte a soporte.");
        }

        $conv->update(['paso' => 'confirmar_solicitud']);

        $servicio = $datos['servicio_nombre'] ?? 'Estudio';
        $nombrePaciente = Paciente::formatearNombreCompleto(
            $datos['pri_nom'] ?? $datos['nombres'] ?? '',
            $datos['seg_nom'] ?? null,
            $datos['pri_ape'] ?? null,
            $datos['seg_ape'] ?? null
        );
        $sede = $conv->sede_id ? ConfigSede::find($conv->sede_id) : null;
        $sedeNombre = $sede?->nom_sede ?? '—';

        $mensajeR = "📋 *Confirme su solicitud*";
        $mensajeR .= self::SEPARADOR;
        $mensajeR .= "🩺 *Servicio:* {$servicio}\n";
        $mensajeR .= "🏥 *Sede:* {$sedeNombre}\n";
        $mensajeR .= "👤 *Paciente:* {$nombrePaciente}\n";
        $mensajeR .= "🆔 *Documento:* {$datos['num_docu']}\n";
        $telefonoResumen = ($datos['tel'] ?? '') ?: (($datos['cel'] ?? '') ?: $conv->telefono);
        $mensajeR .= "📞 *Tel:* {$telefonoResumen}\n";
        $direccionResumen = $datos['direccion'] ?? '';
        if (! empty($direccionResumen)) {
            $mensajeR .= "📍 *Dirección:* {$direccionResumen}\n";
        }

        if (! empty($datos['ruta_cedula_frente_media'])) {
            $mensajeR .= "📎 Cédula frente: ✓\n";
        }
        if (! empty($datos['ruta_cedula_dorso_media'])) {
            $mensajeR .= "📎 Cédula reverso: ✓\n";
        }
        if (! empty($datos['ruta_orden_media'])) {
            $mensajeR .= "📎 Orden médica: ✓\n";
        }
        if (! empty($datos['ruta_autorizacion_media'])) {
            $mensajeR .= "📎 Autorización: ✓\n";
        }

        $mensajeR .= self::SEPARADOR;

        return [
            'type' => 'button',
            'body' => $mensajeR."¿Desea enviar y confirmar su solicitud de cita?",
            'buttons' => [
                ['id' => 'btn_confirmar_solicitud', 'title' => 'Confirmar Cita'],
                ['id' => 'btn_cancelar_solicitud', 'title' => 'Cancelar'],
            ],
            'footer' => 'O responda 1 para confirmar / 0 para cancelar',
        ];
    }

    /**
     * Confirma y envía la solicitud de cita, creándola en la base de datos y notificando.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp actual
     * @param  string  $respuesta  Respuesta del paciente a la confirmación final
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function procesarConfirmarSolicitud(
        WhatsAppConversation $conv,
        string $respuesta
    ): array {
        if ($conv->cita_id && AgendaCita::find($conv->cita_id)) {
            return $this->text("✅ Su cita ya fue registrada. En 24 horas será notificado.");
        }

        $respuesta = trim(mb_strtolower($respuesta));

        if (! in_array($respuesta, ['1', 'si', 'sí', 'confirmar', 'enviar', 'btn_confirmar', 'btn_confirmar_solicitud'], true)) {
            if (in_array($respuesta, ['0', 'no', 'cancelar', 'btn_cancelar', 'btn_cancelar_solicitud'], true)) {
                $this->resetearConversacion($conv);
                $this->whatsAppService->enviarMensaje($conv->telefono, "❌ Solicitud cancelada. Puede iniciar de nuevo cuando desee.");

                return $this->iniciarConversacion($conv);
            }

            return $this->text("Opción no válida. Responda *1* para confirmar o *0* para cancelar.");
        }

        $datos = $conv->datos ?: [];
        $pacienteId = $datos['paciente_id'] ?? null;
        $paciente = $pacienteId ? Paciente::find($pacienteId) : null;

        if (! $paciente) {
            $this->resetearConversacion($conv);

            return $this->text("❌ Error al procesar el paciente. Por favor contacte a soporte.");
        }

        $cita = DB::transaction(function () use ($conv, $paciente, $datos) {
            $convActual = WhatsAppConversation::lockForUpdate()->find($conv->id);

            if ($convActual->cita_id) {
                $citaExistente = AgendaCita::find($convActual->cita_id);
                if ($citaExistente) {
                    return $citaExistente;
                }
            }

            $nuevaCita = AgendaCita::create([
                'paciente_id' => $paciente->id,
                'servicio_id' => $datos['servicio_id'],
                'sede_id' => $convActual->sede_id,
                'quien_registro_id' => null,
                'quien_confirma_id' => null,
                'numero_orden' => null,
                'numero_autorizacion' => null,
                'ruta_orden_media' => $datos['ruta_orden_media'] ?? null,
                'ruta_cedula_frente_media' => $datos['ruta_cedula_frente_media'] ?? null,
                'ruta_cedula_dorso_media' => $datos['ruta_cedula_dorso_media'] ?? null,
                'ruta_autorizacion_media' => $datos['ruta_autorizacion_media'] ?? null,
                'estado' => 'solicitada',
                'whatsapp_token' => bin2hex(random_bytes(16)),
            ]);

            $convActual->update([
                'cita_id' => $nuevaCita->id,
                'paso' => 'cita_creada',
            ]);

            return $nuevaCita;
        });

        AuditLogger::evento(
            'whatsapp_cita_creada',
            $cita,
            "Cita solicitada vía WhatsApp | Paciente: {$paciente->pri_nom} {$paciente->pri_ape} | Documento: {$datos['num_docu']} | Servicio: {$datos['servicio_nombre']}"
        );

        $nomDatos = $datos['pri_nom'] ?? $datos['nombres'] ?? '';

        try {
            $users = User::permission('citas.index')->get();
            $nombrePacienteNotif = trim($nomDatos.' '.($datos['pri_ape'] ?? ''));
            Notification::send($users, new CitaSolicitadaNotification(
                citaId: $cita->id,
                pacienteNombre: $nombrePacienteNotif ?: 'Paciente',
                servicio: $datos['servicio_nombre'] ?? null,
                sede: $conv->sede_id ? (ConfigSede::find($conv->sede_id)?->nom_sede) : null,
            ));
        } catch (\Throwable $e) {
            Log::warning('Error al notificar nueva cita: '.$e->getMessage());
        }

        $servicio = $datos['servicio_nombre'] ?? 'Estudio';
        $nombrePaciente = Paciente::formatearNombreCompleto(
            $nomDatos,
            $datos['seg_nom'] ?? null,
            $datos['pri_ape'] ?? null,
            $datos['seg_ape'] ?? null
        );
        $sede = $conv->sede_id ? ConfigSede::find($conv->sede_id) : null;
        $sedeNombre = $sede?->nom_sede ?? '—';

        $mensajeR = "✅ *Solicitud de Cita Confirmada*";
        $mensajeR .= self::SEPARADOR;
        $mensajeR .= "📋 *Detalles:*\n";
        $mensajeR .= "• Servicio: {$servicio}\n";
        $mensajeR .= "• Sede: {$sedeNombre}\n";
        $mensajeR .= "• Paciente: {$nombrePaciente}\n";
        $mensajeR .= "• Documento: {$datos['num_docu']}\n";

        if (! empty($datos['ruta_cedula_frente_media'])) {
            $mensajeR .= "• 📎 Cédula frente: ".basename($datos['ruta_cedula_frente_media'])."\n";
        }
        if (! empty($datos['ruta_cedula_dorso_media'])) {
            $mensajeR .= "• 📎 Cédula reverso: ".basename($datos['ruta_cedula_dorso_media'])."\n";
        }
        if (! empty($datos['ruta_orden_media'])) {
            $mensajeR .= "• 📎 Orden: ".basename($datos['ruta_orden_media'])."\n";
        }
        if (! empty($datos['ruta_autorizacion_media'])) {
            $mensajeR .= "• 📎 Autorización: ".basename($datos['ruta_autorizacion_media'])."\n";
        }

        $mensajeR .= self::SEPARADOR;
        $mensajeR .= "⏰ Su solicitud ha sido registrada.\n";
        $mensajeR .= "En 24 horas será notificado con la fecha y hora de su cita.\n\n";
        $mensajeR .= "_Gracias por confiar en nosotros._";

        return $this->text($mensajeR);
    }

    /**
     * Busca un paciente por número de documento en SAHI y local, sincronizándolo si existe.
     *
     * @param  string  $documento  Número de documento del paciente a buscar
     * @param  string|null  $telefono  Teléfono del paciente para completar el registro
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function buscarPaciente(string $documento, ?string $telefono = null): ?Paciente
    {
        try {
            $sahiPaciente = SahiPaciente::where('PA_NUMDOCU', $documento)->first();

            if ($sahiPaciente) {
                return Paciente::updateOrCreate(
                    ['num_docu' => $sahiPaciente->PA_NUMDOCU],
                    [
                        'tipo_documento_id' => 1,
                        'pri_nom' => trim((string) $sahiPaciente->PA_NOMB1),
                        'seg_nom' => trim((string) $sahiPaciente->PA_NOMB2) ?: null,
                        'pri_ape' => trim((string) $sahiPaciente->PA_APELL1) ?: null,
                        'seg_ape' => trim((string) $sahiPaciente->PA_APELL2) ?: null,
                        'sexo' => $sahiPaciente->PA_SEXO,
                        'fec_naci' => $sahiPaciente->PA_FENAC,
                        'direccion' => $sahiPaciente->PA_DIRECC,
                        'tel' => $sahiPaciente->PA_TELEFO,
                        'cel' => $telefono ?? '',
                    ]
                );
            }
        } catch (\Throwable $e) {
            // SAHI no disponible — continuar con búsqueda local
        }

        return Paciente::where('num_docu', $documento)->first();
    }

    /**
     * Obtiene o crea la conversación de WhatsApp del teléfono y asigna la sede si es posible.
     *
     * @param  string  $telefono  Número de teléfono del paciente
     * @param  string|null  $phoneNumberId  Identificador del número de WhatsApp receptor
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function obtenerOCrearConversacion(string $telefono, ?string $phoneNumberId = null): WhatsAppConversation
    {
        $conv = WhatsAppConversation::firstOrCreate(
            ['telefono' => $telefono],
            ['paso' => 'inicio', 'datos' => []]
        );

        if ($phoneNumberId && ! $conv->sede_id) {
            $number = ConfigSedeWhatsappNumber::where('phone_number_id', $phoneNumberId)
                ->where('activo', true)
                ->first();

            if ($number) {
                $conv->update(['sede_id' => $number->sede_id]);
            }
        }

        return $conv->fresh();
    }

    /**
     * Resetea la conversación de WhatsApp al estado inicial y limpia los datos almacenados.
     *
     * @param  WhatsAppConversation  $conv  Conversación de WhatsApp a resetear
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function resetearConversacion(WhatsAppConversation $conv): void
    {
        AuditLogger::evento(
            'whatsapp_conversacion_reseteada',
            $conv,
            "Conversación WhatsApp reseteada | Teléfono: {$conv->telefono} | Paso anterior: {$conv->paso}"
        );

        $conv->update([
            'paso' => 'inicio',
            'datos' => [],
            'cita_id' => null,
            'sede_id' => null,
        ]);
    }

    /**
     * Normaliza un número de teléfono agregando el prefijo del país de Colombia si falta.
     *
     * @param  string  $telefono  Número de teléfono a formatear
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-10-13
     */
    protected function formatearTelefono(string $telefono): string
    {
        $telefono = preg_replace('/[^0-9]/', '', $telefono);

        if (str_starts_with($telefono, '57')) {
            return $telefono;
        }

        if (str_starts_with($telefono, '0')) {
            return '57'.substr($telefono, 1);
        }

        if (str_starts_with($telefono, '3')) {
            return '57'.$telefono;
        }

        return $telefono;
    }
}
