<?php

namespace Tests\Feature\MiningFlow;

use App\Support\MiningFlow;
use Tests\TestCase;

/**
 * Fase 2B: the mining version is the product default and cannot be turned off in production. The inherited mode only
 * exists to run the regression of the conserved code (phpunit.xml and the «heredada» Cypress suite).
 */
class MiningFlowConfigurationTest extends TestCase
{
    public function test_the_mining_version_is_the_default_when_nothing_is_configured(): void
    {
        $previous = getenv('CASTOR_FLUJO_MINERO');
        putenv('CASTOR_FLUJO_MINERO');
        unset($_ENV['CASTOR_FLUJO_MINERO'], $_SERVER['CASTOR_FLUJO_MINERO']);

        try {
            $this->assertTrue((require config_path('castor.php'))['flujo_minero']);
        } finally {
            putenv("CASTOR_FLUJO_MINERO={$previous}");
            $_ENV['CASTOR_FLUJO_MINERO'] = $_SERVER['CASTOR_FLUJO_MINERO'] = $previous;
        }
    }

    public function test_the_shipped_environment_examples_turn_the_mining_version_on(): void
    {
        foreach (['.env.example', '.env.e2e.example'] as $file) {
            $this->assertMatchesRegularExpression('/^CASTOR_FLUJO_MINERO=true$/m', file_get_contents(base_path($file)), $file);
        }
    }

    public function test_production_always_runs_the_mining_version(): void
    {
        config(['castor.flujo_minero' => false]);
        $this->assertFalse(MiningFlow::enabled());

        $this->app['env'] = 'production';

        try {
            $this->assertTrue(MiningFlow::enabled());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_an_unreadable_value_falls_back_to_the_mining_version(): void
    {
        $previous = getenv('CASTOR_FLUJO_MINERO');
        putenv('CASTOR_FLUJO_MINERO=quizas');
        $_ENV['CASTOR_FLUJO_MINERO'] = $_SERVER['CASTOR_FLUJO_MINERO'] = 'quizas';

        try {
            $this->assertTrue((require config_path('castor.php'))['flujo_minero']);
        } finally {
            putenv("CASTOR_FLUJO_MINERO={$previous}");
            $_ENV['CASTOR_FLUJO_MINERO'] = $_SERVER['CASTOR_FLUJO_MINERO'] = $previous;
        }
    }
}
