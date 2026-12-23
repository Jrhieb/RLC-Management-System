<?php

namespace App\Models;

use App\Enums\PpiApplicationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PpiHouseholdApplicationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Ang household application ng PPI — main record ng screening at review.
 *
 * Para saan: dito naka-link ang members, answers, status history, at guardian notices.
 * Paano: may reference at submission key para safe ang retries at duplicate checks.
 *
 * @property int $id
 * @property string $reference
 * @property string|null $legacy_reference
 * @property string $submission_key
 * @property string $household_key
 * @property int $ppi_scorecard_id
 * @property string $child_first_name
 * @property string|null $child_middle_name
 * @property string $child_last_name
 * @property string|null $child_suffix
 * @property string $child_sex
 * @property CarbonImmutable $child_date_of_birth
 * @property string $guardian_name
 * @property string $guardian_relationship
 * @property string $contact_number
 * @property string|null $email
 * @property string $barangay
 * @property string $city_municipality
 * @property string $complete_address
 * @property int|null $ppi_score
 * @property PpiApplicationStatus $status
 * @property string|null $guardian_delivery_status
 * @property int|null $beneficiary_application_id
 * @property CarbonImmutable|null $privacy_acknowledged_at
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $scored_at
 * @property CarbonImmutable|null $reviewed_at
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read PpiScorecard|null $scorecard
 * @property-read Collection<int, PpiHouseholdMember> $members
 * @property-read Collection<int, PpiApplicationAnswer> $answers
 * @property-read Collection<int, PpiApplicationStatusEvent> $statusEvents
 * @property-read Collection<int, PpiDirectorNotification> $directorNotifications
 * @property-read User|null $reviewer
 */
class PpiHouseholdApplication extends Model
{
    /** @use HasFactory<PpiHouseholdApplicationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'child_first_name',
        'child_middle_name',
        'child_last_name',
        'child_suffix',
        'child_sex',
        'child_date_of_birth',
        'guardian_name',
        'guardian_relationship',
        'contact_number',
        'email',
        'barangay',
        'city_municipality',
        'complete_address',
        'privacy_acknowledged_at',
    ];

    protected function casts(): array
    {
        return [
            'child_date_of_birth' => 'date',
            'ppi_score' => 'integer',
            'ppi_scorecard_id' => 'integer',
            'reviewed_by' => 'integer',
            'status' => PpiApplicationStatus::class,
            'privacy_acknowledged_at' => 'datetime',
            'guardian_consented_at' => 'datetime',
            'submitted_at' => 'datetime',
            'scored_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function requiresGuardianVerification(): bool
    {
        return $this->child_date_of_birth !== null
            && $this->child_date_of_birth->toDateString() > ($this->submitted_at ?? today())->copy()->subYearsNoOverflow(18)->toDateString();
    }

    public function guardianVerificationStatus(): string
    {
        return $this->getConnection()->table('ppi_guardian_verifications')
            ->where('ppi_household_application_id', $this->id)->latest('id')->value('status') ?? 'pending';
    }

    public function canAssignCaseworker(): bool
    {
        $case = $this->beneficiaryApplication;

        return in_array($this->status, [PpiApplicationStatus::Submitted, PpiApplicationStatus::UnderReview, PpiApplicationStatus::AssessmentComplete], true)
            && ($case === null || in_array($case->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true));
    }

    public function guardianReadyForApproval(): bool
    {
        return ! $this->requiresGuardianVerification()
            || ($this->guardian_consented_at !== null && $this->guardianVerificationStatus() === 'verified');
    }

    /** @return HasMany<PpiGuardianNotice, $this> */
    public function guardianNotices(): HasMany
    {
        return $this->hasMany(PpiGuardianNotice::class)->latest('id');
    }

    /** @return BelongsTo<PpiScorecard, $this> */
    public function scorecard(): BelongsTo
    {
        return $this->belongsTo(PpiScorecard::class, 'ppi_scorecard_id');
    }

    /** @return BelongsTo<BeneficiaryApplication, $this> */
    public function beneficiaryApplication(): BelongsTo
    {
        return $this->belongsTo(BeneficiaryApplication::class);
    }

    /** @return HasMany<PpiHouseholdMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(PpiHouseholdMember::class, 'ppi_household_application_id')->orderBy('position');
    }

    /** @return HasMany<PpiApplicationAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(PpiApplicationAnswer::class, 'ppi_household_application_id')
            ->orderBy('ppi_question_id');
    }

    /** @return HasMany<PpiApplicationStatusEvent, $this> */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(PpiApplicationStatusEvent::class, 'ppi_household_application_id')
            ->latest('created_at')
            ->latest('id');
    }

    /** @return HasMany<PpiDirectorNotification, $this> */
    public function directorNotifications(): HasMany
    {
        return $this->hasMany(PpiDirectorNotification::class, 'ppi_household_application_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeLowestScoreFirst(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN ppi_score IS NULL THEN 1 ELSE 0 END')
            ->orderBy('ppi_score')
            ->orderBy('submitted_at')
            ->orderBy('id');
    }

    /** @param Builder<static> $query */
    public function scopeReadyToShortlist(Builder $query): Builder
    {
        return $query->whereIn('status', [PpiApplicationStatus::Submitted, PpiApplicationStatus::UnderReview, PpiApplicationStatus::AssessmentComplete])
            ->whereNotNull('ppi_score')
            ->where(fn (Builder $candidates) => $candidates->whereNull('beneficiary_application_id')
                ->orWhereHas('beneficiaryApplication', fn (Builder $application) => $application
                    ->whereNull('ppi_intake_round_id')
                    ->whereIn('status', ['under_review', 'for_assessment', 'needs_information', 'for_decision'])));
    }

    /** @param Builder<static> $query */
    public function scopeNeedsAssignment(Builder $query): Builder
    {
        return $query->whereIn('status', [PpiApplicationStatus::Submitted, PpiApplicationStatus::UnderReview])
            ->whereHas('beneficiaryApplication', fn (Builder $application) => $application
                ->whereNotNull('ppi_intake_round_id')->whereNull('assigned_caseworker_id'));
    }
}
