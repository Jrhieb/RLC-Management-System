<?php

namespace App\Services;

use App\Enums\PpiApplicationStatus;
use App\Exceptions\DuplicatePpiHouseholdException;
use App\Models\PpiHouseholdApplication;
use App\Models\PpiScorecard;
use App\Support\PpiChildFingerprint;
use App\Support\PpiHouseholdKey;
use App\Support\PpiScoreResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Ang main pipeline ng PPI submission: duplicate check -> score -> save household + answers.
 *
 * Para saan: isang transaction para consistent ang application, members, at scoring.
 */
class PpiApplicationSubmissionService
{
    public function __construct(
        private PpiApplicationReferenceGenerator $references,
        private PpiApplicationStatusService $statuses,
        private PpiDirectorNotificationService $notifications,
        private PpiGuardianResultDelivery $delivery,
    ) {}

    /**
     * Ang submit pipeline — isang transaction para sabay ang application, answers, at review records.
     *
     * May duplicate guard: submission key at child cooldown; 'pag hit, existing record ang ibinabalik.
     *
     * @param  array<string, mixed>  $data
     * @return PpiHouseholdApplication|array{reapply_on: string, created: bool}
     */
    public function submit(array $data, PpiScorecard $scorecard, PpiScoreResult $score): PpiHouseholdApplication|array
    {
        $householdKey = PpiHouseholdKey::make(
            contactNumber: (string) $data['contact_number'],
            barangay: (string) $data['barangay'],
            cityMunicipality: (string) $data['city_municipality'],
            completeAddress: (string) $data['complete_address'],
        );

        $fingerprint = PpiChildFingerprint::make($data);
        try {
            return DB::transaction(function () use ($data, $scorecard, $score, $householdKey, $fingerprint): PpiHouseholdApplication|array {
                $submittedAt = now();
                $today = $submittedAt->toDateString();
                $cooldowns = DB::table('ppi_screening_cooldowns');
                // The primary key serializes submissions for a child, including the first one.
                $cooldowns->upsert(['child_fingerprint' => $fingerprint, 'expires_at' => $today], ['child_fingerprint'], ['child_fingerprint']);
                $cooldown = $cooldowns->where('child_fingerprint', $fingerprint);
                $expiresAt = $cooldown->lockForUpdate()->value('expires_at');
                $existing = PpiHouseholdApplication::withTrashed()->where('submission_key', $data['submission_key'])->first();
                if ($existing !== null) {
                    if ($expiresAt <= $today) {
                        $cooldown->delete();
                    }

                    return $existing;
                }
                if ($expiresAt > $today) {
                    return ['reapply_on' => $expiresAt, 'created' => false];
                }
                if ($this->hasPendingApplication($fingerprint)) {
                    throw new DuplicatePpiHouseholdException;
                }
                // Kapag lampas sa cutoff, reapplication date lang ang sine-save para sa child fingerprint.
                if ($score->score > (int) config('ppi.passing_score')) {
                    $expiresAt = $submittedAt->copy()->addDays(30)->toDateString();
                    $cooldown->update(['expires_at' => $expiresAt]);

                    return ['reapply_on' => $expiresAt, 'created' => true];
                }
                $cooldown->delete();
                $application = new PpiHouseholdApplication;
                $application->fill(Arr::only($data, [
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
                ]));
                $application->reference = $this->references->generate();
                $application->submission_key = (string) $data['submission_key'];
                $application->household_key = $householdKey;
                $application->child_fingerprint = $fingerprint;
                $application->contact_preference = $data['contact_preference'] ?? null;
                $application->ppi_scorecard_id = $scorecard->id;
                $application->ppi_score = $score->score;
                $application->status = PpiApplicationStatus::Submitted;
                $application->guardian_delivery_status = 'pending';
                $application->privacy_acknowledged_at = $submittedAt;
                $application->privacy_notice_version = $data['privacy_notice_version'];
                if (isset($data['guardian_consent'])) {
                    $application->guardian_consented_at = $submittedAt;
                    $application->guardian_consent_notice_version = $data['privacy_notice_version'];
                }
                $application->submitted_at = $submittedAt;
                $application->scored_at = $submittedAt;
                $application->save();

                // Sine-save ang points per answer para ma-review ang breakdown gamit ang scorecard version ng submission.
                foreach ($score->answers as $answer) {
                    $application->answers()->create([
                        'ppi_question_id' => $answer->questionId,
                        'ppi_answer_option_id' => $answer->optionId,
                        'points_awarded' => $answer->points,
                    ]);
                }

                foreach (array_values($data['household_members'] ?? []) as $position => $member) {
                    $application->members()->create([
                        'name' => $member['name'],
                        'relationship' => $member['relationship'] ?? null,
                        'monthly_income' => $member['monthly_income'] ?? null,
                        'position' => $position + 1,
                    ]);
                }

                $this->statuses->recordSubmission($application);
                $this->notifications->recordNewApplication($application);
                $this->delivery->record($application, 'receipt');

                return $application;
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $exception) {
            // Kapag nagsabay ang retries, ibalik ang application na na-save na para sa submission key.
            $existingSubmission = PpiHouseholdApplication::withTrashed()
                ->where('submission_key', (string) $data['submission_key'])
                ->first();

            if ($existingSubmission !== null) {
                return $existingSubmission;
            }

            throw $exception;
        }
    }

    private function hasPendingApplication(string $fingerprint): bool
    {
        return PpiHouseholdApplication::query()->where('child_fingerprint', $fingerprint)
            ->where(function (Builder $query): void {
                $query->where(function (Builder $unassigned): void {
                    $unassigned->whereNull('beneficiary_application_id')
                        ->whereIn('status', [PpiApplicationStatus::Submitted->value, PpiApplicationStatus::UnderReview->value]);
                })->orWhereHas('beneficiaryApplication', fn (Builder $case) => $case->whereIn('status', [
                    'under_review', 'for_assessment', 'needs_information', 'for_decision', 'orientation',
                ]));
            })->exists();
    }
}
