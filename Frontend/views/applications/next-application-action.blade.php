@php
    $director = auth()->user()->isProjectDirector();
    $status = $case?->status ?? $household?->status->value;
    $roundId = $case?->ppi_intake_round_id;
    $roundUrl = $director && $roundId ? route('intake-rounds.index', ['round' => $roundId]).'#round-'.$roundId : null;
    $caseUrl = $fromScreening && $case ? route('applications.show', $case) : '';
    $mayShortlist = $household && ! $roundId && $household->ppi_score !== null
        && in_array($household->status->value, ['submitted', 'under_review', 'assessment_complete'], true)
        && (! $case || in_array($status, ['under_review', 'for_assessment', 'needs_information', 'for_decision'], true));
    $mayAssign = $fromScreening ? $canAssign : (
        (! $household || $roundId) && in_array($status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true)
    );
    $needsGuardian = $status === 'orientation' && $household && ! $household->guardianReadyForApproval();

    [$nextTitle, $nextDescription, $nextLabel, $nextHref] = match (true) {
        $status === 'enrolled' && $canViewBeneficiary => ['Beneficiary enrolled', 'The official beneficiary record is ready.', 'Open beneficiary profile', route('beneficiaries.show', $beneficiary)],
        $status === 'enrolled' && $fromScreening && $case => ['Beneficiary enrolled', 'Open the case to see the enrollment details.', 'Open case', $caseUrl.'#next-application-action'],
        $status === 'enrolled' => ['Beneficiary enrolled', 'This case has completed enrollment.', null, null],
        in_array($status, ['closed', 'declined', 'withdrawn', 'did_not_pass_screening'], true) => ['Review complete', 'This application has no pending actions.', null, null],
        $status === 'waitlisted' => ['Waitlisted', 'The director can review waitlisted cases as part of intake planning.', null, null],
        $director && $status === 'orientation' && $case->orientation_consent !== 'consented' => ['Record orientation consent', 'The household must accept orientation before the director can finalize enrollment.', $roundUrl ? 'Open intake round' : null, $roundUrl],
        $needsGuardian && auth()->user()->can('verifyGuardian', $household) => ['Check guardian consent and verification', 'Both are required before this applicant can enroll.', 'Open guardian verification', '#application-guardian-verification'],
        $director && $status === 'orientation' && $case->verified_ppi_score === null => ['Waiting for a verified PPI score', 'The director can finalize enrollment after the household has a verified PPI score.', $roundUrl ? 'Open intake round' : null, $roundUrl],
        $director && $status === 'orientation' => ['Review enrollment in the intake round', 'Confirm the eligible households and available places before finalizing enrollment.', $roundUrl ? 'Open intake round' : null, $roundUrl],
        $director && $status === 'approved' => ['Complete enrollment', 'Complete the enrollment step to add the beneficiary to the registry.', 'Enroll beneficiary', route('applications.enrollment.create', $case)],
        $director && $mayShortlist => ['Select for initial shortlist', 'Add this household to an intake round to open the home-visit assessment.', 'Open initial shortlist', route('ppi-applications.index', ['queue' => 'shortlist'])],
        $director && $status === 'for_decision' => ['Review assessment', 'Read the caseworker’s findings and record the director decision.', 'Go to decision', $caseUrl.'#application-decision'],
        $director && $mayAssign && ! $case?->assigned_caseworker_id && $caseworkers->isEmpty() => ['Waiting for an eligible caseworker', 'An eligible caseworker must be available before this application can be assigned.', null, null],
        $director && $mayAssign && ! $case?->assigned_caseworker_id => ['Assign a caseworker', 'Choose who will assess this application.', 'Go to assignment', $fromScreening ? '#ppi-assignment' : '#application-review-controls'],
        $director && $status === 'needs_information' => ['Waiting for more information', 'The assigned caseworker will follow up and send the assessment for review.', null, null],
        $director && $case?->assigned_caseworker_id => ['Waiting for the assessment', 'The assigned caseworker will send their findings for your review.', null, null],
        ! $director && $household && ! $roundId => ['Waiting for the initial shortlist', 'The director must add the household to an intake round before the home visit can begin.', null, null],
        ! $director && $status === 'needs_information' => ['Follow up on requested information', $case->information_needed ?: 'Record the missing information before resubmitting the assessment.', 'Open assessment', $caseUrl.'#case-assessment'],
        ! $director && $status === 'for_assessment' && $household && ! $fromScreening && $appointments->firstWhere('cancelled_at', null) === null => ['Schedule the assessment visit', 'Confirm the visit with the household and record the appointment.', 'Open appointment form', '#case-appointment-form'],
        ! $director && $status === 'for_assessment' => ['Complete the assessment', 'Record your findings and submit the assessment for the director’s review.', 'Open assessment', $caseUrl.'#case-assessment'],
        ! $director && in_array($status, ['for_decision', 'orientation', 'approved'], true) => ['Waiting for the director', 'The director manages the decision and final enrollment.', null, null],
        $director && $household && ! $roundId => ['Waiting for shortlist eligibility', 'The household needs an eligible screening status and a PPI score to enter the shortlist.', null, null],
        default => ['Application review', 'Review the current status and case history.', null, null],
    };
@endphp

<section id="next-application-action" tabindex="-1" aria-labelledby="next-application-action-title" class="flex scroll-mt-20 flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 sm:flex-row sm:items-center sm:justify-between">
    <div class="min-w-0 space-y-1">
        <p class="text-sm font-medium text-zinc-600 dark:text-zinc-300">Next step</p>
        <h2 id="next-application-action-title" class="text-lg font-semibold">{{ $nextTitle }}</h2>
        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $nextDescription }}</p>
    </div>
    @if ($nextHref)
        <flux:button :href="$nextHref" variant="primary" class="self-start sm:shrink-0 sm:self-center">{{ $nextLabel }}</flux:button>
    @endif
</section>
