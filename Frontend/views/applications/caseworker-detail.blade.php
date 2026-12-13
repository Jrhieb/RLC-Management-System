@php
    $ppi = $application->ppiApplication;
    $canAssess = in_array($application->status, ['for_assessment', 'needs_information'], true);
    $sourceForm = old('_work_section');
    $feedbackSection = session('application_section');
    $formErrors = session('errors', $errors);
    $contactMethods = ['phone' => 'Phone call', 'in_person' => 'In person', 'manual_email' => 'Manual email'];
    $contactOutcomes = ['reached' => 'Reached', 'no_answer' => 'No answer', 'unreachable' => 'Unreachable / invalid contact', 'follow_up_needed' => 'Follow-up needed'];
@endphp

<nav aria-label="Application sections" class="flex flex-wrap gap-x-6 gap-y-2 border-b border-zinc-200 pb-3 text-sm font-medium dark:border-zinc-700">
    <flux:link href="#case-assessment">Assessment</flux:link>
    <flux:link href="#case-contacts">Contacts &amp; appointments</flux:link>
    <flux:link href="#case-history">History</flux:link>
</nav>

@if (session('status') && ! $feedbackSection)
    <p role="status" class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
@endif
@if ($formErrors->any())
    <div role="alert" class="rounded-lg border border-red-300 p-3 text-sm text-red-800 dark:border-red-800 dark:text-red-200">
        <p class="font-semibold">Check the highlighted fields.</p>
        <ul class="mt-1 list-disc ps-5">
            @foreach ($formErrors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<section id="case-assessment" aria-labelledby="case-assessment-title" class="scroll-mt-20 space-y-5">
    <h2 id="case-assessment-title" class="text-xl font-semibold">Assessment</h2>
    @if ($feedbackSection === 'assessment')
        <p role="status" class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
    @endif
    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="min-w-0 space-y-5">
            @include('applications.caseworker-assessment')
        </div>
        <div class="min-w-0 space-y-5">
            <section class="space-y-3 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-5" aria-labelledby="case-household-title">
                <h3 id="case-household-title" class="font-semibold">Household details</h3>
                <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-2 text-sm [&_dt]:font-medium">
                    <dt>Parent or guardian</dt><dd>{{ $application->guardian_name }}</dd>
                    <dt>Contact number</dt><dd>{{ $application->contact_number }}</dd>
                    <dt>Email</dt><dd>{{ $application->email ?? 'Not provided' }}</dd>
                    <dt>Barangay</dt><dd>{{ $application->barangay }}</dd>
                    <dt>City or municipality</dt><dd>{{ $application->municipality }}</dd>
                    @if ($ppi)<dt>Address</dt><dd>{{ $ppi->complete_address }}</dd>@endif
                    <dt>Reason for applying</dt><dd class="whitespace-pre-line">{{ $application->reason }}</dd>
                </dl>
                @if ($ppi && $ppi->members->isNotEmpty())
                    <details>
                        <summary class="cursor-pointer text-sm font-medium">Household members</summary>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach ($ppi->members as $member)<li>{{ $member->name }} · {{ $member->relationship }}</li>@endforeach
                        </ul>
                    </details>
                @endif
                @if ($ppi && auth()->user()->can('view', $ppi))
                    <flux:link :href="route('ppi-applications.show', $ppi)">View PPI application</flux:link>
                @endif
                @if ($canViewBeneficiary)
                    <flux:link :href="route('beneficiaries.show', $beneficiary)">View enrolled beneficiary</flux:link>
                @endif
            </section>
            @if ($ppi)
                <div class="[&_select]:block [&_select]:w-full [&_select]:rounded-lg [&_select]:border [&_select]:border-zinc-300 [&_select]:bg-white [&_select]:p-2 [&_textarea]:block [&_textarea]:w-full [&_textarea]:rounded-lg [&_textarea]:border [&_textarea]:border-zinc-300 [&_textarea]:p-2 dark:[&_select]:border-zinc-600 dark:[&_select]:bg-zinc-800 dark:[&_textarea]:border-zinc-600">
                    @include('applications.guardian-verification')
                </div>
            @endif
        </div>
    </div>
</section>

<section id="case-contacts" aria-labelledby="case-contacts-title" class="scroll-mt-20 space-y-5 border-t border-zinc-200 pt-5 dark:border-zinc-700">
    <h2 id="case-contacts-title" class="text-xl font-semibold">Contacts &amp; appointments</h2>
    @include('applications.caseworker-contact-forms')
    @if ($ppi)
        @include('applications.ppi-communications', ['application' => $ppi])
    @endif
</section>

@include('applications.caseworker-history')

@if (in_array($application->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information', 'for_decision', 'orientation', 'waitlisted'], true))
    <details class="space-y-3 border-t border-zinc-200 pt-4 dark:border-zinc-700" @if ($errors->has('reason')) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Mark as Withdrawn</summary>
        <form method="post" action="{{ route('applications.withdraw', $application) }}" class="max-w-xl space-y-3">
            @csrf
            <flux:textarea name="reason" label="Reason" maxlength="500" required>{{ old('reason') }}</flux:textarea>
            <flux:button type="submit" variant="danger">Confirm withdrawal</flux:button>
        </form>
    </details>
@endif

<flux:link :href="route('applications.assigned')">Back to applications</flux:link>
