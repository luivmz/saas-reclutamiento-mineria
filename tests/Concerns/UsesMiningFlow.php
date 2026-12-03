<?php

namespace Tests\Concerns;

/**
 * Fase 2B: runs the test in the El Castor mining version, the product default (config/castor.php).
 *
 * phpunit.xml sets CASTOR_FLUJO_MINERO=false so the inherited tests keep exercising the conserved inherited code;
 * every test of the mining flow turns it on explicitly with this trait (Laravel calls setUpUsesMiningFlow()).
 */
trait UsesMiningFlow
{
    protected function setUpUsesMiningFlow(): void
    {
        config(['castor.flujo_minero' => true]);
    }
}
