@php
    $total = array_sum($statusCounts);
    $groups = [
        ['Submitted', 'document-text', ['submitted', 'pending_review']],
        ['Under review', 'magnifying-glass', ['under_review', 'for_assessment', 'needs_information', 'assessment_complete', 'for_decision']],
        ['Approved', 'check-circle', ['approved']],
        ['Declined', 'x-circle', ['declined']],
    ];
    $statuses = array_unique([...\App\Services\ApplicationWorkspace::STATUSES, ...array_keys($statusCounts)]);
@endphp
<header class="flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight">{{ $title }}</h1>
        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">Track applications and review the next steps for each household.</p>
    </div>
    <flux:modal.trigger name="application-status-breakdown">
        <flux:button icon="chart-bar">Status Breakdown</flux:button>
    </flux:modal.trigger>
</header>

<div class="grid grid-cols-2 gap-3 xl:grid-cols-4" aria-label="Application status summary">
    @foreach ($groups as [$label, $icon, $keys])
        <section class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center gap-2">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200"><flux:icon :name="$icon" class="size-4" /></span>
                <h2 class="text-sm font-medium">{{ $label }}</h2>
            </div>
            <p class="mt-3 text-2xl font-semibold tabular-nums">{{ number_format(array_sum(array_intersect_key($statusCounts, array_flip($keys)))) }}</p>
        </section>
    @endforeach
</div>

<flux:modal name="application-status-breakdown" aria-labelledby="application-breakdown-title" class="w-full md:max-w-2xl">
    <div class="space-y-5">
        <div class="pe-8">
            <h2 id="application-breakdown-title" class="text-xl font-semibold">Application Status Breakdown</h2>
            <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ number_format($total) }} applications matching the current filters</p>
        </div>
        @if ($total)
            <ul class="space-y-3" aria-label="Applications by status">
                @foreach ($statuses as $status)
                    @continue(empty($statusCounts[$status]))
                    @php $percentage = round($statusCounts[$status] * 100 / $total, 1); @endphp
                    <li class="space-y-1">
                        <div class="flex justify-between gap-3 text-sm">
                            <span>{{ \App\Services\ApplicationWorkspace::label($status) }}</span>
                            <span class="shrink-0 tabular-nums">{{ number_format($statusCounts[$status]) }} ({{ $percentage }}%)</span>
                        </div>
                        <div class="h-2 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-700" aria-hidden="true">
                            <div class="h-full rounded-full bg-red-700 dark:bg-red-400" style="width: {{ $percentage }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <p>No applications match these filters.</p>
        @endif
        <div class="flex justify-end">
            <flux:modal.close><flux:button>Close</flux:button></flux:modal.close>
        </div>
    </div>
</flux:modal>
