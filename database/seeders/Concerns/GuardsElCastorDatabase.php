<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * El Castor demo seeders only run against the databases of El Castor (application, E2E and tests: docker-compose.yml,
 * .env.e2e.example and phpunit.xml).
 *
 * Preparación del despliegue: in production they run only with an explicit authorization (CASTOR_DEMO_SEED=true) and
 * an own demo password (CASTOR_DEMO_PASSWORD, at least 12 characters, never the development one), which every demo
 * account created there receives. The data are still fictitious.
 */
trait GuardsElCastorDatabase
{
    /** @var list<string> */
    public const DATABASES = ['castor_reclutamiento', 'castor_reclutamiento_e2e', 'castor_reclutamiento_testing'];

    private function ensureElCastorEnvironment(): void
    {
        $seeder = class_basename(static::class);

        if (app()->isProduction()) {
            if (config('castor.demo.allow_in_production') !== true) {
                throw new RuntimeException("{$seeder} no se ejecuta en producción sin autorización expresa (CASTOR_DEMO_SEED=true).");
            }

            $password = (string) config('castor.demo.password');

            if (mb_strlen($password) < 12 || $password === 'password') {
                throw new RuntimeException("{$seeder}: en producción la demo exige una contraseña propia de al menos 12 caracteres (CASTOR_DEMO_PASSWORD), distinta de la de desarrollo.");
            }
        }

        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! in_array($database, self::DATABASES, true)) {
            throw new RuntimeException(sprintf(
                '%s rechazado: la base «%s» no es de El Castor (%s).',
                $seeder,
                $database,
                implode(', ', self::DATABASES),
            ));
        }
    }

    /**
     * Attributes of a new demo account: in production, the own demo password; elsewhere, the factory default.
     *
     * @return array<string, string>
     */
    private function demoAccountAttributes(): array
    {
        return app()->isProduction() ? ['password' => Hash::make((string) config('castor.demo.password'))] : [];
    }
}
