<?php

namespace App\Services;

use App\Enums\ApplicationStage;
use App\Enums\PpiApplicationStatus;
use App\Models\BeneficiaryApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ang daloy ng approval: caseworker ang nagpapasa, Director ang nagpapasya.
 *
 * Para saan: dito lang nagbabago ang status para sabay ang audit, notification, at enrollment.
 */
class ApplicationStageService
{
    public function __construct(
        private AccountNotificationService $notifications,
        private ApplicationEnrollment $enrollment,
        private PpiApplicationStatusService $intakeStatuses,
        private RetentionDueDate $retention,
        private ApplicationUndo $undo,
    ) {}

    /**
     * Older cases without a PPI form keep their manual decision form, so they get no choices here.
     *
     * @return list<ApplicationStage>
     */
    public function options(BeneficiaryApplication $application, User $user): array
    {
        if ($application->ppiApplication === null || $application->beneficiary_id !== null) {
            return [];
        }

        if ($user->can('viewAny', BeneficiaryApplication::class)) {
            return ApplicationStage::fromCase($application) === ApplicationStage::ForApproval
                ? [ApplicationStage::Approved, ApplicationStage::Declined, ApplicationStage::NeedsInformation]
                : [];
        }

        return $user->isEligibleCaseworker() && $application->assigned_caseworker_id === $user->id
            && in_array($application->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true)
            ? [ApplicationStage::InReview, ApplicationStage::NeedsInformation, ApplicationStage::ForApproval]
            : [];
    }

    /** @return list<string> */
    public function approvalWarnings(BeneficiaryApplication $application): array
    {
        return array_values(array_filter([
            $application->verified_ppi_score === null && blank($application->assessment_findings) ? 'No home-visit assessment is recorded.' : null,
            $application->ppiApplication?->guardianReadyForApproval() === false ? 'Guardian consent and verification are not complete.' : null,
        ]));
    }

    /**
     * What the status menu needs, for the table, the drawer, and the details page.
     *
     * @return array{stage: string, label: string, url: string, name: string, options: list<array{value: string, label: string, action: string}>, confirm: bool, warnings: list<string>}
     */
    public function menu(BeneficiaryApplication $application, User $user): array
    {
        $stage = ApplicationStage::fromCase($application);
        $options = $this->options($application, $user);
        $confirm = in_array(ApplicationStage::Approved, $options, true);
        $household = $application->ppiApplication;

        return [
            'stage' => $stage->value,
            'label' => $stage->label(),
            'url' => route('applications.status', $application, absolute: false),
            'name' => trim($household?->child_first_name.' '.$household?->child_last_name),
            'options' => array_map(fn (ApplicationStage $option): array => [
                'value' => $option->value, 'label' => $option->label(), 'action' => $option->directorAction(),
            ], $options),
            'confirm' => $confirm,
            'warnings' => $confirm ? $this->approvalWarnings($application) : [],
        ];
    }

    public function change(BeneficiaryApplication $application, ApplicationStage $stage, User $actor, ?string $note = null): BeneficiaryApplication
    {
        return DB::transaction(function () use ($application, $stage, $actor, $note): BeneficiaryApplication {
            $record = BeneficiaryApplication::query()->lockForUpdate()->findOrFail($application->id);
            abort_unless(in_array($stage, $this->options($record, $actor), true), 409, 'This application’s status has changed. Refresh and try again.');

            $director = $actor->can('viewAny', BeneficiaryApplication::class);
            if (! $director && ApplicationStage::fromCase($record) === $stage) {
                return $record;
            }

            $original = $record->getRawOriginal();
            match ($stage) {
                ApplicationStage::NeedsInformation => $this->needInformation($record, $note),
                ApplicationStage::Approved => $this->close($record, 'approved', $actor),
                ApplicationStage::Declined => $this->close($record, 'declined', $actor),
                default => $this->resume($record, $stage === ApplicationStage::ForApproval ? 'for_decision' : 'for_assessment'),
            };
            if ($note !== null && $stage === ApplicationStage::Declined) {
                $record->information_needed = $note;
            }
            $record->save();

            $auditId = DB::table('beneficiary_application_audits')->insertGetId([
                'beneficiary_application_id' => $record->id, 'actor_id' => $actor->id,
                'event' => $director ? 'director_'.$stage->value : 'status_changed', 'status' => $record->status, 'created_at' => now(),
            ]);

            // A decision by the Director is confirmed first and may enroll a child, so it has no Undo.
            $director ? $this->undo->forget() : $this->undo->remember($record, $original, $actor, $auditId);
            if ($stage === ApplicationStage::ForApproval) {
                $this->notifications->applicationReadyForReview($record, $actor, $auditId);
            } elseif ($director) {
                $this->notifications->applicationDecided($record, $stage, $auditId);
            }
            if ($stage === ApplicationStage::Approved) {
                $this->enrollment->enrollApproved($record, $actor);
            }

            return $record;
        }, 3);
    }

    private function resume(BeneficiaryApplication $record, string $status): void
    {
        $record->status = $status;
        $record->caseworker_review_status = 'in_review';
        if ($record->retention_classification === 'incomplete') {
            $record->retention_classification = null;
            $record->retention_due_at = null;
        }
    }

    private function needInformation(BeneficiaryApplication $record, ?string $note): void
    {
        $record->status = 'needs_information';
        $record->caseworker_review_status = 'needs_follow_up';
        $record->information_needed = $note ?? $record->information_needed;
        $record->startIncompleteRetention();
    }

    private function close(BeneficiaryApplication $record, string $status, User $director): void
    {
        $record->status = $status;
        $record->retention_classification = $status;
        $record->retention_due_at = $status === 'approved' ? null : $this->retention->calculate($status, now()->toImmutable());

        $intake = $record->ppiApplication;
        if ($intake !== null && $intake->status->canTransitionTo(PpiApplicationStatus::Closed)) {
            $this->intakeStatuses->transition($intake, PpiApplicationStatus::Closed, $director, ucfirst($status).' by the Director.');
        }
    }
}
