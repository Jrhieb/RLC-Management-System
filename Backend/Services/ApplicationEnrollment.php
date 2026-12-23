<?php

namespace App\Services;

use App\Models\Beneficiary;
use App\Models\BeneficiaryApplication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApplicationEnrollment
{
    public function enrollApproved(BeneficiaryApplication $application, User $actor, ?string $applicantName = null, ?string $applicantMessage = null): Beneficiary
    {
        $household = $application->ppiApplication;
        $name = $household === null ? trim($applicantName ?? '') : implode(' ', array_filter([
            $household->child_first_name, $household->child_middle_name, $household->child_last_name, $household->child_suffix,
        ]));
        if ($name === '' || mb_strlen($name) > 255) {
            throw ValidationException::withMessages([
                $household === null ? 'applicant_name' : 'selected' => 'A valid beneficiary full name is required for enrollment.',
            ]);
        }

        $beneficiaryId = PpiApplicationReferenceGenerator::beneficiaryId((string) $household?->reference)
            ?? 'APP-'.$application->id.'-'.substr(hash('sha256', $application->reference), 0, 12);
        if (Beneficiary::withTrashed()->where('beneficiary_id', $beneficiaryId)->exists()) {
            throw ValidationException::withMessages([
                'status' => "Beneficiary ID {$beneficiaryId} already belongs to another record. Change that record's ID, then approve again.",
            ]);
        }

        $beneficiary = new Beneficiary([
            'beneficiary_id' => $beneficiaryId,
            'sex' => $household?->child_sex,
            'full_name' => $name,
            'registered_at' => today('Asia/Manila'),
            'birthdate' => $household?->child_date_of_birth,
            'address' => $household?->complete_address,
            'guardian_name' => $application->guardian_name,
            'guardian_contact' => $application->contact_number,
            'status' => 'active',
        ]);
        $beneficiary->caseworker_id = $application->assigned_caseworker_id;
        abort_unless($beneficiary->save(), 500, 'Unable to save the beneficiary.');
        $this->link($application, $beneficiary, $actor, $applicantMessage);

        return $beneficiary;
    }

    public function link(BeneficiaryApplication $application, Beneficiary $beneficiary, User $actor, ?string $applicantMessage = null): void
    {
        $application->beneficiary_id = $beneficiary->id;
        $application->status = 'enrolled';
        abort_unless($application->save(), 500, 'Unable to save the enrollment.');
        DB::table('beneficiary_application_audits')->insert([
            'beneficiary_application_id' => $application->id,
            'actor_id' => $actor->id,
            'event' => 'enrolled',
            'status' => 'enrolled',
            'created_at' => now(),
        ]);
        app(ApplicationEmailService::class)->record(
            $application, 'enrollment_completed', 'enrollment_completed', 'Enrollment completed',
            trim("Your application has been enrolled in the RLCP program.\n\n".$applicantMessage), $actor->id,
        );
    }
}
