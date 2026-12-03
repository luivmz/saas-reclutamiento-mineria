<?php

namespace App\Enums;

use App\Enums\Concerns\HasPresentation;

/**
 * Tipos de documento que un postulante adjunta a su postulación, además del CV (R-15). Son documentos de sustento del
 * perfil; no incluye documentos médicos ni datos sensibles ajenos al informe.
 */
enum ApplicationDocumentType: string
{
    use HasPresentation;

    case StudyCertificate = 'certificado_estudios';
    case WorkCertificate = 'constancia_trabajo';
    case DrivingLicense = 'licencia_conducir';
    case TrainingCertificate = 'certificado_capacitacion';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::StudyCertificate => 'Certificado o constancia de estudios',
            self::WorkCertificate => 'Constancia o certificado de trabajo',
            self::DrivingLicense => 'Licencia de conducir',
            self::TrainingCertificate => 'Certificado de capacitación',
            self::Other => 'Otro documento',
        };
    }

    public function tone(): string
    {
        return 'neutral';
    }

    /**
     * Types a vacancy may require as a minimum criterion (all but «Otro documento»).
     *
     * @return list<self>
     */
    public static function requirable(): array
    {
        return [self::StudyCertificate, self::WorkCertificate, self::DrivingLicense, self::TrainingCertificate];
    }
}
