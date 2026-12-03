<?php

namespace Tests\Feature\Seeders;

use App\Enums\UserRole;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\CastorDemoAdminSeeder;
use Database\Seeders\CastorDemoFlowSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Fase 2A: cuenta de administrador ficticia de El Castor, reproducible y segura. Solo en las bases de El Castor,
 * idempotente, sin promover ni modificar cuentas existentes y sin borrar datos.
 */
class CastorDemoAdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private function demoOrganization(): Organization
    {
        return Organization::factory()->create(['slug' => CastorDemoAdminSeeder::ORGANIZATION_SLUG]);
    }

    public function test_it_creates_one_fictitious_administrator_in_the_demo_organization(): void
    {
        $organization = $this->demoOrganization();
        $hr = User::factory()->hr($organization)->create();

        $this->seed(CastorDemoAdminSeeder::class);

        $admin = User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->sole();
        $this->assertSame(UserRole::Administrator, $admin->role);
        $this->assertSame($organization->id, $admin->organization_id);
        $this->assertTrue($admin->isActive());
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertStringEndsWith('.test', CastorDemoAdminSeeder::EMAIL);
        $this->assertSame(UserRole::HumanResources, $hr->fresh()->role);
    }

    public function test_it_is_idempotent(): void
    {
        $this->demoOrganization();

        $this->seed(CastorDemoAdminSeeder::class);
        $this->seed(CastorDemoAdminSeeder::class);

        $this->assertSame(1, User::query()->where('role', UserRole::Administrator->value)->count());
    }

    public function test_it_never_promotes_an_account_that_already_uses_its_email(): void
    {
        $organization = $this->demoOrganization();
        $existing = User::factory()->hr($organization)->create(['email' => CastorDemoAdminSeeder::EMAIL]);

        try {
            $this->seed(CastorDemoAdminSeeder::class);
            $this->fail('El seeder no debe aceptar un correo que ya pertenece a otra cuenta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no se modifica ni se promueve', $exception->getMessage());
        }

        $this->assertSame(UserRole::HumanResources, $existing->fresh()->role);
        $this->assertSame(0, User::query()->where('role', UserRole::Administrator->value)->count());
    }

    public function test_it_does_not_grant_privileges_by_name_or_email_similarity(): void
    {
        $organization = $this->demoOrganization();
        $lookalikes = [
            User::factory()->hr($organization)->create(['name' => CastorDemoAdminSeeder::NAME, 'email' => 'admin@andino.test']),
            User::factory()->hr($organization)->create(['name' => 'Administrador', 'email' => 'administrador@elcastor.test']),
        ];

        $this->seed(CastorDemoAdminSeeder::class);

        foreach ($lookalikes as $user) {
            $this->assertSame(UserRole::HumanResources, $user->fresh()->role);
        }
        $this->assertSame(1, User::query()->where('role', UserRole::Administrator->value)->count());
    }

    public function test_it_refuses_a_database_that_is_not_one_of_el_castor(): void
    {
        $this->demoOrganization();
        $connection = config('database.default');

        foreach (['reclutamiento', 'reclutamiento_testing', 'castor_reclutamiento_otra'] as $database) {
            // Only the configured name changes; the open connection keeps pointing at the isolated test database.
            config(["database.connections.{$connection}.database" => $database]);

            try {
                $this->seed(CastorDemoAdminSeeder::class);
                $this->fail("El seeder debe rechazar la base «{$database}».");
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString("«{$database}»", $exception->getMessage());
            }
        }

        $this->assertTrue(User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->doesntExist());
    }

    public function test_it_refuses_the_production_environment(): void
    {
        $this->demoOrganization();
        $this->app['env'] = 'production';

        try {
            // Run directly: in production `db:seed` would stop at its own confirmation prompt before the seeder.
            $this->app->make(CastorDemoAdminSeeder::class)->run();
            $this->fail('El seeder no debe ejecutarse en producción.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('producción', $exception->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertTrue(User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->doesntExist());
    }

    /**
     * Preparación del despliegue: El Castor es una organización propia, distinta de la organización demo heredada (el
     * colegio), y el seeder la crea si falta, también sobre una base nueva.
     */
    public function test_it_creates_the_el_castor_organization_apart_from_the_inherited_demo(): void
    {
        $this->seed(DemoSeeder::class);
        $inherited = Organization::query()->where('slug', 'colegio-andino-demo')->sole();
        $inheritedName = $inherited->name;
        $inheritedUsers = $inherited->users()->count();

        $this->seed(CastorDemoAdminSeeder::class);

        $admin = User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->sole();
        $this->assertSame(CastorDemoAdminSeeder::ORGANIZATION_SLUG, $admin->organization->slug);
        $this->assertSame('El Castor', $admin->organization->name);
        $this->assertNotSame($inherited->id, $admin->organization_id);
        $this->assertSame($inheritedName, $inherited->fresh()->name);
        $this->assertSame($inheritedUsers, $inherited->users()->count());
    }

    public function test_it_works_on_a_new_database_without_the_inherited_demo(): void
    {
        $this->seed(CastorDemoAdminSeeder::class);

        $this->assertSame(['el-castor'], Organization::query()->pluck('slug')->all());
        $this->assertSame(UserRole::Administrator, User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->sole()->role);
    }

    public function test_the_default_seed_includes_the_administrator_after_the_inherited_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->sole();
        $this->assertSame(UserRole::Administrator, $admin->role);
        $this->assertSame(CastorDemoAdminSeeder::ORGANIZATION_SLUG, $admin->organization->slug);
        // Created after every inherited demo account, so the identifiers pinned by cypress/fixtures/demo.json do not
        // move. Fase 2B: in the inherited mode (this suite's default) the mining-flow demo is not seeded, so the
        // inherited regression keeps exactly its inherited data.
        $this->assertSame(User::query()->whereKeyNot($admin->id)->max('id') + 1, $admin->id);
        $this->assertFalse(User::query()->where('email', CastorDemoFlowSeeder::HR_EMAIL)->exists());
        $this->assertSame(1, User::query()->where('role', UserRole::Administrator->value)->count());
        $this->assertSame(UserRole::HumanResources, User::query()->where('email', 'rrhh@andino.test')->sole()->role);
    }

    public function test_in_the_mining_version_the_default_seed_adds_the_mining_demo_after_the_administrator(): void
    {
        config(['castor.flujo_minero' => true]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', CastorDemoAdminSeeder::EMAIL)->sole();
        $inherited = User::query()
            ->where('email', 'not like', 'postulante.minero%')
            ->whereNotIn('email', [CastorDemoAdminSeeder::EMAIL, CastorDemoFlowSeeder::HR_EMAIL])
            ->max('id');
        $this->assertSame($inherited + 1, $admin->id);
        $this->assertGreaterThan($admin->id, User::query()->where('email', CastorDemoFlowSeeder::HR_EMAIL)->sole()->id);
        $this->assertSame(1, User::query()->where('role', UserRole::Administrator->value)->count());
    }
}
