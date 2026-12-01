<?php

namespace App\Policies;

use App\Models\PpiHouseholdApplication;
use App\Models\User;

/**
 * Ang bouncer ng PPI applications — Director lang ang pwedeng mag-review at magpalit ng status.
 *
 * Paano: verified Director ang gate; walang caseworker access sa PPI review.
 */
class PpiHouseholdApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isProjectDirector() && $user->hasVerifiedEmail();
    }

    public function view(User $user, PpiHouseholdApplication $application): bool
    {
        return $this->viewAny($user);
    }

    public function verifyGuardian(User $user, PpiHouseholdApplication $application): bool
    {
        return $this->viewAny($user)
            || ($user->hasVerifiedEmail() && $user->isEligibleCaseworker()
                && $application->beneficiaryApplication?->assigned_caseworker_id === $user->id);
    }

    public function updateStatus(User $user, PpiHouseholdApplication $application): bool
    {
        return $this->viewAny($user);
    }
}
