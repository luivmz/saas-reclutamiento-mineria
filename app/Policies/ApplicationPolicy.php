<?php

namespace App\Policies;

use App\Enums\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\Application;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\MiningFlow;

class ApplicationPolicy
{
    public function viewAnyForVacancy(User $user, Vacancy $vacancy): bool
    {
        return $this->reviews($user) && $user->sharesOrganizationWith($vacancy);
    }

    public function view(User $user, Application $application): bool
    {
        if ($user->isCandidate()) {
            return $application->candidate_id === $user->id;
        }

        return $this->reviews($user) && $user->sharesOrganizationWith($application);
    }

    /**
     * RF-12 internal file (stage history, scores, observations and interview outcomes): HR and Direction of the
     * vacancy's organization only. The candidate follows their own application through `view` (A-21, SEG-01).
     * Fase 2B: in the mining version, RR. HH. only.
     */
    public function viewFile(User $user, Application $application): bool
    {
        return $this->reviews($user) && $user->sharesOrganizationWith($application);
    }

    public function apply(User $user): bool
    {
        return $user->isCandidate();
    }

    public function changeStage(User $user, Application $application): bool
    {
        return $user->hasRole(UserRole::HumanResources) && $user->sharesOrganizationWith($application);
    }

    public function scheduleAssessment(User $user, Application $application): bool
    {
        return $user->hasRole(UserRole::HumanResources) && $user->sharesOrganizationWith($application);
    }

    /**
     * Fase 2B (R-20, R-21): initial evaluation and preselection decision. RR. HH. of the organization, on applications
     * of the mining flow only; inherited applications stay as they were.
     */
    public function evaluateInitially(User $user, Application $application): bool
    {
        return $user->hasRole(UserRole::HumanResources)
            && $user->sharesOrganizationWith($application)
            && $application->isMining();
    }

    /**
     * Lote funcional (R-18, R-19): consultar el filtro de requisitos mínimos, recalcularlo y registrar su revisión
     * manual. RR. HH. de la organización, en postulaciones del flujo minero.
     */
    public function screen(User $user, Application $application): bool
    {
        return $this->evaluateInitially($user, $application);
    }

    /**
     * Lote funcional (R-15): el postulante adjunta documentos a su propia postulación del flujo minero mientras sigue
     * en «Postulación registrada».
     */
    public function attachDocument(User $user, Application $application): bool
    {
        return $user->isCandidate()
            && $application->candidate_id === $user->id
            && $application->isMining()
            && $application->status === ApplicationStatus::Submitted;
    }

    private function reviews(User $user): bool
    {
        return $user->hasRole(UserRole::HumanResources)
            || (! MiningFlow::enabled() && $user->hasRole(UserRole::Approver));
    }
}
