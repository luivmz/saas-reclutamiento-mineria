<?php

namespace Database\Seeders;

use App\Support\MiningFlow;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with fictitious demo data (see docs/demo-users.md).
     */
    public function run(): void
    {
        // Preparación del despliegue: en producción solo El Castor, nunca los datos escolares heredados.
        if (app()->isProduction()) {
            $this->call(ElCastorSeeder::class);

            return;
        }

        $this->call(DemoSeeder::class);

        // Fase 2A: after DemoSeeder, so the identifiers pinned by cypress/fixtures/demo.json do not move.
        $this->call(CastorDemoAdminSeeder::class);

        // Fase 2B: mining-flow demo data, after the inherited ones so the pinned identifiers do not move. Only in the
        // mining version: the inherited mode (regression of the conserved code) keeps exactly its inherited demo.
        if (MiningFlow::enabled()) {
            $this->call(CastorDemoFlowSeeder::class);
        }
    }
}
