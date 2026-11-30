<?php

namespace Database\Seeders\Configuracion;

use App\Models\Configuracion\ConfigRecomendacionProducto;
use Database\Seeders\ConfigRecomendacionProductoSeeder;
use Illuminate\Database\Seeder;

class ConfigWhatsappRxRecomendaciones extends Seeder
{
    /**
     * Run the database seeds.
     * Centralizado e integrado en ConfigRecomendacionProductoSeeder (fuente canónica).
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-11
     */
    public function run(): void
    {
        $items = [
            // ==============================================================
            // 1. Biopsias e Intervencionismo (Requerimiento de 3 órdenes y 3 autorizaciones)
            // ==============================================================
            [
                'cups' => '851102',
                'nombre_like' => 'BIOPSIA DE MAMA CON AGUJA (TRUCUT)',
                'rec' => "*REQUERIMIENTOS OBLIGATORIOS PARA BIOPSIA DE MAMA TRUCUT (CÓD. 851102):*\n\n"
                    ."Estimado usuario, verifique haber enviado el paquete completo para el procedimiento de biopsia. Se requiere obligatoriamente que sean enviadas TRES (3) ÓRDENES MÉDICAS y TRES (3) AUTORIZACIONES vigentes dirigidas a nuestra institución:\n"
                    ."1. Biopsia de Mama con aguja Trucut (Cód. 851102)\n"
                    ."2. Estudio de coloración básica en biopsia Trucut / Patología (Cód. 898101)\n"
                    ."3. Guía ecográfica para procedimiento intervencionista (Cód. 881701)\n\n"
                    ."Adicionalmente:\n"
                    ."• Adjuntar foto legible del reporte escrito de Mamografía o Ecografía previa del área a estudiar.\n"
                    ."• Informar qué medicamentos toma actualmente y si consume algún medicamento anticoagulante (Aspirina, ASA, Warfarina, etc.).",
            ],
        ];

        foreach ($items as $item) {
            $producto = null;

            ConfigRecomendacionProducto::updateOrCreate(
                ['producto_id' => $producto->id],
                [
                    'recomendacion' => $item['rec'],
                    'estado' => true,
                ]
            );
        }
    }
}
