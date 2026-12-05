<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReportarLectura extends Mailable
{
    use Queueable, SerializesModels;

    protected $estudio;

    protected $nomArchivoReporte;

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct($estudio, $nomArchivoReporte)
    {
        $this->estudio = $estudio;
        $this->nomArchivoReporte = $nomArchivoReporte;
    }

    /**
     * Get the message envelope.
     *
     * @return Envelope
     */
    public function envelope()
    {
        return new Envelope(
            subject: 'Notificación: Reporte de lectura de imagen diagnostica',
            metadata: [
                'num_docu' => $this->estudio->num_docu,
                'nombres' => $this->estudio->nom_pacien,
                'fec_estudio' => $this->estudio->fec_estudio,
            ],
        );
    }

    /**
     * Get the message content definition.
     *
     * @return Content
     */
    public function content()
    {
        return new Content(
            view: 'modulos.notificaciones-email.reportar-lectura',
            with: ['reporteLectura' => $this->estudio]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array
     */
    public function attachments()
    {
        return [storage_path('app/reporte_lecturas/'.$this->nomArchivoReporte)];
    }
}
