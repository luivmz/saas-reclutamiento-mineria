<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\Vacancy;
use App\Support\MiningFlow;

class VacancyPolicy
{
    /**
     * Fase 2B: in the mining version only RR. HH. reviews vacancies; Dirección (aprobador) is an inherited role.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::HumanResources)
            || (! MiningFlow::enabled() && $user->hasRole(UserRole::Approver));
    }

    public function view(User $user, Vacancy $vacancy): bool
    {
        return $this->viewAny($user) && $user->sharesOrganizationWith($vacancy);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::HumanResources);
    }

    /**
     * Fase 2B: in the mining version only vacancies created directly are configured; an inherited vacancy (born from
     * a job request) keeps its configuration as history.
     */
    public function update(User $user, Vacancy $vacancy): bool
    {
        return $this->manages($user, $vacancy) && (! MiningFlow::enabled() || $vacancy->isDirect());
    }

    public function publish(User $user, Vacancy $vacancy): bool
    {
        return $this->update($user, $vacancy);
    }

    /**
     * Fase 2B (R-06): RR. HH. may stop the reception of any published vacancy of its organization.
     */
    public function closeReception(User $user, Vacancy $vacancy): bool
    {
        return $this->manages($user, $vacancy);
    }

    public function viewRanking(User $user, Vacancy $vacancy): bool
    {
        return $this->view($user, $vacancy);
    }

    /**
     * Fase 16 (RF-29): operational risk, informative and experimental. Same organization and the same roles that can
     * see the vacancy. Fase 2B: its route is outside the mining version.
     */
    public function viewOperationalRisk(User $user, Vacancy $vacancy): bool
    {
        return $this->view($user, $vacancy);
    }

    public function decide(User $user, Vacancy $vacancy): bool
    {
        return $user->hasRole(UserRole::Approver) && $user->sharesOrganizationWith($vacancy);
    }

    public function registerSelection(User $user, Vacancy $vacancy): bool
    {
        return $this->manages($user, $vacancy);
    }

    public function close(User $user, Vacancy $vacancy): bool
    {
        return $this->manages($user, $vacancy);
    }

    private function manages(User $user, Vacancy $vacancy): bool
    {
        return $user->hasRole(UserRole::HumanResources) && $user->sharesOrganizationWith($vacancy);
    }
}
