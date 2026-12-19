<?php

namespace App\Policies;

use App\Models\BeneficiaryApplication;
use App\Models\User;

/**
 * Ang bouncer ng beneficiary application queue — Director at assigned Caseworker lang.
 *
 * Paano: viewAny = Director + verified email; view = Director OR assigned caseworker.
 */
class BeneficiaryApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isProjectDirector() && $user->hasVerifiedEmail();
    }

    public function view(User $user, BeneficiaryApplication $application): bool
    {
        return $this->viewAny($user) || ($user->isEligibleCaseworker() && $application->assigned_caseworker_id === $user->id);
    }
}
