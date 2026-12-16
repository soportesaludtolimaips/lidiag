<?php

namespace Database\Seeders\Configuracion;

use App\Models\Configuracion\ConfigPrioridad;
use Illuminate\Database\Seeder;

class ConfigPrioridadeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        ConfigPrioridad::firstOrCreate(['nom_priori' => 'Alta'], ['nivel' => 1, 'tiempo' => 4, 'tipo_tiempo' => 'Horas']);
        ConfigPrioridad::firstOrCreate(['nom_priori' => 'Media'], ['nivel' => 2, 'tiempo' => 24, 'tipo_tiempo' => 'Horas']);
        ConfigPrioridad::firstOrCreate(['nom_priori' => 'Baja'], ['nivel' => 3, 'tiempo' => 3, 'tipo_tiempo' => 'Dias', 'observacion' => 'Habiles']);
        ConfigPrioridad::firstOrCreate(['nom_priori' => 'Sin Prioridad'], ['nivel' => 4, 'tiempo' => 3, 'tipo_tiempo' => 'Dias', 'observacion' => 'Habiles']);
    }
}
