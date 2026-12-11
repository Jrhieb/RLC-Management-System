<?php

namespace App\Policies;

use App\Models\ProgramActivity;
use App\Models\User;

/**
 * Ang bouncer ng activity management at attendance recording.
 *
 * Director at Caseworker, parehong pass — org-wide activities ang scope nila.
 */
class ProgramActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isProjectDirector() || $user->isCaseworker();
    }

    public function view(User $user, ProgramActivity $activity): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ProgramActivity $activity): bool
    {
        return $this->viewAny($user);
    }

    public function closeAttendance(User $user, ProgramActivity $activity): bool
    {
        return $user->isProjectDirector();
    }

    public function recordAttendance(User $user, ProgramActivity $activity): bool
    {
        return $this->viewAny($user);
    }
}
