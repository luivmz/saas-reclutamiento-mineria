<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;

enum UserRole: string
{
    use HasPresentation;

    case Administrator = 'administrador';
    case Requester = 'solicitante';
    case HumanResources = 'rrhh';
    case Approver = 'aprobador';
    case Evaluator = 'evaluador';
    case Candidate = 'postulante';

    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Administrador',
            self::Requester => 'Área solicitante',
            self::HumanResources => 'Recursos Humanos',
            self::Approver => 'Aprobador / Dirección',
            self::Evaluator => 'Evaluador',
            self::Candidate => 'Postulante',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Administrator => 'danger',
            self::Requester => 'info',
            self::HumanResources => 'primary',
            self::Approver => 'warning',
            self::Evaluator => 'success',
            self::Candidate => 'neutral',
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Candidate;
    }

    /**
     * Roles inherited from the Andino software that El Castor keeps temporarily for regression. The informe defines
     * three roles (administrador, RR. HH. y postulante); what happens to these ones is team decision D-02.
     */
    public function isLegacy(): bool
    {
        return in_array($this, [self::Requester, self::Approver, self::Evaluator], true);
    }

    /**
     * Internal roles an administrator may assign (Fase 2A, R-09): the informe's internal roles only.
     *
     * @return list<self>
     */
    public static function assignableByAdministrator(): array
    {
        return [self::Administrator, self::HumanResources];
    }
}
