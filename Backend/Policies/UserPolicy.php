<?php

namespace App\Policies;

use App\Models\User;

/**
 * Ang bouncer ng account actions — review, caseworker creation, at notifications.
 *
 * Paano: Director + verified email ang main gate; caseworkers can view their own notifications.
 * Plot twist: `createCaseworker()` returns false — public registration lang ang creation path.
 */
class UserPolicy
{
    public function viewAccountNotifications(User $user): bool
    {
        return $user->isCaseworker() || ($user->isProjectDirector() && $user->hasVerifiedEmail());
    }

    public function reviewAccountRequests(User $user): bool
    {
        return $user->isProjectDirector() && $user->hasVerifiedEmail();
    }

    public function createCaseworker(User $user): bool
    {
        return false;
    }
}
