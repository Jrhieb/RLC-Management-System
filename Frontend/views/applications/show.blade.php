{{-- Magkasama rito ang detalye ng application at ang actions na available sa kasalukuyang stage. --}}
<x-layouts::app :title="__('Application details')">
    <div class="mx-auto min-w-0 max-w-screen-2xl space-y-5 break-words [&_form]:grid [&_form]:gap-2 [&_input]:max-w-full [&_select]:max-w-full [&_textarea]:w-full [&_button]:w-fit [&_button]:rounded-lg [&_button]:border [&_button]:px-4 [&_button]:py-2">
        @include('applications.workspace-detail-header', [
            'backUrl' => route(auth()->user()->isProjectDirector() ? 'applications.index' : 'applications.assigned'),
            'recordStatus' => $application->status,
            'recordReference' => $application->contactReference(),
            'recordName' => $application->guardian_name,
            'recordBarangay' => $application->barangay,
            'recordDate' => $application->ppiApplication?->submitted_at ?? $application->created_at,
            'recordScore' => $application->ppiApplication?->ppi_score,
            'recordCaseworker' => $application->assignedCaseworker?->name,
        ])
        @if ($application->ppiApplication && auth()->user()->can('view', $application->ppiApplication))
            <a class="underline" href="{{ route('ppi-applications.show', $application->ppiApplication) }}">View PPI application</a>
        @endif
        @if ($application->ppiApplication)
            @include('applications.guardian-verification', ['ppi' => $application->ppiApplication])
        @endif
        @if (in_array($application->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information', 'for_decision', 'orientation', 'waitlisted'], true))
            <details>
                <summary>Mark as Withdrawn</summary>
                <form method="post" action="{{ route('applications.withdraw', $application) }}">
                    @csrf
                    <label>Reason <textarea name="reason" required maxlength="500"></textarea></label>
                    <flux:button type="submit">Confirm withdrawal</flux:button>
                </form>
            </details>
        @endif
        @if ($application->status === 'enrolled' && auth()->user()->isProjectDirector())
            <details>
                <summary>Record or correct official program exit</summary>
                <form method="post" action="{{ route('applications.program-exit', $application) }}">
                    @csrf
                    <label>Official exit date <input name="official_exit_date" type="date" required value="{{ old('official_exit_date', substr((string) $application->program_exited_at, 0, 10)) }}"></label>
                    <label>Reason <textarea name="reason" required maxlength="500"></textarea></label>
                    <flux:button type="submit">Save official exit date</flux:button>
                </form>
            </details>
        @endif
        @if ($application->status === 'approved' && auth()->user()->isProjectDirector())
            <flux:link :href="route('applications.enrollment.create', $application)">Enroll beneficiary</flux:link>
        @elseif ($canViewBeneficiary)
            <flux:link :href="route('beneficiaries.show', $beneficiary)">View enrolled beneficiary</flux:link>
        @endif
        <section aria-label="Application review controls" class="grid gap-4 sm:grid-cols-2 [&_form]:rounded-xl [&_form]:border [&_form]:border-zinc-200 [&_form]:p-4 dark:[&_form]:border-zinc-700">
        @php
            $isDirector = auth()->user()->isProjectDirector();
            $isAssignedCaseworker = auth()->user()->isEligibleCaseworker() && $application->assigned_caseworker_id === auth()->id();
            $reviewOptions = match (true) {
                $isDirector && $application->assigned_caseworker_id === null && isset(\App\Models\BeneficiaryApplication::SCREENING_STATUSES[$application->status])
                    => \App\Models\BeneficiaryApplication::SCREENING_STATUSES,
                ($isDirector || $isAssignedCaseworker) && $application->assigned_caseworker_id !== null && in_array($application->status, ['for_assessment', 'needs_information'], true)
                    => \App\Models\BeneficiaryApplication::CASEWORKER_REVIEW_STATUSES,
                default => [],
            };
            $reviewStatus = $application->assigned_caseworker_id === null ? $application->status : $application->caseworkerReviewStatus();
        @endphp
        @if ($reviewOptions)
            <form method="POST" action="{{ route('applications.review', $application) }}" class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                @csrf
                <flux:select name="review_status" label="Review status">
                    @foreach ($reviewOptions as $value => $label)
                        <flux:select.option :value="$value" :selected="$reviewStatus === $value">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button type="submit">Save review status</flux:button>
            </form>
        @endif
        @if ($application->ppiApplication && ! $application->ppi_intake_round_id && auth()->user()->isProjectDirector())
            <a class="underline" href="{{ route('ppi-applications.index', ['queue' => 'shortlist']) }}">Choose household for initial shortlist</a>
        @elseif (auth()->user()->isProjectDirector() && in_array($application->status, ['pending_review', 'under_review', 'for_assessment', 'needs_information'], true))
            <form method="POST" action="{{ route('applications.assign', $application) }}">@csrf
                <flux:select name="caseworker_id" label="Assigned caseworker" required>
                    <flux:select.option value="">Choose a caseworker</flux:select.option>
                    @foreach ($caseworkers as $caseworker)
                        <flux:select.option :value="$caseworker->id" :selected="$application->assigned_caseworker_id === $caseworker->id">{{ $caseworker->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:button type="submit">Save assignment</flux:button>
            </form>
        @endif
        </section>
        <div class="grid gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
        <h2 class="mb-3 text-lg font-semibold">Household details</h2>
        <dl class="grid grid-cols-[minmax(0,2fr)_minmax(0,3fr)] gap-2 text-sm [&_dt]:font-medium">
            <dt>Parent or guardian</dt><dd>{{ $application->guardian_name }}</dd>
            <dt>Contact number</dt><dd>{{ $application->contact_number }}</dd>
            <dt>Email</dt><dd>{{ $application->email ?? 'Not provided' }}</dd>
            <dt>Barangay</dt><dd>{{ $application->barangay }}</dd>
            <dt>City or municipality</dt><dd>{{ $application->municipality }}</dd>
            <dt>Reason for applying</dt><dd>{{ $application->reason }}</dd>
        </dl>
        </section>
        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="mb-3 text-lg font-semibold">Review history</h2>
            <ol class="space-y-3 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700">
                @forelse ($history as $event)
                    <li>
                        <p class="font-medium">{{ \Illuminate\Support\Str::headline($event->event) }}</p>
                        @if ($event->actor_name)<p>{{ $event->actor_name }}</p>@endif
                        <p>{{ \App\Services\ApplicationWorkspace::label($event->status) }} · {{ \Carbon\CarbonImmutable::parse($event->created_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT</p>
                    </li>
                @empty
                    <li>No review history yet.</li>
                @endforelse
            </ol>
        </section>
        </div>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<div role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        @if ($application->ppiApplication)
            <section class="space-y-2 rounded-xl border p-4">
                <h2 class="text-lg font-semibold">Household visit</h2>
                <p>{{ $application->ppiApplication->child_first_name }} {{ $application->ppiApplication->child_last_name }} &middot; {{ $application->ppiApplication->complete_address }}</p>
                <p>Original PPI score <strong>{{ $application->ppiApplication->ppi_score }}</strong> &middot; Verified PPI score <strong>{{ $application->verified_ppi_score ?? 'Pending verification' }}</strong></p>
                @if ($application->verified_answers && $application->verified_ppi_score !== null)
                    @php $verifiedOptions = collect($application->verified_answers)->pluck('option_id', 'question_id'); @endphp
                    <details><summary>Compare submitted and verified answers</summary>
                        <ol class="list-decimal space-y-3 ps-5">
                            @foreach ($application->ppiApplication->scorecard->questions()->with('options')->get() as $question)
                                @php $submitted = $application->ppiApplication->answers->firstWhere('ppi_question_id', $question->id); @endphp
                                <li><strong>{{ $question->prompt }}</strong>
                                    <p>Submitted: {{ $question->options->find($submitted?->ppi_answer_option_id)?->label ?? 'Unavailable' }}</p>
                                    <p>Verified: {{ $question->options->find($verifiedOptions->get($question->id))?->label ?? 'Unavailable' }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
                @foreach ($application->ppiApplication->members as $member)
                    <p>{{ $member->name }} &middot; {{ $member->relationship }}</p>
                @endforeach
            </section>
            @includeIf('applications.ppi-communications', ['application' => $application->ppiApplication])
        @endif
        @if ($application->assessment_findings)
            <h2>Assessment findings</h2><p>{{ $application->assessment_findings }}</p>
            <h2>Recommendation</h2><p>{{ $application->assessment_recommendation }}</p>
        @endif
        @if ($application->information_needed)
            <h2>Information needed</h2><p>{{ $application->information_needed }}</p>
        @endif
        @if (auth()->user()->isEligibleCaseworker() && $application->assigned_caseworker_id === auth()->id() && in_array($application->status, ['for_assessment', 'needs_information'], true))
            <form method="POST" action="{{ route('applications.assess', $application) }}">@csrf
                @if ($application->ppiApplication)
                    @php
                        $savedAnswers = collect($application->verified_answers ?? [])->keyBy('question_id');
                        $originalAnswers = $application->ppiApplication->answers->keyBy('ppi_question_id');
                    @endphp
                    <fieldset class="space-y-4"><legend class="font-semibold">Verify household answers</legend>
                    @foreach ($application->ppiApplication->scorecard->questions()->with('options')->get() as $question)
                        <div><label class="block" for="answer-{{ $question->id }}">{{ $question->position }}. {{ $question->prompt }}</label>
                            <small>Submitted answer: {{ $originalAnswers->get($question->id)?->option?->label ?? 'Unavailable' }}</small>
                            <input type="hidden" name="answers[{{ $loop->index }}][question_id]" value="{{ $question->id }}">
                            <select class="block w-full rounded border p-2" id="answer-{{ $question->id }}" name="answers[{{ $loop->index }}][option_id]" required>
                                <option value="">Select verified answer</option>
                                @foreach ($question->options as $option)
                                    <option value="{{ $option->id }}" @selected(old("answers.{$loop->parent->index}.option_id", $savedAnswers->get($question->id)['option_id'] ?? null) == $option->id)>{{ $option->label }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    </fieldset>
                @endif
                <label for="findings">Assessment findings</label><textarea id="findings" name="findings" required maxlength="10000">{{ old('findings', $application->assessment_findings) }}</textarea>
                <label for="recommendation">Recommendation</label><textarea id="recommendation" name="recommendation" required maxlength="5000">{{ old('recommendation', $application->assessment_recommendation) }}</textarea>
                @if ($application->ppiApplication)<button type="submit" formnovalidate name="draft" value="1">Save draft</button>@endif
                <button type="submit">Submit for director approval</button>
            </form>
            @if ($application->status === 'for_assessment')
                <form method="POST" action="{{ route('applications.information', $application) }}">@csrf
                    <label for="information_findings">Information needed</label><textarea id="information_findings" name="findings" required maxlength="10000"></textarea>
                    @if ($application->preferred_contact === 'email')
                        <label for="information_applicant_message">Information requested and how to respond (sent to applicant)</label><textarea id="information_applicant_message" name="applicant_message" required maxlength="3000">{{ old('applicant_message') }}</textarea>
                    @endif
                    <button type="submit">Record information needed</button>
                </form>
            @endif
        @endif
        @if (auth()->user()->isProjectDirector() && $application->ppiApplication && $application->status === 'for_decision')
            <form method="post" action="{{ route('applications.ppi-decision', $application) }}" class="space-y-3 rounded-xl border p-4">@csrf
                <h2 class="text-lg font-semibold">Review assessment</h2>
                <label class="block">Decision<select name="decision" required><option value="">Choose a decision</option><option value="return">Return for clarification</option><option value="orientation">Select for orientation</option><option value="close">Close application</option></select></label>
                <a class="underline" href="{{ route('intake-rounds.index') }}">Manage intake rounds</a>
                <label class="block">Clarification or closure reason<textarea class="block w-full" name="note" maxlength="3000"></textarea></label>
                <button type="submit">Save decision</button>
            </form>
        @elseif (auth()->user()->isProjectDirector() && $application->status === 'for_decision')
            <form method="POST" action="{{ route('applications.decide', $application) }}">@csrf
                <label for="decision">Director decision</label><select id="decision" name="decision" required><option value="">Choose a decision</option><option value="approved">Approve</option><option value="waitlisted">Waitlist</option><option value="declined">Decline</option></select>
                <flux:input name="applicant_name" label="Beneficiary full name (required for approval)" :value="old('applicant_name')" maxlength="255" />
                @if ($application->preferred_contact === 'email')
                    <label for="decision_applicant_message">Applicant-facing explanation or next steps (required for approval or decline)</label><textarea id="decision_applicant_message" name="applicant_message" maxlength="3000">{{ old('applicant_message') }}</textarea>
                @endif
                <button type="submit">Record decision</button>
            </form>
            <p>Approval creates the beneficiary profile and keeps the assigned caseworker.</p>
        @endif
        <section aria-labelledby="appointments-title">
            <h2 id="appointments-title">Assessment appointments</h2>
            @php($activeAppointment = $appointments->firstWhere('cancelled_at', null))
            @php($maySchedule = ! $application->ppiApplication || (auth()->user()->isEligibleCaseworker() && (int) $application->assigned_caseworker_id === auth()->id() && in_array($application->status, ['for_assessment', 'needs_information'], true)))
            @foreach ($appointments as $appointment)
                <p>{{ \Illuminate\Support\Carbon::parse($appointment->scheduled_at, 'UTC')->timezone('Asia/Manila')->format('M d, Y g:i A') }} — {{ $appointment->location_or_method }}</p>
                <p>{{ $appointment->instructions }} @if ($appointment->cancelled_at) (Cancelled or replaced) @endif</p>
            @endforeach
            @if ($maySchedule)
            <form method="POST" action="{{ route('applications.appointments.store', $application) }}">@csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                @if ($application->ppiApplication && $activeAppointment)
                    <input type="hidden" name="action" value="reschedule">
                    <input type="hidden" name="appointment_id" value="{{ $activeAppointment->id }}">
                @endif
                <label for="scheduled_at">Confirmed date and time (Philippine time)</label><input id="scheduled_at" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" required>
                <label for="location_or_method">Location or method</label><input id="location_or_method" name="location_or_method" value="{{ old('location_or_method') }}" maxlength="255" required>
                <label for="appointment_instructions">Applicant instructions</label><textarea id="appointment_instructions" name="instructions" maxlength="3000" required>{{ old('instructions') }}</textarea>
                <label><input type="checkbox" name="confirmed" value="1" required> I confirm these appointment details.</label>
                <button type="submit">{{ $application->ppiApplication && $activeAppointment ? 'Reschedule appointment' : 'Save confirmed appointment' }}</button>
            </form>
                @if ($application->ppiApplication && $activeAppointment)
                    <form method="POST" action="{{ route('applications.appointments.store', $application) }}">@csrf
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="appointment_id" value="{{ $activeAppointment->id }}">
                        <label><input type="checkbox" name="confirmed" value="1" required> I confirm cancellation of this appointment.</label>
                        <button type="submit">Cancel appointment</button>
                    </form>
                @endif
            @endif
        </section>
        <section aria-labelledby="email-history-title">
            <h2 id="email-history-title">Applicant email status</h2>
            @forelse ($emails as $email)
                <p>{{ $email->subject }}: {{ ucfirst($email->status) }} @if ($email->status === 'accepted') ({{ $email->delivery_confirmed_at ? 'recipient-reported receipt recorded' : 'accepted by provider; delivery not confirmed' }}) @elseif (in_array($email->status, ['uncertain', 'sending'], true)) (check the provider before taking further action) @endif</p>
                @if ($email->status === 'failed')
                    <form method="POST" action="{{ route('applications.emails.retry', [$application, $email->id]) }}">@csrf<button type="submit">Retry email</button></form>
                @endif
                @if ($email->status === 'accepted' && ! $email->delivery_confirmed_at)
                    <form method="POST" action="{{ route('applications.emails.receipt', [$application, $email->id]) }}">@csrf<label><input type="checkbox" name="recipient_confirmed" value="1" required> The recipient confirmed they received this email.</label><button type="submit">Record receipt</button></form>
                @endif
            @empty <p>No applicant emails recorded.</p> @endforelse
        </section>
        <section aria-labelledby="contact-log-title">
            <h2 id="contact-log-title">Private contact history</h2>
            @forelse ($contacts as $contact)
                <article>
                    <p>{{ \Illuminate\Support\Carbon::parse($contact->contact_at, 'UTC')->timezone('Asia/Manila')->format('M d, Y g:i A') }} · {{ $contact->actor_name ?? 'Former staff member' }}</p>
                    <p>{{ str_replace('_', ' ', ucfirst($contact->method)) }} · {{ str_replace('_', ' ', ucfirst($contact->outcome)) }}</p>
                    <p>{{ $contact->summary }}</p>
                    @if ($contact->follow_up_on)<p>Follow-up: {{ $contact->follow_up_on }}</p>@endif
                    @if ($contact->private_notes)<p>Private notes: {{ $contact->private_notes }}</p>@endif
                </article>
            @empty <p>No contacts recorded.</p> @endforelse
            <form method="POST" action="{{ route('applications.contacts.store', $application) }}">@csrf
                <h3>Record a manual contact</h3>
                <p>Do not include passwords, verification codes, reset links, call recordings, or unnecessary sensitive information.</p>
                <label for="contact_at">Contact date and time (Philippine time)</label><input id="contact_at" name="contact_at" type="datetime-local" required value="{{ old('contact_at') }}">
                <label for="contact_method">Method</label><select id="contact_method" name="method" required><option value="">Choose method</option><option value="phone">Phone call</option><option value="in_person">In person</option><option value="manual_email">Manual email</option></select>
                <label for="contact_outcome">Outcome</label><select id="contact_outcome" name="outcome" required><option value="">Choose outcome</option><option value="reached">Reached</option><option value="no_answer">No answer</option><option value="unreachable">Unreachable / invalid contact</option><option value="follow_up_needed">Follow-up needed</option></select>
                <label for="contact_summary">Brief summary</label><textarea id="contact_summary" name="summary" maxlength="1000" required>{{ old('summary') }}</textarea>
                <label for="follow_up_on">Next follow-up date (optional)</label><input id="follow_up_on" name="follow_up_on" type="date" value="{{ old('follow_up_on') }}">
                <label for="contact_notes">Private staff notes (optional)</label><textarea id="contact_notes" name="private_notes" maxlength="5000">{{ old('private_notes') }}</textarea>
                <button type="submit">Record contact</button>
            </form>
        </section>
        <flux:link :href="auth()->user()->isProjectDirector() ? route('applications.index') : route('applications.assigned')">Back to applications</flux:link>
    </div>
</x-layouts::app>
