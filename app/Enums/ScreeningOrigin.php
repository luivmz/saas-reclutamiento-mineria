<?php

namespace App\Enums;

/** Cómo se calculó un resultado del filtro: al postular, o por un recálculo explícito de RR. HH. */
enum ScreeningOrigin: string
{
    case Application = 'postulacion';
    case Recalculation = 'recalculo';

    public function label(): string
    {
        return match ($this) {
            self::Application => 'Al postular',
            self::Recalculation => 'Recálculo de RR. HH.',
        };
    }
}
