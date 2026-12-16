<?php

namespace Database\Seeders;

use App\Models\Configuracion\ConfigTipoDocumento;
use Illuminate\Database\Seeder;

class TipoDocumentoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tiposDocumento = [
            'CC' => 'Cédula de Ciudadanía',
            'CE' => 'Cédula de Extranjería',
            'PS' => 'Pasaporte',
            'TI' => 'Tarjeta de Identidad',
            'RC' => 'Registro Civil',
            'AS' => 'Adulto Sin Identificacion',
            'MS' => 'Menor Sin Identificacion',
            'NU' => 'Numero Unico',
            'RU' => 'Rut',
        ];

        foreach ($tiposDocumento as $codigo => $nombre) {
            ConfigTipoDocumento::firstOrCreate(
                ['codigo' => $codigo],
                ['tipo_documento' => $nombre]
            );
        }
    }
}
