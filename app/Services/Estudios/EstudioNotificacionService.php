<?php

namespace App\Services\Estudios;

use App\Helpers\DicomHelper;
use App\Mail\NotificacionDeLectura;
use App\Mail\ReportarLectura;
use App\Models\Estudio\Estudio;
use App\Services\BaseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class EstudioNotificacionService extends BaseService
{
    /**
     * Lista estudios para notificación con información completa de paciente, médico y sede
     *
     * @param  array  $filters  Filtros de búsqueda: num_docu, nombre, fechas
     *
     * @returns array Respuesta con la lista de estudios para notificar (máx 1000)
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function listarEstudios(array $filters): array
    {
        $query = Estudio::query()->select(
            'estudios.id', 'estudios.study_iuid', 'estudios.atencion', 'estudios.fec_estudio',
            'estudios_productos.fechor_lectura',
            'pacientes.num_docu', 'pacientes.nombres as nom_pacien',
            'pacientes.direccion', 'pacientes.email', 'pacientes.tel',
            'pacientes.sexo', 'pacientes.fec_naci',
            'estudios_productos.id AS estudio_producto_id',
            'estudios_productos.lectura', 'estudios_productos.cod_cups', 'estudios_productos.nom_produc',
            'estudios_productos.fechor_trascrito',
            'users.num_docu as num_docu_medico', 'users.name as nombres_medico',
            'users.reg_med as reg_medico', 'users.firma as firma_medico',
            'config_sedes.id as sede_id', 'config_sedes.nom_sede',
            'config_sedes.url_oviyam', 'config_sedes.tap_oviyam', 'config_sedes.plantilla_rx',
        )
            ->join('estudios_productos', 'estudios_productos.estudio_id', '=', 'estudios.id')
            ->join('pacientes', 'estudios.paciente_id', '=', 'pacientes.id')
            ->join('config_sedes', 'estudios.sede_id', '=', 'config_sedes.id')
            ->join('users', 'users.id', '=', 'estudios.medico_id')
            ->whereNotNull('estudios_productos.transcriptor_id')
            ->where('estudios_productos.activo', '=', 1);

        if (! empty($filters['bus_num_docu'])) {
            $query->where('pacientes.num_docu', '=', $filters['bus_num_docu']);
        }

        if (! empty($filters['bus_nom'])) {
            $query->where('pacientes.nombres', 'like', "%{$filters['bus_nom']}%");
        }

        if (! empty($filters['bus_fech_ini']) && ! empty($filters['bus_fecha_fin'])) {
            $inicio = Carbon::parse($filters['bus_fech_ini'])->startOfDay();
            $fin = Carbon::parse($filters['bus_fecha_fin'])->endOfDay();
            $query->whereBetween('estudios.fec_estudio', [$inicio, $fin]);
        }

        $registros = $query->orderByDesc('estudios_productos.fechor_trascrito')
            ->limit(1000)
            ->get();

        return $this->success($registros);
    }

    /**
     * Envía notificación por email con el reporte PDF del estudio y descarga imágenes DICOM
     *
     * @param  object  $estudio  Objeto con datos del estudio incluyendo email
     * @param  string  $archivoReporte  Nombre del archivo PDF de reporte
     *
     * @returns array Respuesta de confirmación del envío
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function notificarEmail($estudio, string $archivoReporte): array
    {
        $reportePath = storage_path('app/reporte_lecturas/'.$archivoReporte);
        if (! file_exists($reportePath)) {
            return $this->notFound('No se encontró el reporte PDF para enviar por correo.');
        }

        if (! empty($estudio->email)) {
            $imagenes = self::descargaImagenesDicom($estudio->sede_id, $estudio->study_iuid);
            if (! $imagenes['success']) {
                DicomHelper::cleanupTempImages("img_dicom/{$estudio->study_iuid}");

                return $imagenes;
            }
            $mailable = new NotificacionDeLectura($estudio, $archivoReporte, $estudio->study_iuid);
            Mail::to($estudio->email)->send($mailable);
        }

        if (! empty($estudio->email_reportar)) {
            $mailable = new ReportarLectura($estudio, $archivoReporte);
            Mail::to($estudio->email_reportar)->send($mailable);
        }

        @unlink($reportePath);

        DicomHelper::cleanupTempImages("img_dicom/{$estudio->study_iuid}");

        return $this->success(null, 'La notificación se generó correctamente.');
    }

    /**
     * Envía el reporte del estudio al portal de pacientes vía API con firma HMAC
     *
     * @param  object  $estudio  Objeto con datos del estudio, paciente y sede
     * @param  bool  $eliminarReporte  Eliminar el PDF al terminar, salvo si también se enviará por correo
     *
     * @returns array Respuesta de confirmación del envío al portal
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function enviarPortalPacientes($estudio, bool $eliminarReporte = true): array
    {
        $nombrePaciente = str_replace(['^^^', ' ^', '^'], ['', '', ' '], $estudio->nom_pacien ?? '');
        $nomArchivoReporte = ($estudio->estudio_producto_id ?? '0').'-'.($estudio->num_docu ?? '0').'-'.$nombrePaciente.'.pdf';

        $urlApiReportes = rtrim(config('app.URL_API_REPORTES'), '/').'/api/almacenarLectura';
        $secret = config('app.API_HMAC_SECRET', '');
        $ts = time();

        $payload = [
            'num_docu' => $estudio->num_docu ?? '',
            'name' => $estudio->nom_pacien ?? '',
            'fec_naci' => $estudio->fec_naci ?? '',
            'nom_produc' => $estudio->nom_produc ?? '',
            'fechor_lectura' => $estudio->fechor_lectura ?? '',
            'nom_sede' => $estudio->nom_sede ?? '',
            'url_oviyam' => $estudio->url_oviyam ?? '',
            'study_iuid' => $estudio->study_iuid ?? '',
            'tap_oviyam' => $estudio->tap_oviyam ?? '',
        ];

        $reportePath = storage_path('app/reporte_lecturas/'.$nomArchivoReporte);
        if (! file_exists($reportePath)) {
            return $this->notFound('No se encontró el reporte PDF para enviar al portal.');
        }

        $fileBytes = file_get_contents($reportePath);
        $method = 'POST';
        $path = parse_url($urlApiReportes, PHP_URL_PATH) ?: '/api/almacenarLectura';

        ksort($payload);
        $payloadCanonical = http_build_query($payload, '', '&', PHP_QUERY_RFC3986);
        $payloadSha = hash('sha256', $payloadCanonical);
        $fileSha = hash('sha256', $fileBytes ?: '');
        $stringToSign = implode("\n", [$method, $path, (string) $ts, $payloadSha, $fileSha]);
        $signature = base64_encode(hash_hmac('sha256', $stringToSign, $secret, true));

        try {
            $response = Http::withoutVerifying()
                ->acceptJson()
                ->withHeaders([
                    'X-Timestamp' => (string) $ts,
                    'X-Signature' => $signature,
                ])
                ->timeout(60)
                ->attach('file_reporte', $fileBytes, $nomArchivoReporte)
                ->post($urlApiReportes, $payload);

            if ($response->successful()) {
                return $this->success([
                    'reportePath' => $nomArchivoReporte,
                ], 'El estudio se ha enviado al portal de pacientes correctamente.');
            }

            $detalleError = $response->json('message') ?: ('HTTP '.$response->status().' - '.$response->body());

            return $this->error(
                'Error al enviar el reporte al portal de pacientes: '.$detalleError,
                $response->status() ?: 400
            );
        } catch (\Exception $e) {
            return $this->error('Error al enviar el reporte al portal de pacientes: '.$e->getMessage(), 400);
        } finally {
            try {
                if ($eliminarReporte) {
                    @unlink($reportePath);
                }
            } catch (\Throwable $e) {
                // Reporte ya eliminado o inaccesible
            }
        }
    }

    /**
     * Descarga imágenes DICOM de un estudio desde el servidor PACS de la sede
     *
     * @param  int  $sedeId  ID de la sede con configuración PACS
     * @param  string  $study_iuid  UID del estudio DICOM
     *
     * @returns array Respuesta con el resultado de la descarga de imágenes
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public static function descargaImagenesDicom($sedeId, $study_iuid): array
    {
        $result = DicomHelper::downloadStudyImages(
            $sedeId,
            $study_iuid,
            'image/jpeg',
            "img_dicom/{$study_iuid}",
            20
        );

        if (isset($result['error'])) {
            return (new self)->error($result['error'], 404);
        }

        if ($result['success'] === 0) {
            return (new self)->error('No se encontraron imágenes para el estudio especificado', 404);
        }

        if ($result['failed'] > 0) {
            return (new self)->error('Error al descargar algunas imágenes', 500);
        }

        return (new self)->success(null, 'Todas las imágenes se han descargado y guardado correctamente');
    }

    /**
     * Elimina un archivo de reporte PDF del sistema
     *
     * @param  string  $reportePath  Ruta completa del archivo a eliminar
     *
     * @returns void
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function eliminarReporte($reportePath): void
    {
        @unlink($reportePath);
    }
}
