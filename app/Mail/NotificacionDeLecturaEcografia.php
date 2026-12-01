<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class NotificacionDeLecturaEcografia extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * Inicializa el correo de notificación de lectura de ecografía con el reporte PDF y las imágenes asociadas.
     *
     * @param  object  $estudio  Datos resumidos de la ecografía y el paciente requeridos por la vista del correo.
     * @param  string  $nomArchivoReporte  Nombre del archivo PDF generado en storage/app/reporte_lecturas_ecografias.
     * @param  string|null  $study_iuid  Identificador DICOM del estudio cuando existe integración PACS.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function __construct(
        public object $estudio,
        public string $nomArchivoReporte,
        public ?string $study_iuid = null,
    ) {}

    /**
     * Construye el sobre del correo con el asunto personalizado del paciente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Notificacion de lectura de ecografia - ".$this->estudio->num_docu." ".$this->estudio->nom_pacien,
        );
    }

    /**
     * Define la plantilla Blade compartida para la notificación al paciente.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function content(): Content
    {
        return new Content(
            view: "modulos.notificaciones-email.notificacion-lectura",
        );
    }

    /**
     * Adjunta el PDF de lectura ecográfica y las imágenes DICOM descargadas si aplica.
     *
     * @return array<int, Attachment>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-01
     */
    public function attachments(): array
    {
        $attachments = [];
        $reportePath = storage_path("app/reporte_lecturas_ecografias/".$this->nomArchivoReporte);

        if (file_exists($reportePath)) {
            $attachments[] = Attachment::fromPath($reportePath)
                ->as($this->nomArchivoReporte)
                ->withMime("application/pdf");
        }

        if (! empty($this->study_iuid)) {
            foreach (Storage::files("img_dicom/".$this->study_iuid) as $archivo) {
                $attachments[] = Attachment::fromPath(storage_path("app/".$archivo));
            }
        }

        return $attachments;
    }
}
