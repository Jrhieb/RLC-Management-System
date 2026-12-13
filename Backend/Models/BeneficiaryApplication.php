<?php

namespace App\Models;

use App\Services\ApplicationEmailService;
use App\Services\RetentionDueDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ang intake record ng applicant — bago pa maging beneficiary, dito muna siya.
 *
 * Para saan: screening, assessment, at selection flow; may link papunta sa final beneficiary record.
 */
class BeneficiaryApplication extends Model
{
    public const SCREENING_STATUSES = ['pending_review' => 'Pending review', 'under_review' => 'In review'];

    public const CASEWORKER_REVIEW_STATUSES = ['pending_review' => 'Pending review', 'in_review' => 'In review', 'needs_follow_up' => 'Needs follow-up'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_answers' => 'array', 'verified_ppi_score' => 'integer', 'orientation_consent_at' => 'datetime'];
    }

    /** @return HasOne<PpiHouseholdApplication, $this> */
    public function ppiApplication(): HasOne
    {
        return $this->hasOne(PpiHouseholdApplication::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedCaseworker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_caseworker_id');
    }

    public function contactReference(): string
    {
        return $this->ppiApplication?->reference ?? $this->reference;
    }

    public function caseworkerReviewStatus(): string
    {
        return $this->caseworker_review_status ?? ($this->status === 'needs_information' ? 'needs_follow_up' : 'pending_review');
    }

    public function recordApplicantActivity(CarbonImmutable $occurredAt): void
    {
        $previous = $this->last_meaningful_applicant_activity_at;
        if ($previous !== null && $occurredAt->lessThanOrEqualTo(CarbonImmutable::parse($previous))) {
            return;
        }

        $this->last_meaningful_applicant_activity_at = $occurredAt;
        if ($this->status === 'needs_information') {
            $this->startIncompleteRetention();
        }
    }

    public function startIncompleteRetention(): void
    {
        $activity = $this->last_meaningful_applicant_activity_at;
        $this->retention_classification = 'incomplete';
        $this->retention_due_at = app(RetentionDueDate::class)->calculate(
            'incomplete', $activity === null ? null : CarbonImmutable::parse($activity),
        );
    }

    /** @param Builder<static> $query */
    public function scopeWithAssessmentVisit(Builder $query, bool $scheduled): Builder
    {
        $visits = DB::table('application_appointments')->select('beneficiary_application_id')->whereNull('cancelled_at');

        return $query->whereIn('status', ['for_assessment', 'needs_information'])
            ->whereIn('id', $visits, not: ! $scheduled);
    }

    /** @param Builder<static> $query */
    public function scopeScheduledFollowUps(Builder $query): Builder
    {
        $visits = DB::table('application_appointments')->whereNull('cancelled_at')
            ->select('beneficiary_application_id', 'scheduled_at as due_at')
            ->selectRaw('CASE WHEN scheduled_at < ? THEN 1 ELSE 0 END AS overdue', [now()->utc()]);
        $callbacks = DB::table('application_contacts as contact')->whereNotNull('contact.follow_up_on')
            ->select('contact.beneficiary_application_id', 'contact.follow_up_on as due_at')
            ->selectRaw('CASE WHEN contact.follow_up_on < ? THEN 1 ELSE 0 END AS overdue', [now('Asia/Manila')->toDateString()])
            ->whereNotExists(function ($later): void {
                $later->selectRaw('1')->from('application_contacts as later_contact')
                    ->whereColumn('later_contact.beneficiary_application_id', 'contact.beneficiary_application_id')
                    ->where(function ($contactOrder): void {
                        $contactOrder->whereColumn('later_contact.contact_at', '>', 'contact.contact_at')
                            ->orWhere(fn ($tie) => $tie->whereColumn('later_contact.contact_at', 'contact.contact_at')
                                ->whereColumn('later_contact.id', '>', 'contact.id'));
                    });
            });
        $dates = DB::query()->fromSub($visits->unionAll($callbacks), 'scheduled_follow_ups')
            ->select('beneficiary_application_id')
            ->selectRaw('min(due_at) as next_follow_up_at, max(overdue) as follow_up_overdue')
            ->groupBy('beneficiary_application_id');

        return $query->joinSub($dates, 'follow_up_dates', 'follow_up_dates.beneficiary_application_id', '=', 'beneficiary_applications.id')
            ->whereIn('beneficiary_applications.status', ['for_assessment', 'needs_information'])
            ->select('beneficiary_applications.*', 'follow_up_dates.next_follow_up_at', 'follow_up_dates.follow_up_overdue')
            ->orderByDesc('follow_up_dates.follow_up_overdue')
            ->orderBy('follow_up_dates.next_follow_up_at')->orderBy('beneficiary_applications.id');
    }

    public static function submit(array $data): self
    {
        return DB::transaction(function () use ($data): self {
            $application = new self;
            $application->fill(collect($data)->only(['guardian_name', 'guardian_relationship', 'contact_number', 'preferred_contact', 'email', 'barangay', 'municipality', 'reason', 'submission_key'])->all());
            $application->reference = (string) Str::uuid();
            $application->status = 'pending_review';
            $application->recordApplicantActivity(now()->toImmutable());
            $application->save();
            DB::table('beneficiary_application_audits')->insert(['beneficiary_application_id' => $application->id, 'actor_id' => null, 'event' => 'submitted', 'status' => 'pending_review', 'created_at' => now()]);
            app(ApplicationEmailService::class)->record($application, 'received', 'received', 'Application received', 'Your application has been received and is pending review. Submission does not guarantee acceptance.');

            return $application;
        });
    }
}
