<?php

namespace Database\Seeders\Configuracion;

use Database\Seeders\ConfigRecomendacionProductoSeeder;
use Illuminate\Database\Seeder;

class ConfigWhatsappRxRecomendaciones extends Seeder
{
    public function run(): void
    {
        $this->call(ConfigRecomendacionProductoSeeder::class);
    }
}
