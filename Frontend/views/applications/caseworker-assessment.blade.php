<section class="space-y-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-5" aria-labelledby="case-review-title">
    <h3 id="case-review-title" class="font-semibold">Review progress</h3>
    @if ($canAssess)
        <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.review', $application) }}#case-review-title" class="grid items-end gap-3 sm:grid-cols-[minmax(0,18rem)_auto] sm:justify-start">
            @csrf
            <flux:select name="review_status" label="Review status">
                @foreach (\App\Models\BeneficiaryApplication::CASEWORKER_REVIEW_STATUSES as $value => $label)
                    <flux:select.option :value="$value" :selected="old('review_status', $application->caseworkerReviewStatus()) === $value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit">Save review status</flux:button>
        </form>
    @endif
    @if ($ppi)
        <dl class="flex flex-wrap gap-x-8 gap-y-2 text-sm">
            <div><dt class="text-zinc-600 dark:text-zinc-300">Original PPI score</dt><dd class="font-semibold">{{ $ppi->ppi_score }}</dd></div>
            <div><dt class="text-zinc-600 dark:text-zinc-300">Verified PPI score</dt><dd class="font-semibold">{{ $application->verified_ppi_score ?? 'Pending verification' }}</dd></div>
        </dl>
    @elseif (! $canAssess && ! $application->assessment_findings)
        <p class="text-sm text-zinc-600 dark:text-zinc-300">Assessment is unavailable at this stage.</p>
    @endif
    @if ($application->information_needed)
        <div class="border-t border-zinc-200 pt-3 text-sm dark:border-zinc-700">
            <h4 class="font-semibold">Information needed</h4>
            <p class="whitespace-pre-line">{{ $application->information_needed }}</p>
        </div>
    @endif
</section>

@if ($feedbackSection === 'assessment-form' && ! $canAssess)
    <p id="case-assessment-form" role="status" data-rlc-toast class="scroll-mt-20 rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
@endif
@if ($feedbackSection === 'information' && $application->status !== 'for_assessment')
    <p role="status" data-rlc-toast class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
@endif
@if ($canAssess)
    <section id="case-assessment-form" class="scroll-mt-20 space-y-4 rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900 sm:p-5" aria-labelledby="case-findings-title">
        <h3 id="case-findings-title" class="font-semibold">Assessment form</h3>
        @if ($feedbackSection === 'assessment-form')
            <p role="status" data-rlc-toast class="rounded-lg bg-zinc-100 p-3 text-sm dark:bg-zinc-800">{{ session('status') }}</p>
        @endif
        <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.assess', $application) }}#case-assessment-form" class="space-y-4">
            @csrf
            <input type="hidden" name="_work_section" value="assessment">
            @if ($ppi)
                @php
                    $savedAnswers = collect($application->verified_answers ?? [])->keyBy('question_id');
                    $originalAnswers = $ppi->answers->keyBy('ppi_question_id');
                @endphp
                <fieldset class="space-y-3">
                    <legend class="mb-1 text-sm font-semibold">Verify household answers</legend>
                    @foreach ($ppi->scorecard->questions()->with('options')->get() as $question)
                        @php($answerIndex = $loop->index)
                        <div class="space-y-1 border-b border-zinc-200 pb-3 dark:border-zinc-700">
                            <input type="hidden" name="answers[{{ $answerIndex }}][question_id]" value="{{ $question->id }}">
                            <flux:select :label="$question->position.'. '.$question->prompt" :name="'answers['.$answerIndex.'][option_id]'" required>
                                <flux:select.option value="">Select verified answer</flux:select.option>
                                @foreach ($question->options as $option)
                                    <flux:select.option :value="$option->id" :selected="old('answers.'.$answerIndex.'.option_id', $savedAnswers->get($question->id)['option_id'] ?? null) == $option->id">{{ $option->label }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">Submitted answer: {{ $originalAnswers->get($question->id)?->option?->label ?? 'Unavailable' }}</p>
                            @error('answers.'.$answerIndex.'.option_id')<p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                            @error('answers.'.$answerIndex.'.question_id')<p class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <flux:error name="answers" />
                </fieldset>
            @endif
            <flux:textarea name="findings" label="Assessment findings" maxlength="10000" required>{{ $sourceForm === 'information' ? $application->assessment_findings : old('findings', $application->assessment_findings) }}</flux:textarea>
            <flux:textarea name="recommendation" label="Recommendation" maxlength="5000" required>{{ old('recommendation', $application->assessment_recommendation) }}</flux:textarea>
            <div class="flex flex-wrap gap-2">
                <flux:button type="submit" variant="primary">Submit for director approval</flux:button>
                @if ($ppi)<flux:button type="submit" name="draft" value="1" formnovalidate>Save draft</flux:button>@endif
            </div>
        </form>
    </section>
    @if ($application->status === 'for_assessment')
        <details class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 sm:p-5" @if ($sourceForm === 'information') open @endif>
            <summary class="cursor-pointer font-medium">Request more information</summary>
            <form data-rlc-form="{{ auth()->id() }}" method="post" action="{{ route('applications.information', $application) }}#case-assessment" class="space-y-3">
                @csrf
                <input type="hidden" name="_work_section" value="information">
                <flux:textarea name="findings" label="Information needed" maxlength="10000" required>{{ $sourceForm === 'information' ? old('findings') : '' }}</flux:textarea>
                @if ($application->preferred_contact === 'email')
                    <flux:textarea name="applicant_message" label="Information requested and how to respond (sent to applicant)" maxlength="3000" required>{{ old('applicant_message') }}</flux:textarea>
                @endif
                <flux:button type="submit">Record information needed</flux:button>
            </form>
        </details>
    @endif
@elseif ($application->assessment_findings || $application->assessment_recommendation)
    <section class="space-y-2 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 sm:p-5" aria-labelledby="case-findings-title">
        <h3 id="case-findings-title" class="font-semibold">Assessment findings</h3>
        <p class="whitespace-pre-line text-sm">{{ $application->assessment_findings ?: 'No findings recorded.' }}</p>
        <h4 class="font-semibold">Recommendation</h4>
        <p class="whitespace-pre-line text-sm">{{ $application->assessment_recommendation ?: 'No recommendation recorded.' }}</p>
    </section>
@endif

@if ($ppi && $application->verified_answers && $application->verified_ppi_score !== null)
    @php($verifiedOptions = collect($application->verified_answers)->pluck('option_id', 'question_id'))
    <details class="space-y-3 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700 sm:p-5">
        <summary class="cursor-pointer font-medium">Compare submitted and verified answers</summary>
        <ol class="list-decimal space-y-3 ps-5 text-sm">
            @foreach ($ppi->scorecard->questions()->with('options')->get() as $question)
                @php($submitted = $ppi->answers->firstWhere('ppi_question_id', $question->id))
                <li>
                    <strong>{{ $question->prompt }}</strong>
                    <p>Submitted: {{ $question->options->find($submitted?->ppi_answer_option_id)?->label ?? 'Unavailable' }}</p>
                    <p>Verified: {{ $question->options->find($verifiedOptions->get($question->id))?->label ?? 'Unavailable' }}</p>
                </li>
            @endforeach
        </ol>
    </details>
@endif
