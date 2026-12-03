<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;
use App\Models\User;

/**
 * Fase 2A: estado de acceso de una cuenta. Derivado de `users.deactivated_at`; no se guarda como columna propia.
 */
enum AccountStatus: string
{
    use HasPresentation;

    case Active = 'activa';
    case Deactivated = 'desactivada';

    public static function of(User $user): self
    {
        return $user->isActive() ? self::Active : self::Deactivated;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activa',
            self::Deactivated => 'Desactivada',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Deactivated => 'neutral',
        };
    }
}
