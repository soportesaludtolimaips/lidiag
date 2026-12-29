<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;

use Database\Seeders\Configuracion\ConfigAdminSaludSeeder;
use Database\Seeders\Configuracion\ConfigDiagnosticoSeeder;
use Database\Seeders\Configuracion\ConfigPlantillasOftalmologiaSeeder;
use Database\Seeders\Configuracion\ConfigPrioridadeSeeder;
use Database\Seeders\Configuracion\ConfigProductosDedupeSeeder;
use Database\Seeders\Configuracion\ConfigProductosEcografias1Seeder;
use Database\Seeders\Configuracion\ConfigProductosEcografias2Seeder;
use Database\Seeders\Configuracion\ConfigProductosEcografias3Seeder;
use Database\Seeders\Configuracion\ConfigProductosEcografias4Seeder;
use Database\Seeders\Configuracion\ConfigProductosEcografiasSeeder as ConfigCatalogoEcografiasSeeder;
use Database\Seeders\Configuracion\ConfigProductoSeeder;
use Database\Seeders\Configuracion\ConfigSedeSeeder;
use Database\Seeders\Configuracion\ConfigWhatsappRxSaludoInicialSeed;
use Database\Seeders\Configuracion\ConfigWhatsappSaludoSeeder;
use Database\Seeders\Configuracion\ConfigWhatsappSedeNumberSeeder;
use Database\Seeders\HelpDesk\HelpDeskCatalogosSeeder;
use Database\Seeders\HelpDesk\HelpDeskPermisosSeeder;
use Database\Seeders\Seguridad\RoleSeeder;
use Database\Seeders\Seguridad\UserSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        // \App\Models\User::factory(10)->create();

        // \App\Models\User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        // Configuracion
        $this->call(ConfigAdminSaludSeeder::class);
        $this->call(ConfigDiagnosticoSeeder::class);
        $this->call(ConfigPrioridadeSeeder::class);
        $this->call(ConfigProductoSeeder::class);
        $this->call(ConfigSedeSeeder::class);
        $this->call(ConfigTipoRecaudoSeeder::class);
        $this->call(PermisionConsentimientoInformadoSeeder::class);
        $this->call(PermisionConfigTipoDocumentoSeeder::class);
        $this->call(TipoDocumentoSeeder::class);
        $this->call(RoleSeeder::class);
        $this->call(PermisionConfigEspecialidadesSeeder::class);
        $this->call(PlantillaSeeder::class);
        $this->call(PlantillaTipoSeeder::class);
        $this->call(UserSeeder::class);
        $this->call(PermisionSeguridadTokensSeeder::class);
        $this->call(RoleSeederReporteLectura::class);
        $this->call(RoleSeederAgenda::class);
        $this->call(PermisionEcografiasSeeder::class);
        $this->call(PermisionEcografiasNotificarSeeder::class);
        $this->call(PermisionConsentimientosEcografiasSeeder::class);
        $this->call(PermisionEstudiosSeeder::class);
        $this->call(PermisionBackupMonitorSeeder::class);
        $this->call(PermisionWorklistDispositivosSeeder::class);
        $this->call(PermisionRecomendacionesSeeder::class);
        $this->call(PermisionOftalmologiaSeeder::class);
        $this->call(UmbralesNrdSeeder::class);
        $this->call(PermisionDosimetriaSeeder::class);

        $this->call(ConfigServiciosSeeder::class);
        $this->call(ConfigCitaRechazoMotivoSeeder::class);

        // HelpDesk
        $this->call(HelpDeskCatalogosSeeder::class);
        $this->call(HelpDeskPermisosSeeder::class);

        $this->call(InterfaceTeleRadiologiaSeeder::class);
        $this->call(PermisosAgendamientoSeeder::class);

        // WhatsApp Citas
        $this->call(PermisionServicioCitasSeeder::class);
        $this->call(PermisoAuditoriaSeeder::class);
        $this->call(ConfigWhatsappSaludoSeeder::class);
        $this->call(ConfigWhatsappRxSaludoInicialSeed::class);

        // Contratación
        $this->call(PermisionContratacionSeeder::class);

        // Liquidación de pagos a médicos
        $this->call(PermisionLiquidacionSeeder::class);

        // Nuevos productos de ecografías
        $this->call(ConfigProductosEcografiasSeeder::class);
        $this->call(ConfigCatalogoEcografiasSeeder::class);
        $this->call(ConfigProductosEcografias1Seeder::class);
        $this->call(ConfigProductosEcografias2Seeder::class);
        $this->call(ConfigProductosEcografias3Seeder::class);
        $this->call(ConfigProductosEcografias4Seeder::class);
        $this->call(ModulosSeeder::class);

        // Bot whatsapp
        $this->call(ConfigWhatsappSedeNumberSeeder::class);
        $this->call(PermisionWhatsAppSeeder::class);

        // Dedupe de CUPS repetidos (debe ir después de todos los seeders de productos)
        $this->call(ConfigProductosDedupeSeeder::class);
        $this->call(ConfigRecomendacionProductoSeeder::class);

        // Plantillas Oftalmología
        $this->call(ConfigPlantillasOftalmologiaSeeder::class);
    }
}
