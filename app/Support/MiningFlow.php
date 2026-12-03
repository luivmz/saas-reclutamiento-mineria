<?php

namespace App\Support;

use App\Models\User;

/**
 * Fase 2B: does the application run the El Castor (mining) recruitment flow?
 *
 * Always on in production. Elsewhere it follows config('castor.flujo_minero') (true by default); the inherited
 * (legacy) mode only exists to run the regression of the conserved code. See config/castor.php.
 */
final class MiningFlow
{
    public static function enabled(): bool
    {
        return app()->isProduction() || config('castor.flujo_minero') !== false;
    }

    /**
     * In the mining flow only administrador, RR. HH. and postulante operate; the inherited roles keep their accounts
     * and history but cannot run operations (EnsureRoleOperatesInMiningFlow).
     */
    public static function operates(User $user): bool
    {
        return ! self::enabled() || ! $user->role->isLegacy();
    }
}
