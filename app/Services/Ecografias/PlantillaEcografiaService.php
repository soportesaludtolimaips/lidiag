<?php

namespace App\Services\Ecografias;

use App\Helpers\HtmlToPhpWordHelper;
use App\Helpers\PdfConverterHelper;
use App\Models\Configuracion\ConfigSede;
use App\Models\Ecografias\Ecografia;
use App\Models\Ecografias\EcografiaProducto;
use App\Models\User;
use App\Models\Worklist\WorklistOrden;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\TemplateProcessor;

class PlantillaEcografiaService extends BaseService
{
    /**
     * Genera un reporte de ecografía en formato Word/PDF utilizando la plantilla obligatoria
     * configurada en la sede hospitalaria correspondiente, y convirtiéndolo a PDF.
     *
     * @param  array  $data  Datos necesarios para generar el reporte de ecografía, incluyendo información del médico, paciente, sede y estudio.
     *
     * @returns array Arreglo con el resultado de la operación, incluyendo el estado, mensaje y la URL del archivo generado.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-18
     */
    public function editWord(array $data): array
    {
        $sede = ConfigSede::find($data['sede_id'] ?? null);
        if (! $sede || empty($sede->plantilla_ecografia)) {
            return $this->error(
                'La plantilla de ecografías para la sede '.($sede->nom_sede ?? 'N/A').' no está configurada.',
                402
            );
        }

        $plantillaArchivo = $sede->plantilla_ecografia;
        $templatePath = str_starts_with($plantillaArchivo, 'plantillas_lecturas/')
            ? storage_path('app/'.$plantillaArchivo)
            : storage_path('app/plantillas_lecturas/'.$plantillaArchivo);

        if (! file_exists($templatePath)) {
            return $this->error(
                "Archivo de plantilla de ecografías no encontrado en disco ({$plantillaArchivo}).",
                404
            );
        }

        $medicoId = $data['medico_id'] ?? null;
        $ecografiaBd = null;
        if (! empty($data['ecografia_id'])) {
            $ecografiaBd = Ecografia::find($data['ecografia_id']);
            if ($ecografiaBd && ! empty($ecografiaBd->medico_id)) {
                $medicoId = $ecografiaBd->medico_id;
            } else {
                $prodMedicoId = EcografiaProducto::where('ecografia_id', $data['ecografia_id'])
                    ->whereNotNull('medico_id')
                    ->value('medico_id');
                if ($prodMedicoId) {
                    $medicoId = $prodMedicoId;
                }
            }
        }

        $medico = User::find($medicoId);
        if (! $medico) {
            return $this->notFound('Médico no encontrado.');
        }

        $data['nombres_medico'] = $medico->name;
        $data['reg_medico'] = $medico->reg_med;
        $data['num_docu_medico'] = $medico->num_docu;
        $data['firma_medico'] = $medico->firma;

        if (! empty($data['fehor_lectura']) && empty($data['fechor_lectura'])) {
            $data['fechor_lectura'] = $data['fehor_lectura'];
        }
        if (! empty($data['fehor_trascrito']) && empty($data['fechor_trascrito'])) {
            $data['fechor_trascrito'] = $data['fehor_trascrito'];
        }

        // Si ubicación, cama, lectura u opinión no vinieron en el request, rescatarlas defensivamente de la ecografía en BD
        if (! empty($data['ecografia_id'])) {
            $ecografiaBd = $ecografiaBd ?? Ecografia::find($data['ecografia_id']);
            if ($ecografiaBd) {
                $data['ubicacion'] = ! empty($data['ubicacion']) ? $data['ubicacion'] : $ecografiaBd->ubicacion;
                $data['cama'] = ! empty($data['cama']) ? $data['cama'] : $ecografiaBd->cama;
                $data['quien_ordena'] = ! empty($data['quien_ordena']) ? $data['quien_ordena'] : $ecografiaBd->quien_ordena;
                if (empty($data['opinion']) && ! empty($ecografiaBd->opinion)) {
                    $data['opinion'] = $ecografiaBd->opinion;
                }
            }

            $prodQuery = EcografiaProducto::where('ecografia_id', $data['ecografia_id']);
            $epProd = null;
            if (! empty($data['cod_cups'])) {
                $epProd = (clone $prodQuery)->whereHas('productos', function ($q) use ($data) {
                    $q->where('cod_cups', trim((string) $data['cod_cups']));
                })->first();
            }
            if (! $epProd) {
                $epProd = (clone $prodQuery)->whereNotNull('lectura')->where('lectura', '!=', '')->first() ?? $prodQuery->first();
            }
            if ($epProd) {
                if (empty($data['lectura']) && ! empty($epProd->lectura)) {
                    $data['lectura'] = $epProd->lectura;
                }
                if (empty($data['opinion']) && ! empty($epProd->opinion)) {
                    $data['opinion'] = $epProd->opinion;
                }
                if (empty($data['fechor_lectura']) && ! empty($epProd->fechor_lectura)) {
                    $data['fechor_lectura'] = $epProd->fechor_lectura;
                }
            }

            // Resolver fecha y hora real de realización del estudio ecográfico:
            // Prioridad: fecha/hora de lectura -> adquisición DICOM en Worklist -> admisión en ecografías -> payload solo si ya tiene hora
            $adquiridoAt = WorklistOrden::where('ecografia_id', $data['ecografia_id'])
                ->whereNotNull('adquirido_at')
                ->value('adquirido_at');

            if (! empty($data['fechor_lectura'])) {
                $data['fec_estudio'] = $data['fechor_lectura'];
            } elseif (! empty($adquiridoAt)) {
                $data['fec_estudio'] = $adquiridoAt;
            } elseif ($ecografiaBd && ! empty($ecografiaBd->created_at)) {
                $data['fec_estudio'] = $ecografiaBd->created_at;
            }

            if (empty($data['nom_produc'])) {
                $primerProd = EcografiaProducto::where('ecografia_id', $data['ecografia_id'])
                    ->with('productos')
                    ->first();
                if ($primerProd?->productos?->nom_produc) {
                    $data['nom_produc'] = $primerProd->productos->nom_produc;
                }
            }
        }

        $nombrePaciente = str_replace(['^^^', ' ^', '^'], ['', '', ' '], $data['nom_pacien'] ?? '');

        if ((empty(trim($nombrePaciente)) || trim($nombrePaciente) === 'Paciente') && ! empty($data['ecografia_id'])) {
            $ecografiaBd = $ecografiaBd ?? Ecografia::find($data['ecografia_id']);
            if ($ecografiaBd && $ecografiaBd->paciente) {
                $p = $ecografiaBd->paciente;
                $nom = trim((string) $p->nombres);
                $ap1 = trim((string) $p->pri_ape);
                if ($nom !== '' && $ap1 !== '' && str_contains($nom, ' ') && preg_match('/(?:^|\s)'.preg_quote($ap1, '/').'(?:\s|$)/iu', $nom)) {
                    $nombrePaciente = $nom;
                } else {
                    $nombrePaciente = trim("{$p->nombres} {$p->seg_nom} {$p->pri_ape} {$p->seg_ape}");
                }
            }
        }
        $nombrePaciente = preg_replace('/\s+/', ' ', trim($nombrePaciente));

        $rawName = 'ECOGRAFIA-'.($data['tipo_estudio'] ?? 'ECO').'-'.($data['num_docu'] ?? 'SIN_DOC').'-'.$nombrePaciente;
        $nomArchivo = Str::of($rawName)->replaceMatches('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|\\s]+/', '-')->limit(150, '')->toString();

        $outputDir = storage_path('app/reporte_lecturas_ecografias');
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        $outputPath = $outputDir.'/'.$nomArchivo.'.docx';

        Log::debug('editWord generating DOCX from sede plantilla', [
            'sede_id' => $sede->id,
            'nom_sede' => $sede->nom_sede,
            'plantilla_ecografia' => $plantillaArchivo,
            'nomArchivo' => $nomArchivo,
            'outputPath' => $outputPath,
            'rawName' => $rawName,
            'nombrePaciente' => $nombrePaciente,
        ]);

        try {
            $this->fillTemplateWithHtml($templatePath, $data, $nombrePaciente, $outputPath);
        } catch (\Throwable $e) {
            Log::error('Error generando DOCX: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);

            return $this->error('Error generando plantilla DOCX: '.$e->getMessage(), 400);
        }

        Log::debug('DOCX created', [
            'outputPath' => $outputPath,
            'exists' => file_exists($outputPath),
            'size' => file_exists($outputPath) ? filesize($outputPath) : 0,
        ]);

        $plantillaPdf = $this->convertDocxToPdf($nomArchivo);

        if ($plantillaPdf) {
            @unlink($outputPath);

            return $this->success([
                'message' => 'Plantilla creada correctamente',
                'plantilla' => url('/files/reporte_lecturas_ecografias/'.$nomArchivo.'.pdf'),
            ]);
        }

        @unlink($outputPath);

        return $this->error('No fue posible convertir la plantilla a PDF', 400);
    }

    /**
     * Llena la plantilla de Word con los datos proporcionados y genera un archivo DOCX.
     *
     * @param  string  $templatePath  - La ruta de la plantilla de Word.
     * @param  array  $data  - Los datos necesarios para llenar la plantilla.
     * @param  string  $nombrePaciente  - El nombre del paciente.
     * @param  string  $outputPath  - La ruta donde se guardará el archivo DOCX generado.
     *
     * @throws \Exception - Si ocurre algún error durante el llenado de la plantilla.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2024-06-10
     */
    private function fillTemplateWithHtml(string $templatePath, array $data, string $nombrePaciente, string $outputPath): void
    {
        $templateProcessor = new TemplateProcessor($templatePath);

        $fecEstudio = ! empty($data['fec_estudio']) ? Carbon::parse($data['fec_estudio'])->format('d/m/Y H:i') : '';
        $fecLectura = ! empty($data['fechor_lectura']) ? Carbon::parse($data['fechor_lectura'])->format('d/m/Y H:i') : '';
        $fecTrascrito = ! empty($data['fechor_trascrito']) ? Carbon::parse($data['fechor_trascrito'])->format('d/m/Y H:i') : $fecLectura;
        $fecImpresion = Carbon::now()->format('d/m/Y H:i');

        $productosEcografia = EcografiaProducto::where('ecografia_id', $data['ecografia_id'] ?? null)
            ->where('estado', '!=', 'ANULADO')
            ->with('productos')
            ->orderBy('id')
            ->get();
        $productosLista = $productosEcografia->map(function ($item) {
            $cod = trim((string) ($item->productos?->cod_cups ?? ''));
            $nom = trim((string) ($item->productos?->nom_produc ?? ''));
            if ($cod !== '' && $nom !== '') {
                return "* {$cod} - {$nom}";
            }

            return $nom !== '' ? "* {$nom}" : '';
        })->filter()->implode("\n");

        $templateProcessor->setValue('nombre_paciente', $nombrePaciente);
        $templateProcessor->setValue('num_docu', $data['num_docu'] ?? '');
        $templateProcessor->setValue('fec_naci', $data['fec_naci'] ?? '');
        $templateProcessor->setValue('sexo', $data['sexo'] ?? '');
        $templateProcessor->setValue('edad', $data['edad'] ?? '');
        $templateProcessor->setValue('dir', $data['dir'] ?? '');
        $templateProcessor->setValue('tel', $data['tel'] ?? '');
        $templateProcessor->setValue('cel', $data['cel'] ?? '');
        $templateProcessor->setValue('fechor_estudio', $fecEstudio);
        $templateProcessor->setValue('fechor_lectura', $fecLectura);
        $templateProcessor->setValue('fechor_transcripcion', $fecTrascrito);
        $templateProcessor->setValue('fechor_transcipcion', $fecTrascrito);
        $templateProcessor->setValue('fecha_hora_transcripcion', $fecTrascrito);
        $templateProcessor->setValue(' fecha_hora_transcripcion', $fecTrascrito);
        $templateProcessor->setValue('fecha_hora_impresion', $fecImpresion);
        $templateProcessor->setValue('fechor_impresion', $fecImpresion);
        $templateProcessor->setValue('atencion', $data['atencion'] ?? '');
        $templateProcessor->setValue('cod_producto', $data['cod_cups'] ?? '');
        $templateProcessor->setValue('nom_producto', $data['nom_produc'] ?? '');
        $templateProcessor->setValue('nom_sede', $data['nom_sede'] ?? '');
        $templateProcessor->setValue('tipo_estudio', $data['tipo_estudio'] ?? '');
        $templateProcessor->setValue('productos', $productosLista);
        $templateProcessor->setValue('eps', $data['admin_salud'] ?? '');
        $templateProcessor->setValue('contrato', $data['contrato'] ?? '');
        $templateProcessor->setValue('ubicacion', $data['ubicacion'] ?? '');
        $templateProcessor->setValue('ubucacion', $data['ubicacion'] ?? '');
        $templateProcessor->setValue('cama', $data['cama'] ?? '');
        $templateProcessor->setValue('quien_ordena', $data['quien_ordena'] ?? '');
        $templateProcessor->setValue('nombres_medico', $data['nombres_medico']);
        $templateProcessor->setValue('reg_medico', $data['reg_medico']);
        $templateProcessor->setValue('num_docu_medico', $data['num_docu_medico']);

        // Transcriptor y Lector del estudio
        $quienTranscribio = $data['quien_transcribio'] ?? $data['transcriptor'] ?? '';
        if (empty($quienTranscribio) && ! empty($data['ecografia_id'])) {
            $ep = EcografiaProducto::where('ecografia_id', $data['ecografia_id'])
                ->whereNotNull('usua_regis_id')
                ->with('usuaRegis')
                ->first();
            $quienTranscribio = $ep?->usuaRegis?->name ?? '';
        }
        if (empty($quienTranscribio)) {
            $quienTranscribio = auth()->user()?->name ?? ($data['nombres_medico'] ?? '');
        }

        // Quien imprimió el reporte
        $quienImprimio = $data['quiebn_imprimio'] ?? $data['quien_imprimio'] ?? auth()->user()?->name ?? '';

        $templateProcessor->setValue('quien_transcribio', $quienTranscribio);
        $templateProcessor->setValue('transcriptor', $quienTranscribio);
        $templateProcessor->setValue('quiebn_imprimio', $quienImprimio);
        $templateProcessor->setValue('quien_imprimio', $quienImprimio);

        $lecturaStyle = ['size' => 10, 'name' => 'Arial'];
        $lecturaTextRun = new TextRun($lecturaStyle);
        HtmlToPhpWordHelper::addToTextRun($lecturaTextRun, $data['lectura'] ?? '', $lecturaStyle);
        $templateProcessor->setComplexValue('lectura', $lecturaTextRun);

        $opinionTextRun = new TextRun($lecturaStyle);
        HtmlToPhpWordHelper::addToTextRun($opinionTextRun, $data['opinion'] ?? '', $lecturaStyle);
        $templateProcessor->setComplexValue('opinion', $opinionTextRun);

        $firmaColocada = false;
        if (! empty($data['firma_medico'])) {
            $firmaPath = storage_path('app/'.$data['firma_medico']);
            if (file_exists($firmaPath)) {
                $templateProcessor->setImageValue('firma_medico', [
                    'path' => $firmaPath,
                    'width' => 100,
                    'height' => 100,
                    'ratio' => false,
                ]);
                $firmaColocada = true;
            }
        }

        if (! $firmaColocada) {
            $templateProcessor->setValue('firma_medico', '');
        }

        $templateProcessor->saveAs($outputPath);
    }

    /**
     * Convierte un archivo DOCX previamente generado a formato PDF utilizando el helper
     * de conversión, verificando la existencia del origen y eliminando el DOCX temporal.
     *
     * @param  string  $nomPlantilla  Nombre del archivo DOCX (sin extensión) que se desea convertir a PDF.
     *
     * @returns bool Retorna true si la conversión fue exitosa, false en caso contrario.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-07-14
     */
    public function convertDocxToPdf(string $nomPlantilla): bool
    {
        $inputPath = storage_path("app/reporte_lecturas_ecografias/{$nomPlantilla}.docx");
        $outputPath = storage_path("app/reporte_lecturas_ecografias/{$nomPlantilla}.pdf");

        if (! file_exists($inputPath)) {
            Log::error("Archivo DOCX no encontrado: {$inputPath}");

            return false;
        }

        $result = PdfConverterHelper::convert($inputPath, $outputPath);

        if (! $result) {
            return false;
        }

        @unlink($inputPath);

        return true;
    }
}
