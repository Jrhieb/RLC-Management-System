<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Ang inbox record ng staff — every account event na kailangan nilang makita.
 *
 * Para saan: dito naka-store ang request/approval/rejection notices, may read state at counts.
 */
#[Fillable(['recipient_id', 'account_id', 'kind', 'event_key', 'added_count', 'removed_count'])]
class AccountNotification extends Model
{
    use HasUuids;

    public const REQUEST = 'account_request';

    public const APPROVED = 'account_approved';

    public const REJECTED = 'account_rejected';

    public const ASSIGNMENT = 'beneficiary_assignment';

    public const APPLICATION_ASSIGNED = 'application_assigned';

    public const APPLICATION_REVIEW = 'application_review';

    public const APPLICATION_DECISION = 'application_decision';

    protected function casts(): array
    {
        return ['recipient_id' => 'integer', 'account_id' => 'integer', 'read_at' => 'immutable_datetime',
            'added_count' => 'integer', 'removed_count' => 'integer'];
    }

    public function scopeForRecipient(Builder $query, User $user): Builder
    {
        $query->where('recipient_id', $user->id);

        $kinds = [self::APPROVED, self::REJECTED];
        if ($user->isEligibleCaseworker()) {
            $kinds[] = self::ASSIGNMENT;
            $kinds[] = self::APPLICATION_ASSIGNED;
            $kinds[] = self::APPLICATION_DECISION;
        }

        return $user->isProjectDirector() && $user->hasVerifiedEmail()
            ? $query->whereIn('kind', [self::REQUEST, self::APPLICATION_REVIEW])
            : $query->where('account_id', $user->id)->whereIn('kind', $kinds);
    }

    public function title(): string
    {
        return match ($this->kind) {
            self::REQUEST => 'New account request',
            self::APPROVED => 'Account approved',
            self::REJECTED => 'Account request rejected',
            self::ASSIGNMENT => 'Caseload updated',
            self::APPLICATION_ASSIGNED => 'Application assigned',
            self::APPLICATION_REVIEW => 'Application ready for review',
            self::APPLICATION_DECISION => match ($this->decision()) {
                'approved' => 'Application approved',
                'declined' => 'Application declined',
                default => 'Application returned',
            },
        };
    }

    public function message(): string
    {
        return match ($this->kind) {
            self::REQUEST => 'A Caseworker completed registration and is awaiting review.',
            self::APPROVED => 'Your account has been approved. Check your account status to continue.',
            self::REJECTED => 'Your account request was rejected. Check your account status for the reason.',
            self::ASSIGNMENT => 'Your caseload changed: '.$this->added_count.' added, '.$this->removed_count.' removed.',
            self::APPLICATION_ASSIGNED => 'A director assigned you an application. Open Assigned Applications to review it.',
            self::APPLICATION_REVIEW => 'A caseworker sent an application for your approval.',
            self::APPLICATION_DECISION => match ($this->decision()) {
                'approved' => 'The Director approved an application you handled. The applicant is now a beneficiary in your caseload.',
                'declined' => 'The Director declined an application you handled.',
                default => 'The Director returned an application to you for more information.',
            },
        };
    }

    public function destination(): string
    {
        if (in_array($this->kind, [self::APPLICATION_REVIEW, self::APPLICATION_DECISION], true)) {
            return route('applications.show', explode(':', $this->event_key)[1], absolute: false);
        }

        return route(match ($this->kind) {
            self::REQUEST => 'account-requests.index',
            self::ASSIGNMENT => 'my-caseload.index',
            self::APPLICATION_ASSIGNED => 'applications.assigned',
            default => 'account.status',
        }, absolute: false);
    }

    private function decision(): string
    {
        return explode(':', $this->event_key)[3] ?? '';
    }
}
