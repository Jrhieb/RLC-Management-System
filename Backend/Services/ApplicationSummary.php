<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\PpiHouseholdApplication;

/**
 * Ang mga detalye ng application, naka-grupo para sa drawer at details page.
 */
final class ApplicationSummary
{
    /** @return array<string, array<string, string|null>> */
    public static function sections(?BeneficiaryApplication $case, ?PpiHouseholdApplication $household): array
    {
        $submitted = $household?->submitted_at ?? $household?->created_at ?? $case?->created_at;
        $beneficiary = $case?->beneficiary_id ? Beneficiary::withTrashed()->find($case->beneficiary_id) : null;

        return [
            'Applicant' => [
                'Full name' => $household ? implode(' ', array_filter([
                    $household->child_first_name, $household->child_middle_name, $household->child_last_name, $household->child_suffix,
                ])) : null,
                'Sex' => $household ? ucfirst($household->child_sex) : null,
                'Date of birth' => $household?->child_date_of_birth?->format('M j, Y'),
                'Address' => $household?->complete_address,
                'Barangay' => $household->barangay ?? $case?->barangay,
                'Municipality' => $household->city_municipality ?? $case?->municipality,
            ],
            'Parent or guardian' => [
                'Name' => $case->guardian_name ?? $household?->guardian_name,
                'Relationship to child' => $household->guardian_relationship ?? $case?->guardian_relationship,
                'Contact number' => $case->contact_number ?? $household?->contact_number,
                'Email' => $household->email ?? $case?->email,
            ],
            'Application' => array_filter([
                'Reference No.' => $household->reference ?? $case?->reference,
                'Previous reference' => $household?->legacy_reference,
                'Beneficiary ID' => $beneficiary?->beneficiary_id,
                'Reason for applying' => $case?->reason,
            ]) + [
                'Submitted on' => $submitted?->timezone('Asia/Manila')->format('M j, Y'),
                'Assigned caseworker' => $case?->assignedCaseworker?->name,
                'PPI score' => $household?->ppi_score === null ? null : (string) $household->ppi_score,
            ],
        ];
    }
}
