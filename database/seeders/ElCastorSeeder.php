<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Preparación del despliegue: datos demo ficticios solo de El Castor, sin los datos escolares heredados. Es lo que
 * siembra `DatabaseSeeder` en producción (con autorización expresa y contraseña demo propia, ver
 * GuardsElCastorDatabase) y sirve también sobre una base nueva de desarrollo.
 */
class ElCastorSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CastorDemoAdminSeeder::class);
        $this->call(CastorDemoFlowSeeder::class);
    }
}
