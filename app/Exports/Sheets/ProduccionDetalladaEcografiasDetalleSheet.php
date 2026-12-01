<?php

namespace App\Exports\Sheets;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Hoja de Detalle de Producción de Ecografías.
 *
 * Flujo del proceso:
 * 1. Mapea cada registro de ecografía con datos del paciente, cita, CUPS, médico y diagnósticos.
 * 2. Limpia el contenido HTML de lecturas y opiniones médicas.
 * 3. Aplica estilos institucionales Salud Tolima Azul Clásico.
 *
 * @author Jhon Javer Lozano Arce
 *
 * @date 2026-11-04
 */
class ProduccionDetalladaEcografiasDetalleSheet implements FromCollection, WithColumnWidths, WithCustomStartCell, WithHeadings, WithMapping, WithStyles, WithTitle
{
    public function __construct(
        protected Collection $ecografias
    ) {}

    /**
     * Título de la pestaña.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function title(): string
    {
        return "Detalle Ecografías";
    }

    /**
     * Retorna la colección de ecografías.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function collection(): Collection
    {
        return $this->ecografias;
    }

    /**
     * Celda inicial.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function startCell(): string
    {
        return "A3";
    }

    /**
     * Encabezados de la tabla.
     *
     * @return array<int, string>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function headings(): array
    {
        return [
            "ID",
            "Fecha Cita",
            "Fecha Registro",
            "Fecha Lectura",
            "Atención",
            "N° Factura / Orden SAHI",
            "Quien Registró",
            "Médico",
            "Documento Paciente",
            "Nombre Paciente",
            "Sexo",
            "Edad",
            "Código CUPS",
            "Nombre Producto",
            "Valor Producto",
            "EPS",
            "Contrato",
            "Plan",
            "Quien Ordena",
            "Ubicación",
            "Cama",
            "Lectura",
            "Opinión",
        ];
    }

    /**
     * Mapeo de columnas.
     *
     * @param  mixed  $ecografia
     * @return array<int, mixed>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function map($ecografia): array
    {
        return [
            $ecografia->id ?? "N/A",
            $ecografia->fec_cita_sahi ?? "N/A",
            $ecografia->fec_regis_cita_sahi ?? "N/A",
            $ecografia->fechor_lectura ?? "N/A",
            $ecografia->atencion_id ?? "N/A",
            $ecografia->num_factura_sahi ?? "N/A",
            $ecografia->quien_registro ?? "N/A",
            $ecografia->medico ?? "N/A",
            $ecografia->documento_paciente ?? "N/A",
            $ecografia->nombre_paciente ?? "N/A",
            $ecografia->sexo_paciente ?? "N/A",
            $ecografia->edad_paciente ?? "N/A",
            $ecografia->cod_cups ?? "N/A",
            $ecografia->nom_produc ?? "N/A",
            (float) ($ecografia->valor_producto ?? 0),
            $ecografia->eps ?? "N/A",
            $ecografia->contrato ?? "N/A",
            $ecografia->plan ?? "N/A",
            $ecografia->quien_ordena ?? "N/A",
            $ecografia->ubicacion ?? "N/A",
            $ecografia->cama ?? "N/A",
            strip_tags((string) ($ecografia->lectura ?? "N/A")),
            strip_tags((string) ($ecografia->opinion ?? "N/A")),
        ];
    }

    /**
     * Anchos de columna.
     *
     * @return array<string, int>
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function columnWidths(): array
    {
        return [
            "A" => 10,
            "B" => 18,
            "C" => 18,
            "D" => 18,
            "E" => 12,
            "F" => 20,
            "G" => 20,
            "H" => 25,
            "I" => 20,
            "J" => 35,
            "K" => 13,
            "L" => 10,
            "M" => 12,
            "N" => 30,
            "O" => 18,
            "P" => 25,
            "Q" => 20,
            "R" => 20,
            "S" => 25,
            "T" => 25,
            "U" => 15,
            "V" => 40,
            "W" => 40,
        ];
    }

    /**
     * Estilos de la hoja de detalle.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-04
     */
    public function styles(Worksheet $sheet): array
    {
        // Encabezado personalizado
        $sheet->setCellValue("A1", "Salud Tolima - Reporte de Producción Ecografías");
        $sheet->mergeCells("A1:W1");
        $sheet->getStyle("A1")->applyFromArray([
            "font" => [
                "bold" => true,
                "color" => ["rgb" => "FFFFFF"],
                "size" => 14,
            ],
            "fill" => [
                "fillType" => Fill::FILL_SOLID,
                "startColor" => ["rgb" => "1A2274"],
            ],
            "alignment" => [
                "horizontal" => Alignment::HORIZONTAL_CENTER,
            ],
        ]);

        // Estilo para el encabezado de los datos (Fila 3)
        $sheet->getStyle("A3:W3")->applyFromArray([
            "font" => [
                "bold" => true,
                "color" => ["rgb" => "FFFFFF"],
            ],
            "fill" => [
                "fillType" => Fill::FILL_SOLID,
                "startColor" => ["rgb" => "1A2274"],
            ],
            "alignment" => [
                "horizontal" => Alignment::HORIZONTAL_CENTER,
            ],
        ]);

        // Bordes, alineación demográfica y formato financiero
        $highestRow = $sheet->getHighestRow();
        if ($highestRow >= 4) {
            $sheet->getStyle("A4:W{$highestRow}")->applyFromArray([
                "borders" => [
                    "allBorders" => [
                        "borderStyle" => Border::BORDER_THIN,
                        "color" => ["rgb" => "000000"],
                    ],
                ],
            ]);

            $sheet->getStyle("F4:F{$highestRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("K4:L{$highestRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->getStyle("O4:O{$highestRow}")
                ->getNumberFormat()
                ->setFormatCode("$#,##0.00");
            $sheet->getStyle("O4:O{$highestRow}")
                ->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        return [
            1 => ["font" => ["bold" => true]],
            3 => ["font" => ["bold" => true]],
        ];
    }
}
