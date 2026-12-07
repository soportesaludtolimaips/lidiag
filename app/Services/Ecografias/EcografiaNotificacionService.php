<?php

namespace App\Services\Ecografias;

use App\Mail\NotificacionDeLecturaEcografia;
use App\Models\Ecografias\Ecografia;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\General\Paciente;
use App\Models\Worklist\WorklistOrden;
use App\Services\BaseService;
use App\Services\Estudios\EstudioNotificacionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class EcografiaNotificacionService extends BaseService
{
    /**
     * Inyecta el servicio de generación de reportes PDF para ecografías.
     *
     * @param  PlantillaEcografiaService  $plantillaEcografiaService  Servicio generador de plantillas y PDF ecográficos.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function __construct(
        private readonly PlantillaEcografiaService $plantillaEcografiaService,
    ) {}

    /**
     * Lista las ecografías en estado LEIDO disponibles para imprimir, notificar por correo o enviar al portal de pacientes.
     *
     * Flujo del proceso:
     * 1. Consulta ecografías activas con producto en estado LEIDO uniendo paciente, producto, sede, médico y EPS.
     * 2. Aplica los filtros opcionales por sede, documento/atención, nombre del paciente y rango de fechas.
     * 3. Adjunta el último `study_iuid` de Worklist por cada `ecografia_producto_id` sin duplicar filas.
     * 4. Normaliza nombre completo, edad calculada y fecha del estudio para consumo de DataTable y reportes.
     *
     * @param  array<string, mixed>  $filters  Filtros validados de búsqueda.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function listarEcografias(array $filters = []): array
    {
        $query = Ecografia::query()
            ->select([
                "ecografias.id as ecografia_id",
                "ecografias.atencion_id",
                "ecografias.sede_id",
                DB::raw("COALESCE(ep.medico_id, ecografias.medico_id) as medico_id"),
                "ecografias.paciente_id",
                "ecografias.contrato",
                "ecografias.plan",
                "ecografias.quien_ordena",
                "ecografias.ubicacion",
                "ecografias.cama",
                "ecografias.created_at",
                "ep.id as ecografia_producto_id",
                "ep.producto_id",
                "ep.lectura",
                "ep.opinion",
                "ep.fechor_lectura",
                "ep.estado as estado_producto",
                "p.cod_cups",
                "p.nom_produc",
                "pac.num_docu",
                "pac.nombres",
                "pac.seg_nom",
                "pac.pri_ape",
                "pac.seg_ape",
                "pac.direccion",
                "pac.direccion as dir",
                "pac.tel",
                "pac.cel",
                "pac.email",
                "pac.sexo",
                "pac.fec_naci",
                "s.nom_sede",
                "s.url_oviyam",
                "s.tap_oviyam",
                "med.name as medico_nombre",
                "adm.nom_admin_salud as admin_salud",
            ])
            ->join("ecografias_productos as ep", "ep.ecografia_id", "=", "ecografias.id")
            ->join("config_productos as p", "p.id", "=", "ep.producto_id")
            ->join("pacientes as pac", "pac.id", "=", "ecografias.paciente_id")
            ->join("config_sedes as s", "s.id", "=", "ecografias.sede_id")
            ->leftJoin("users as med", "med.id", "=", DB::raw("COALESCE(ep.medico_id, ecografias.medico_id)"))
            ->leftJoin("config_admin_salud as adm", "adm.id", "=", "ecografias.admin_salud_id")
            ->where("ecografias.estado", "=", "LEIDO")
            ->where("ep.estado", "=", "LEIDO")
            ->whereNull("ecografias.deleted_at")
            ->whereNull("ep.deleted_at");

        if (! empty($filters["sede_id"])) {
            $query->where("ecografias.sede_id", "=", (int) $filters["sede_id"]);
        }

        if (! empty($filters["bus_num_docu"])) {
            $doc = trim((string) $filters["bus_num_docu"]);
            $query->where(function ($q) use ($doc) {
                $q->where("pac.num_docu", "like", "%{$doc}%")
                    ->orWhere("ecografias.atencion_id", "like", "%{$doc}%");
            });
        }

        if (! empty($filters["bus_nom"])) {
            $nom = trim((string) $filters["bus_nom"]);
            $query->whereRaw(
                "CONCAT_WS(' ', COALESCE(pac.nombres, ''), COALESCE(pac.seg_nom, ''), COALESCE(pac.pri_ape, ''), COALESCE(pac.seg_ape, '')) LIKE ?",
                ["%{$nom}%"]
            );
        }

        if (! empty($filters["bus_fech_ini"]) && ! empty($filters["bus_fecha_fin"])) {
            $query->whereBetween(
                DB::raw("COALESCE(ep.fechor_lectura, ecografias.created_at)"),
                [
                    $filters["bus_fech_ini"]." 00:00:00",
                    $filters["bus_fecha_fin"]." 23:59:59",
                ]
            );
        }

        $items = $query
            ->orderByDesc(DB::raw("COALESCE(ep.fechor_lectura, ecografias.created_at)"))
            ->orderByDesc("ecografias.id")
            ->get();

        $ecografiaProductoIds = $items->pluck("ecografia_producto_id")->filter()->all();
        $ordenesWorklist = [];

        if (! empty($ecografiaProductoIds)) {
            $ordenesWorklist = WorklistOrden::query()
                ->whereIn("ecografia_producto_id", $ecografiaProductoIds)
                ->whereIn("estado", ["PENDIENTE", "ADQUIRIDO", "COMPLETADO"])
                ->orderByDesc("id")
                ->get()
                ->keyBy("ecografia_producto_id");
        }

        $items->transform(function ($item) use ($ordenesWorklist) {
            $orden = $ordenesWorklist[$item->ecografia_producto_id] ?? null;

            $partesNombre = array_filter([
                $item->nombres ?? "",
                $item->seg_nom ?? "",
                $item->pri_ape ?? "",
                $item->seg_ape ?? "",
            ], fn ($parte) => trim((string) $parte) !== "");

            $nombrePlano = trim((string) preg_replace("/\s+/", " ", str_replace("^", " ", implode(" ", $partesNombre))));
            $item->nom_pacien = $nombrePlano !== "" ? $nombrePlano : "Paciente";
            $item->fec_estudio = $item->fechor_lectura ?: $item->created_at;
            $item->study_iuid = $orden?->study_iuid;
            $item->accession_no = $orden?->accession_no;
            $item->tipo_estudio = "ECOGRAFIA";

            $edad = "";
            if (! empty($item->fec_naci)) {
                try {
                    $edad = (string) Carbon::parse($item->fec_naci)->age;
                } catch (\Throwable) {
                    $edad = "";
                }
            }
            $item->edad = $edad;

            return $item;
        });

        $agrupadas = $items->groupBy("ecografia_id")->map(function ($grupo) {
            $principal = clone $grupo->first();

            $productos = $grupo->map(function ($row) {
                return [
                    "ecografia_producto_id" => (int) $row->ecografia_producto_id,
                    "producto_id" => (int) $row->producto_id,
                    "cod_cups" => $row->cod_cups,
                    "nom_produc" => $row->nom_produc,
                    "study_iuid" => $row->study_iuid,
                    "accession_no" => $row->accession_no,
                ];
            })->values()->all();

            $conLectura = $grupo->first(fn ($r) => ! empty(trim(strip_tags((string) $r->lectura))));
            if ($conLectura) {
                $principal->lectura = $conLectura->lectura;
                $principal->opinion = $conLectura->opinion;
                $principal->fechor_lectura = $conLectura->fechor_lectura;
                $principal->fec_estudio = $conLectura->fec_estudio;
            }

            $conDicom = $grupo->first(fn ($r) => ! empty($r->study_iuid));
            if ($conDicom) {
                $principal->study_iuid = $conDicom->study_iuid;
                $principal->accession_no = $conDicom->accession_no;
            }

            $principal->productos = $productos;
            $principal->total_productos = count($productos);
            $principal->nom_produc = $grupo->pluck("nom_produc")->filter()->unique()->implode(" / ");
            $principal->cod_cups = $grupo->pluck("cod_cups")->filter()->unique()->implode(" / ");

            return $principal;
        })->values();

        return $this->success($agrupadas);
    }

    /**
     * Genera el reporte PDF de la ecografía, intenta sincronizarlo al portal y envía la notificación por correo al paciente.
     *
     * Flujo del proceso:
     * 1. Valida que la ecografía y su producto existan y estén en estado LEIDO.
     * 2. Genera el archivo PDF temporal usando `PlantillaEcografiaService`.
     * 3. Actualiza el correo del paciente si se solicitó o estaba vacío.
     * 4. Sincroniza el PDF al portal de pacientes mediante firma HMAC cuando está configurado.
     * 5. Descarga imágenes DICOM si existe `study_iuid`, envía el correo con adjuntos y limpia archivos temporales.
     *
     * @param  array<string, mixed>  $data  Datos validados para generar reporte y enviar correo.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function notificarEmail(array $data): array
    {
        $generado = $this->generarPdfTemporal($data);
        if (! $generado["ok"]) {
            return $generado["response"];
        }

        $reportePath = $generado["path"];
        $nomArchivoReporte = $generado["filename"];
        $ecografia = $generado["ecografia"];
        $studyIuid = ! empty($data["study_iuid"]) ? (string) $data["study_iuid"] : null;

        try {
            $actualizarEmail = (bool) ($data["actualizar_email"] ?? false);
            $paciente = Paciente::find($ecografia->paciente_id);
            if ($paciente && ($actualizarEmail || empty($paciente->email))) {
                $paciente->update(["email" => trim((string) $data["email_paciente"])]);
            }

            if (! empty(config("app.URL_API_REPORTES"))) {
                $portalRes = $this->transferirPdfAPortal($data, $reportePath, $nomArchivoReporte);
                if (($portalRes["status"] ?? 500) >= 400) {
                    Log::warning("No se pudo sincronizar ecografía con el portal durante envío de email.", [
                        "ecografia_id" => $ecografia->id,
                        "status" => $portalRes["status"] ?? null,
                        "message" => $portalRes["message"] ?? null,
                    ]);
                }
            }

            if (! empty($studyIuid)) {
                try {
                    EstudioNotificacionService::descargaImagenesDicom((int) $data["sede_id"], $studyIuid);
                } catch (\Throwable $e) {
                    Log::warning("No se pudieron descargar imágenes DICOM para ecografía.", [
                        "ecografia_id" => $ecografia->id,
                        "study_iuid" => $studyIuid,
                        "error" => $e->getMessage(),
                    ]);
                }
            }

            $mailEstudio = (object) [
                "num_docu" => (string) ($data["num_docu"] ?? ""),
                "nom_pacien" => (string) ($data["nom_pacien"] ?? ""),
                "nom_produc" => (string) ($data["nom_produc"] ?? ""),
                "study_desc" => (string) ($data["tipo_estudio"] ?? "ECOGRAFIA"),
                "fec_estudio" => (string) ($data["fec_estudio"] ?? $data["fechor_lectura"] ?? ""),
                "nom_sede" => (string) ($data["nom_sede"] ?? ""),
            ];

            Mail::to(trim((string) $data["email_paciente"]))
                ->send(new NotificacionDeLecturaEcografia($mailEstudio, $nomArchivoReporte, $studyIuid));

            return $this->success(null, "Notificación enviada por correo electrónico correctamente.");
        } catch (\Throwable $e) {
            Log::error("Error al notificar ecografía por correo electrónico.", [
                "ecografia_id" => $ecografia->id,
                "error" => $e->getMessage(),
            ]);

            return $this->error("No fue posible enviar la notificación por correo: ".$e->getMessage(), 500);
        } finally {
            @unlink($reportePath);
            if (! empty($studyIuid)) {
                Storage::deleteDirectory("img_dicom/".$studyIuid);
            }
        }
    }

    /**
     * Genera el reporte PDF de la ecografía y lo transfiere directamente al portal de pacientes mediante HMAC.
     *
     * Flujo del proceso:
     * 1. Valida que la ecografía y su producto existan y estén en estado LEIDO.
     * 2. Genera el PDF temporal usando `PlantillaEcografiaService`.
     * 3. Transfiere el PDF y metadatos firmados con `X-Timestamp` y `X-Signature` hacia `/api/almacenarLectura`.
     * 4. Elimina el PDF temporal al finalizar.
     *
     * @param  array<string, mixed>  $data  Datos validados de la ecografía para reporte y portal.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function enviarPortalPacientes(array $data): array
    {
        if (empty(config("app.URL_API_REPORTES"))) {
            return $this->error("La URL del portal de pacientes (URL_API_REPORTES) no está configurada.", 500);
        }

        $generado = $this->generarPdfTemporal($data);
        if (! $generado["ok"]) {
            return $generado["response"];
        }

        $reportePath = $generado["path"];
        $nomArchivoReporte = $generado["filename"];

        try {
            return $this->transferirPdfAPortal($data, $reportePath, $nomArchivoReporte);
        } finally {
            @unlink($reportePath);
        }
    }

    /**
     * Valida el estado de la ecografía y genera el reporte PDF temporal en `storage/app/reporte_lecturas_ecografias`.
     *
     * @param  array<string, mixed>  $data  Parámetros de entrada recibidos desde el controlador.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    private function generarPdfTemporal(array $data): array
    {
        $ecografia = Ecografia::find((int) $data["ecografia_id"]);
        $producto = EcografiaProducto::query()
            ->where("id", (int) $data["ecografia_producto_id"])
            ->where("ecografia_id", (int) $data["ecografia_id"])
            ->first();

        if (! $ecografia || ! $producto) {
            return [
                "ok" => false,
                "response" => $this->notFound("No se encontró la ecografía o el procedimiento asociado."),
            ];
        }

        if ($ecografia->estado !== "LEIDO" || $producto->estado !== "LEIDO") {
            return [
                "ok" => false,
                "response" => $this->error("Solo es posible notificar o enviar al portal ecografías en estado LEIDO.", 422),
            ];
        }

        $payloadReporte = array_merge($data, [
            "ecografia_id" => $ecografia->id,
            "sede_id" => (int) ($data["sede_id"] ?? $ecografia->sede_id),
            "medico_id" => (int) ($data["medico_id"] ?? $producto->medico_id ?? $ecografia->medico_id ?? auth()->id()),
            "lectura" => $data["lectura"] ?? $producto->lectura ?? "",
            "opinion" => $data["opinion"] ?? $producto->opinion ?? "",
            "fechor_lectura" => $data["fechor_lectura"] ?? $producto->fechor_lectura,
            "fec_estudio" => $data["fec_estudio"] ?? $producto->fechor_lectura ?? $ecografia->created_at,
        ]);

        $reporteResult = $this->plantillaEcografiaService->editWord($payloadReporte);
        $plantillaUrl = $reporteResult["data"]["plantilla"] ?? $reporteResult["plantilla"] ?? null;

        if (($reporteResult["status"] ?? 500) !== 200 || empty($plantillaUrl)) {
            return [
                "ok" => false,
                "response" => $this->error(
                    $reporteResult["message"] ?? "No fue posible generar el reporte PDF de la ecografía.",
                    $reporteResult["status"] ?? 500
                ),
            ];
        }

        $nomArchivoReporte = basename((string) parse_url((string) $plantillaUrl, PHP_URL_PATH));
        $reportePath = storage_path("app/reporte_lecturas_ecografias/".$nomArchivoReporte);

        if ($nomArchivoReporte === "" || ! file_exists($reportePath)) {
            return [
                "ok" => false,
                "response" => $this->notFound("No se encontró el archivo PDF generado de la ecografía."),
            ];
        }

        return [
            "ok" => true,
            "ecografia" => $ecografia,
            "producto" => $producto,
            "path" => $reportePath,
            "filename" => $nomArchivoReporte,
        ];
    }

    /**
     * Ejecuta el envío HTTP firmado con HMAC SHA-256 hacia el endpoint `/api/almacenarLectura` del portal de pacientes.
     *
     * @param  array<string, mixed>  $data  Metadatos de la ecografía y paciente.
     * @param  string  $reportePath  Ruta absoluta del archivo PDF en disco.
     * @param  string  $nomArchivoReporte  Nombre base del archivo PDF a adjuntar.
     * @return array<string, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    private function transferirPdfAPortal(array $data, string $reportePath, string $nomArchivoReporte): array
    {
        $urlApiReportes = rtrim((string) config("app.URL_API_REPORTES"), "/")."/api/almacenarLectura";
        $secret = (string) config("app.API_HMAC_SECRET", "");
        $ts = time();

        $payload = [
            "num_docu" => (string) ($data["num_docu"] ?? ""),
            "name" => (string) ($data["nom_pacien"] ?? ""),
            "fec_naci" => (string) ($data["fec_naci"] ?? ""),
            "nom_produc" => (string) ($data["nom_produc"] ?? ""),
            "fechor_lectura" => (string) ($data["fechor_lectura"] ?? $data["fec_estudio"] ?? ""),
            "nom_sede" => (string) ($data["nom_sede"] ?? ""),
            "url_oviyam" => (string) ($data["url_oviyam"] ?? ""),
            "study_iuid" => (string) ($data["study_iuid"] ?? ""),
            "tap_oviyam" => (string) ($data["tap_oviyam"] ?? ""),
        ];

        $fileBytes = file_get_contents($reportePath);
        if ($fileBytes === false) {
            return $this->error("No fue posible leer el reporte PDF generado para el portal.", 500);
        }

        $path = parse_url($urlApiReportes, PHP_URL_PATH) ?: "/api/almacenarLectura";
        ksort($payload);
        $payloadCanonical = http_build_query($payload, "", "&", PHP_QUERY_RFC3986);
        $payloadSha = hash("sha256", $payloadCanonical);
        $fileSha = hash("sha256", $fileBytes);
        $stringToSign = implode("\n", ["POST", $path, (string) $ts, $payloadSha, $fileSha]);
        $signature = base64_encode(hash_hmac("sha256", $stringToSign, $secret, true));

        try {
            $response = Http::withoutVerifying()
                ->acceptJson()
                ->withHeaders([
                    "X-Timestamp" => (string) $ts,
                    "X-Signature" => $signature,
                ])
                ->timeout(60)
                ->attach("file_reporte", $fileBytes, $nomArchivoReporte)
                ->post($urlApiReportes, $payload);

            if ($response->successful()) {
                return $this->success($response->json(), "Lectura enviada al portal de pacientes correctamente.");
            }

            $message = $response->json("message") ?? "El portal de pacientes rechazó la solicitud (HTTP {$response->status()}).";

            return $this->error($message, $response->status() ?: 502);
        } catch (\Throwable $e) {
            Log::error("Error de comunicación enviando ecografía al portal de pacientes.", [
                "url" => $urlApiReportes,
                "error" => $e->getMessage(),
            ]);

            return $this->error("Error de comunicación con el portal de pacientes: ".$e->getMessage(), 502);
        }
    }
}
