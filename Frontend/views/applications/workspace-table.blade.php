@php
    $isPpi = $isPpi ?? false;
    $selectable = $isPpi && request('queue') === 'shortlist';
    $filterUrl = route(request()->route()->getName());
    $queueParams = request()->only(['queue', 'screening']);
@endphp
<form method="get" action="{{ $filterUrl }}" class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:grid-cols-2 xl:grid-cols-3 dark:border-zinc-700 dark:bg-zinc-900">
    @foreach ($queueParams as $key => $value)
        @if (is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <flux:input type="search" name="q" label="Search applications" placeholder="Reference or name" :value="$filters['q'] ?? ''" maxlength="120" />
    <flux:select name="status" label="Status" :value="$filters['status'] ?? ''">
        <flux:select.option value="">All statuses</flux:select.option>
        @foreach (\App\Services\ApplicationWorkspace::STATUSES as $status)
            <flux:select.option :value="$status">{{ \App\Services\ApplicationWorkspace::label($status) }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:input name="barangay" label="Barangay" :value="$filters['barangay'] ?? ''" maxlength="255" />
    <flux:input type="date" name="from" label="Submitted from" :value="$filters['from'] ?? ''" />
    <flux:input type="date" name="to" label="Submitted through" :value="$filters['to'] ?? ''" />
    <flux:select name="score" label="PPI score" :value="$filters['score'] ?? ''">
        <flux:select.option value="">All scores</flux:select.option>
        <flux:select.option value="at-most-28">28 or lower</flux:select.option>
        <flux:select.option value="over-28">Above 28</flux:select.option>
        <flux:select.option value="unavailable">Unavailable</flux:select.option>
    </flux:select>
    @if ($errors->any())
        <p role="alert" class="text-sm text-red-700 sm:col-span-full dark:text-red-200">{{ $errors->first() }}</p>
    @endif
    <div class="flex flex-wrap gap-2 sm:col-span-full">
        <flux:button type="submit" variant="primary" icon="funnel">Apply filters</flux:button>
        <flux:button :href="route(request()->route()->getName(), $queueParams)">Clear filters</flux:button>
    </div>
</form>

<section class="min-w-0 overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" aria-labelledby="application-records-title">
    <h2 id="application-records-title" class="border-b border-zinc-200 px-4 py-3 text-lg font-semibold dark:border-zinc-700">Applications ({{ number_format($applications->total()) }})</h2>
    @if ($applications->count())
        <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="application-records-title">
            <table class="w-full min-w-[50rem] text-start text-sm [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3">
                <thead class="bg-zinc-50 text-start dark:bg-zinc-800">
                    <tr class="*:text-start">
                        @if ($selectable)<th scope="col">Select</th>@endif
                        <th scope="col">Reference</th><th scope="col">Applicant / Guardian</th><th scope="col">Barangay</th>
                        <th scope="col">Submitted</th><th scope="col">PPI score</th><th scope="col">Status</th>
                        <th scope="col">Caseworker</th><th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($applications as $application)
                        @php
                            $household = $isPpi ? $application : $application->ppiApplication;
                            $case = $isPpi ? $application->beneficiaryApplication : $application;
                            $reference = $household?->reference ?? $application->reference;
                            $status = $case?->status ?? $application->status->value;
                            $submitted = $household?->submitted_at ?? $application->created_at;
                            $detailUrl = $isPpi ? route('ppi-applications.show', $application) : route('applications.show', $application);
                        @endphp
                        <tr class="border-t border-zinc-100 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800">
                            @if ($selectable)
                                <td><input form="initial-shortlist" type="checkbox" name="selected[]" value="{{ $application->id }}" aria-label="Select {{ $reference }}"></td>
                            @endif
                            <td class="whitespace-nowrap font-medium">{{ $reference }}</td>
                            <td>
                                @if ($household)<div class="font-medium">{{ $household->child_first_name }} {{ $household->child_last_name }}</div>@endif
                                <span>{{ $application->guardian_name }}</span>
                            </td>
                            <td>{{ $application->barangay }}</td>
                            <td class="whitespace-nowrap">
                                {{ $submitted?->copy()->timezone('Asia/Manila')->format('M j, Y') ?? 'Unavailable' }}
                                @if (! $isPpi && $application->visit_at)
                                    <div class="text-xs">Visit {{ \Illuminate\Support\Carbon::parse($application->visit_at, 'UTC')->timezone('Asia/Manila')->format('g:i A') }} Philippine time</div>
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $household?->ppi_score ?? 'Unavailable' }}</td>
                            <td>@include('applications.workspace-status', ['status' => $status])</td>
                            <td>{{ $case?->assignedCaseworker?->name ?? 'Unassigned' }}</td>
                            <td><flux:button size="sm" :href="$detailUrl" :aria-label="'View application '.$reference">View</flux:button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">{{ $applications->links() }}</div>
    @else
        <p class="p-5 text-sm text-zinc-600 dark:text-zinc-300">No applications match this queue and its filters.</p>
    @endif
</section>
