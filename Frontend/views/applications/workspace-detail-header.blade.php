@php
    $statusMenu = $case
        ? app(\App\Services\ApplicationStageService::class)->menu($case, auth()->user())
        : ['stage' => ($intakeStage = \App\Enums\ApplicationStage::fromIntake($household->status))->value, 'label' => $intakeStage->label(), 'options' => []];
    $steps = ['submitted' => 'Submitted', 'in_review' => 'In review', 'for_approval' => 'For approval', 'approved' => 'Approved'];
    $currentStep = array_search($statusMenu['stage'] === 'needs_information' ? 'in_review' : $statusMenu['stage'], array_keys($steps), true);
@endphp
<header class="space-y-4">
    <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-sm">
        <flux:link :href="$backUrl">Applications</flux:link>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Application details</span>
    </nav>
    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold tracking-tight">{{ $recordName }}</h1>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">Reference No. {{ $recordReference }}</p>
        </div>
        <div data-application-status="{{ json_encode($statusMenu, JSON_THROW_ON_ERROR) }}">
            <span class="rlcp-status" data-stage="{{ $statusMenu['stage'] }}"><span class="rlcp-status-dot" aria-hidden="true"></span>{{ $statusMenu['label'] }}</span>
        </div>
    </div>
    @if ($case?->status === 'approved')
        <p class="text-sm">Approved for enrollment. Enrollment is a separate step.</p>
    @endif
    @if ($currentStep !== false)
        <ol class="rlcp-application-steps" aria-label="Application progress">
            @foreach (array_values($steps) as $index => $step)
                <li @class(['is-done' => $index <= $currentStep]) @if ($index === $currentStep) aria-current="step" @endif>{{ $step }}</li>
            @endforeach
        </ol>
    @endif
</header>
