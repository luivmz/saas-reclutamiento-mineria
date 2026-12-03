<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ApplicationDocument;
use App\Models\User;
use App\Support\MiningFlow;

/**
 * Lote funcional (R-16): un documento adjunto lo consultan y descargan su propietario y RR. HH. de la organización de la
 * postulación (y, fuera de la versión minera, Dirección). Otros postulantes, otras organizaciones, el administrador y
 * los roles heredados no acceden.
 */
class ApplicationDocumentPolicy
{
    public function download(User $user, ApplicationDocument $document): bool
    {
        if ($user->isCandidate()) {
            return $document->candidate_id === $user->id;
        }

        $reviews = $user->hasRole(UserRole::HumanResources)
            || (! MiningFlow::enabled() && $user->hasRole(UserRole::Approver));

        return $reviews && $user->organization_id === $document->organization_id;
    }
}
