<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;

/**
 * Resultado del filtro de requisitos mínimos (R-18). Es informativo y va separado de la etapa: ningún resultado mueve,
 * descarta ni impide evaluar una postulación.
 */
enum ScreeningResult: string
{
    use HasPresentation;

    case Apt = 'apto';
    case NotApt = 'no_apto';
    case InsufficientData = 'sin_datos';

    public function label(): string
    {
        return match ($this) {
            self::Apt => 'Apto',
            self::NotApt => 'No apto',
            self::InsufficientData => 'Sin datos suficientes',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Apt => 'success',
            self::NotApt => 'warning',
            self::InsufficientData => 'neutral',
        };
    }

    /**
     * Results RR. HH. may record in a manual review (R-19): a person decides between «Apto» and «No apto».
     *
     * @return list<self>
     */
    public static function reviewable(): array
    {
        return [self::Apt, self::NotApt];
    }
}
