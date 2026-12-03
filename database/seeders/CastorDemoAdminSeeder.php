<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\Concerns\GuardsElCastorDatabase;
use Database\Seeders\Support\ElCastorOrganization;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fase 2A: cuenta de administrador ficticia de El Castor (docs/demo-users.md).
 *
 * - Solo se ejecuta contra las bases de El Castor y nunca en producción.
 * - Es idempotente: si la cuenta ya existe como administrador de la organización demo, no hace nada.
 * - Nunca promueve ni modifica una cuenta existente: si el correo ya pertenece a otra cuenta, se detiene. No busca
 *   cuentas por nombre ni por parecido de correo.
 * - No borra ni convierte datos heredados: solo añade una cuenta, en la organización demo existente, cuyo nombre se
 *   conserva hasta el lote de marca y datos demo (DP-03).
 *
 * Base ya sembrada: `php artisan db:seed --class=CastorDemoAdminSeeder --force`. Base nueva o E2E:
 * DatabaseSeeder la llama después de DemoSeeder, de modo que los identificadores de cypress/fixtures/demo.json no cambian.
 */
class CastorDemoAdminSeeder extends Seeder
{
    // Only the El Castor databases (application, E2E and tests) and never in production.
    use GuardsElCastorDatabase;

    public const EMAIL = 'admin@elcastor.test';

    public const NAME = 'Administración El Castor (demo)';

    /** La organización propia de El Castor (preparación del despliegue), no la organización demo heredada. */
    public const ORGANIZATION_SLUG = ElCastorOrganization::SLUG;

    public function run(): void
    {
        $this->ensureElCastorEnvironment();

        $organization = ElCastorOrganization::ensure();

        $existing = User::query()->where('email', self::EMAIL)->first();

        if ($existing !== null) {
            if ($existing->hasRole(UserRole::Administrator) && $existing->organization_id === $organization->id) {
                $this->command?->info('La cuenta de administrador demo ya existe; no se modifica.');

                return;
            }

            throw new RuntimeException(sprintf(
                'El correo %s ya pertenece a otra cuenta (id %d); no se modifica ni se promueve.',
                self::EMAIL,
                $existing->id,
            ));
        }

        User::factory()->administrator($organization)->create([
            'name' => self::NAME,
            'email' => self::EMAIL,
            ...$this->demoAccountAttributes(),
        ]);

        $this->command?->info('Cuenta de administrador demo creada: '.self::EMAIL);
    }
}
