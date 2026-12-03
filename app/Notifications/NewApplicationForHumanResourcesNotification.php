<?php

namespace App\Notifications;

use App\Models\Application;

/**
 * Lote funcional (R-17): aviso interno a RR. HH. de la organización cuando llega una postulación. Solo el canal de la
 * aplicación (base de datos) en la versión minera; se procesa por la cola después de confirmar la postulación. La clave
 * primaria de la notificación impide guardarla dos veces aunque la cola reintente.
 */
class NewApplicationForHumanResourcesNotification extends RecruitmentNotification
{
    public function __construct(
        public readonly Application $application,
        public readonly string $vacancyCode,
        public readonly string $vacancyTitle,
    ) {
        parent::__construct();
    }

    public function kind(): string
    {
        return 'postulacion_recibida';
    }

    public function title(): string
    {
        return 'Nueva postulación recibida';
    }

    public function message(): string
    {
        return "Llegó la postulación {$this->application->trackingCode()} a «{$this->vacancyCode} · {$this->vacancyTitle}». Revísela en su expediente.";
    }

    public function url(): ?string
    {
        return route('applications.show', $this->application, absolute: false);
    }
}
