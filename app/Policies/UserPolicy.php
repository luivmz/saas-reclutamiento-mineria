<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Fase 2A (R-09, R-10): only an active administrator administers the internal accounts of their own organization.
 * There is no global administrator. Business rules (self-deactivation, legacy roles, last administrator) live in
 * UserAdministrationService and answer with a clear message instead of a 403.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->administers($actor);
    }

    public function create(User $actor): bool
    {
        return $this->administers($actor);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->administers($actor)
            && ! $target->isCandidate()
            && $actor->sharesOrganizationWith($target);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }

    public function reactivate(User $actor, User $target): bool
    {
        return $this->update($actor, $target);
    }

    private function administers(User $actor): bool
    {
        return $actor->hasRole(UserRole::Administrator)
            && $actor->organization_id !== null
            && $actor->isActive();
    }
}
