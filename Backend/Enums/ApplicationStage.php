<?php

namespace App\Enums;

use App\Models\BeneficiaryApplication;

/**
 * Ang status ng application na nakikita ng staff, mula Submitted hanggang Approved.
 *
 * Para saan: iisang pinagkukunan ng label at kulay ng table, drawer, at details page.
 */
enum ApplicationStage: string
{
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case NeedsInformation = 'needs_information';
    case ForApproval = 'for_approval';
    case Approved = 'approved';
    case Declined = 'declined';
    case Closed = 'closed';

    public static function fromCase(BeneficiaryApplication $application): self
    {
        return self::fromCaseStatus($application->status);
    }

    public static function fromCaseStatus(string $status): self
    {
        return match ($status) {
            'pending_review' => self::Submitted,
            'needs_information' => self::NeedsInformation,
            'for_decision', 'orientation', 'waitlisted' => self::ForApproval,
            'approved', 'enrolled' => self::Approved,
            'declined' => self::Declined,
            'closed', 'withdrawn' => self::Closed,
            default => self::InReview,
        };
    }

    public static function fromIntake(PpiApplicationStatus $status): self
    {
        return match ($status) {
            PpiApplicationStatus::Submitted => self::Submitted,
            PpiApplicationStatus::UnderReview, PpiApplicationStatus::AssessmentComplete => self::InReview,
            PpiApplicationStatus::DidNotPassScreening => self::Declined,
            PpiApplicationStatus::Closed => self::Closed,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::InReview => 'In review',
            self::NeedsInformation => 'Needs information',
            self::ForApproval => 'For approval',
            self::Approved => 'Approved',
            self::Declined => 'Declined',
            self::Closed => 'Closed',
        };
    }

    /** What the Director's choice is called in the menu; caseworkers see the plain label. */
    public function directorAction(): string
    {
        return match ($this) {
            self::Approved => 'Approve',
            self::Declined => 'Decline',
            self::NeedsInformation => 'Return to caseworker',
            default => $this->label(),
        };
    }
}
