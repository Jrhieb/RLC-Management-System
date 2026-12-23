<?php

namespace App\Policies;

use App\Models\Beneficiary;
use App\Models\User;

/**
 * Ang bouncer ng beneficiary records — decides kung sino ang pwedeng pumasok.
 *
 * Director: all access. Caseworker: assigned + non-archived lang (lowkey scoped).
 * Paano: true/false checks lang 'to, walang DB write — decision lang talaga.
 */
class BeneficiaryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessStaff();
    }

    public function viewMyCaseload(User $user): bool
    {
        return $this->viewAny($user) && $user->isEligibleCaseworker();
    }

    public function view(User $user, Beneficiary $beneficiary): bool
    {
        return $this->viewAny($user) && ! $beneficiary->trashed()
            && ($user->isProjectDirector() || $beneficiary->caseworker_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user) && $user->isProjectDirector();
    }

    public function update(User $user, Beneficiary $beneficiary): bool
    {
        return $this->view($user, $beneficiary);
    }

    public function updateAttendanceIdentity(User $user, Beneficiary $beneficiary): bool
    {
        return $beneficiary->trashed() ? $this->restore($user, $beneficiary) : $this->update($user, $beneficiary);
    }

    public function viewArchived(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user, Beneficiary $beneficiary): bool
    {
        return $this->viewArchived($user) && ! $beneficiary->trashed();
    }

    public function assignCaseworker(User $user, ?Beneficiary $beneficiary = null): bool
    {
        return $this->create($user) && ($beneficiary === null || ! $beneficiary->trashed());
    }

    public function restore(User $user, Beneficiary $beneficiary): bool
    {
        return $this->viewArchived($user) && $beneficiary->trashed() && $beneficiary->retention_disposed_at === null;
    }

    public function forceDelete(User $user, Beneficiary $beneficiary): bool
    {
        // Walang hard delete — archive lang, para may receipts.
        return false;
    }
}
