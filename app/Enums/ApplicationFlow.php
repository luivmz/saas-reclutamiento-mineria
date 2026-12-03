<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;

/**
 * Fase 2B: flow an application belongs to. Inherited applications keep their states and history and are not
 * reinterpreted; mining applications follow Postulado → En evaluación inicial → Preseleccionado / No preseleccionado.
 */
enum ApplicationFlow: string
{
    use HasPresentation;

    case Legacy = 'heredado';
    case Mining = 'minero';

    public function label(): string
    {
        return match ($this) {
            self::Legacy => 'Flujo heredado',
            self::Mining => 'Flujo minero',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Legacy => 'neutral',
            self::Mining => 'primary',
        };
    }
}
