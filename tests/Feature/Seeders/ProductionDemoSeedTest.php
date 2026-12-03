<?php

namespace Tests\Feature\Seeders;

use App\Models\Organization;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ElCastorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Preparación del despliegue: en producción los datos demo solo se siembran con autorización expresa
 * (CASTOR_DEMO_SEED=true) y una contraseña demo propia, nunca la de desarrollo; y solo los de El Castor, sin los datos
 * escolares heredados.
 */
class ProductionDemoSeedTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->app['env'] = 'testing';

        parent::tearDown();
    }

    public function test_production_refuses_the_demo_without_explicit_authorization(): void
    {
        $this->app['env'] = 'production';
        config(['castor.demo.allow_in_production' => false, 'castor.demo.password' => 'Una-clave-demo-larga-2026']);

        try {
            $this->app->make(ElCastorSeeder::class)->setContainer($this->app)->run();
            $this->fail('Sin autorización expresa, la demo no se siembra en producción.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('CASTOR_DEMO_SEED', $exception->getMessage());
        }

        $this->assertSame(0, User::query()->count());
    }

    public function test_production_requires_an_own_demo_password(): void
    {
        $this->app['env'] = 'production';

        foreach ([null, 'password', 'corta'] as $password) {
            config(['castor.demo.allow_in_production' => true, 'castor.demo.password' => $password]);

            try {
                $this->app->make(ElCastorSeeder::class)->setContainer($this->app)->run();
                $this->fail('La demo en producción exige una contraseña demo propia.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('CASTOR_DEMO_PASSWORD', $exception->getMessage());
            }
        }

        $this->assertSame(0, User::query()->count());
    }

    public function test_authorized_production_seeds_only_el_castor_with_the_own_password(): void
    {
        Storage::fake('local');
        $this->app['env'] = 'production';
        config(['castor.demo.allow_in_production' => true, 'castor.demo.password' => 'Una-clave-demo-larga-2026']);

        // Run directly: in production `db:seed` asks for confirmation; the container resolves the child seeders.
        $this->app->make(DatabaseSeeder::class)->setContainer($this->app)->run();

        $this->assertSame(['el-castor'], Organization::query()->pluck('slug')->all());
        $hr = User::query()->where('email', 'rrhh@elcastor.test')->sole();
        $this->assertTrue(Hash::check('Una-clave-demo-larga-2026', $hr->password));
        $this->assertFalse(Hash::check('password', $hr->password));
        $this->assertTrue(User::query()->where('email', 'like', '%@andino.test')->doesntExist());
    }
}
