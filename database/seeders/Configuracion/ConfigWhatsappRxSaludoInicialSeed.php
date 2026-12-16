<?php

namespace Database\Seeders\Configuracion;

use App\Models\Configuracion\ConfigServicio;
use App\Models\Configuracion\ConfigWhatsapp;
use Illuminate\Database\Seeder;

class ConfigWhatsappRxSaludoInicialSeed extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-11-11
     */
    public function run(): void
    {

        $items = [
            [
                'sede_id' => 1,
                'servicio' => 'Tomografia',
                'recomendacion' => "ESTIMADO USUARIO
Para solicitar cita resonancia tomografía, por favor enviar foto legible de la orden y autorización del examen, escribir nombre completo. numero de documento, dirección de residencia y EPS a la que pertenece.
SI YA ENVÍO EL MENSAJE CON FOTOS CLARAS DE ORDEN MEDICA Y AUTORIZACIÓN, EN LAS PROXIMAS 72 HORAS HABILES DAREMOS RESPUESTA.",
            ],
            [
                'sede_id' => 1,
                'servicio' => 'Resonancia',
                'recomendacion' => "ESTIMADO USUARIO
Para solicitar cita resonancia magnética, por favor enviar foto legible de la orden y autorización del examen, escribir nombre completo. numero de documento, dirección de residencia y EPS a la que pertenece.
SI YA ENVÍO EL MENSAJE CON FOTOS CLARAS DE ORDEN MEDICA Y AUTORIZACIÓN, EN LAS PROXIMAS 72 HORAS HABILES DAREMOS RESPUESTA.",
            ],
            [
                'sede_id' => 1,
                'servicio' => 'Rayos X',
                'recomendacion' => "ESTIMADO USUARIO
Para solicitar cita de radiografía, por favor enviar foto legible de la orden y autorización del examen, escribir nombre completo. numero de documento, dirección de residencia y EPS a la que pertenece.
SI YA ENVÍO EL MENSAJE CON FOTOS CLARAS DE ORDEN MEDICA Y AUTORIZACIÓN, EN LAS PROXIMAS 72 HORAS HABILES DAREMOS RESPUESTA.",
            ],
            [
                'sede_id' => 1,
                'servicio' => 'Mamografia',
                'recomendacion' => "ESTIMADO USUARIO
Para solicitar cita de mamografía, por favor enviar foto legible de la orden y autorización del examen, escribir nombre completo. numero de documento, dirección de residencia y EPS a la que pertenece.
SI YA ENVÍO EL MENSAJE CON FOTOS CLARAS DE ORDEN MEDICA Y AUTORIZACIÓN, EN LAS PROXIMAS 72 HORAS HABILES DAREMOS RESPUESTA.",
            ],
            [
                'sede_id' => 1,
                'servicio' => 'Particular',
                'recomendacion' => "ESTIMADO USUARIO
Para solicitar cita parituclar, por favor enviar foto legible de la orden del examen, escribir nombre completo. numero de documento.
SI YA ENVÍO EL MENSAJE CON FOTOS CLARAS DE ORDEN MEDICA, EN LAS PROXIMAS 72 HORAS HABILES DAREMOS RESPUESTA.",
            ],
        ];

        foreach ($items as $item) {
            $servicio = ConfigServicio::where('sede_id', $item['sede_id'])
                ->where('nombre', $item['servicio'])
                ->first();

            if (! $servicio) {
                continue;
            }

            ConfigWhatsapp::firstOrCreate(
                ['sede_id' => $servicio->sede_id, 'servicio_id' => $servicio->id],
                [
                    'mensaje_bienvenida' => $item['recomendacion'],
                    'activo' => true,
                ]
            );
        }
    }
}
