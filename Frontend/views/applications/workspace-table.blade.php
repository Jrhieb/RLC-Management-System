@php
    $isPpi = $isPpi ?? false;
    $selectable = $isPpi && request('queue') === 'shortlist';
    $assignedSheet = request()->routeIs('applications.assigned');
    $filterUrl = route(request()->route()->getName());
    $queueParams = request()->only(['queue', 'screening']);
    $groupByStage = ! request()->filled('queue') || request('queue') === 'all';
    $stages = \App\Services\ApplicationWorkspace::STAGES;
@endphp
<form method="get" action="{{ $filterUrl }}" class="grid gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:grid-cols-2 xl:grid-cols-3 dark:border-zinc-700 dark:bg-zinc-900">
    @foreach ($queueParams as $key => $value)
        @if (is_string($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
    @endforeach
    <flux:input type="search" name="q" label="Search applications" placeholder="Reference or name" :value="$filters['q'] ?? ''" maxlength="120" />
    <flux:select name="stage" label="Stage" :value="$filters['stage'] ?? ''">
        <flux:select.option value="">All stages</flux:select.option>
        @foreach ($stages as $stageIndex => $stageLabel)
            <flux:select.option :value="$stageIndex" :selected="isset($filters['stage']) && (int) $filters['stage'] === $stageIndex">{{ $stageLabel }}</flux:select.option>
        @endforeach
    </flux:select>
    <flux:select name="round" label="Intake round" :value="$filters['round'] ?? ''">
        <flux:select.option value="">All rounds</flux:select.option>
        @foreach ($roundOptions as $roundId => $roundName)
            <flux:select.option :value="$roundId" :selected="isset($filters['round']) && (int) $filters['round'] === (int) $roundId">{{ $roundName }}</flux:select.option>
        @endforeach
    </flux:select>
    <details class="space-y-3 sm:col-span-2 xl:col-span-3" @if (array_intersect_key(array_filter($filters), array_flip(['status', 'barangay', 'from', 'to', 'score']))) open @endif>
        <summary class="cursor-pointer text-sm font-medium">More filters</summary>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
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
        </div>
    </details>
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
    @if ($isPpi && session('status'))
        <p role="status" data-rlc-toast class="border-b border-zinc-200 px-4 py-3 text-sm dark:border-zinc-700">{{ session('status') }}</p>
    @endif
    @if ($applications->count())
        <div class="overflow-x-auto" tabindex="0" role="region" aria-labelledby="application-records-title">
            <table @class(['w-full text-start text-sm [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-3', 'min-w-[50rem]' => ! $assignedSheet, 'min-w-[32rem]' => $assignedSheet])>
                <thead class="bg-zinc-50 text-start dark:bg-zinc-800">
                    <tr class="*:text-start">
                        @if ($selectable)<th scope="col">Select</th>@endif
                        @if ($assignedSheet)
                            <th scope="col">Applicant / Guardian</th><th scope="col">Application ID</th><th scope="col">Status</th><th scope="col">Last updated</th>
                        @else
                        <th scope="col">Reference No.</th><th scope="col">Applicant / Guardian</th><th scope="col">Barangay</th>
                        <th scope="col">Submitted</th><th scope="col">PPI score</th><th scope="col">Status</th>
                        <th scope="col">Caseworker</th><th scope="col">Actions</th>
                        @endif
                        <th scope="col">Intake round</th><th scope="col">Next action</th>
                    </tr>
                </thead>
                @foreach ($groupByStage ? $applications->getCollection()->groupBy('workspace_stage') : [$applications->getCollection()] as $stageIndex => $tasks)
                    <tbody>
                    @if ($groupByStage)
                        <tr class="border-t border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
                            <th scope="rowgroup" colspan="{{ ($assignedSheet ? 6 : 10) + (int) $selectable }}" class="text-start font-semibold">{{ $stages[$stageIndex] }}</th>
                        </tr>
                    @endif
                    @foreach ($tasks as $application)
                        @php
                            $household = $isPpi ? $application : $application->ppiApplication;
                            $case = $isPpi ? $application->beneficiaryApplication : $application;
                            $reference = $household?->reference ?? $application->reference;
                            $status = $case?->status ?? $application->status->value;
                            $submitted = $household?->submitted_at ?? $application->created_at;
                            $detailUrl = $isPpi ? route('ppi-applications.show', $application) : route('applications.show', $application);
                            $canAssign = $isPpi && $caseworkers->isNotEmpty() && $application->canAssignCaseworker();
                            $assignedName = $case?->assignedCaseworker?->name ?? 'Unassigned';
                            $roundId = $case?->ppi_intake_round_id;
                            $roundUrl = $roundId && ! $assignedSheet ? route('intake-rounds.index', ['round' => $roundId]).'#round-'.$roundId : null;
                            $taskUrl = $case ? route('applications.show', $case) : $detailUrl;
                            $nextAction = match (true) {
                                (int) $application->workspace_stage === 4 => 'View outcome',
                                (int) $application->workspace_stage === 0 => match (true) {
                                    $assignedSheet => 'Awaiting shortlist',
                                    $household !== null => 'Review for shortlist',
                                    default => 'Review application',
                                },
                                $status === 'approved' => $assignedSheet ? 'Awaiting enrollment' : 'Enroll beneficiary',
                                $status === 'orientation' => $assignedSheet ? 'Awaiting director decision' : ($case->orientation_consent === 'consented' ? 'Review final selection' : 'Record orientation consent'),
                                $status === 'waitlisted' => 'View waitlist decision',
                                $status === 'for_decision' => $assignedSheet ? 'Awaiting director review' : 'Review assessment',
                                $case?->assigned_caseworker_id === null => 'Assign caseworker',
                                $assignedSheet && $status === 'needs_information' => 'Follow up',
                                $assignedSheet => 'Complete assessment',
                                default => 'Awaiting assessment',
                            };
                        @endphp
                        <tr class="border-t border-zinc-100 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-800" @if ($isPpi) x-data @endif>
                            @if ($assignedSheet)
                                <td><flux:link :href="$detailUrl">{{ $household ? trim($household->child_first_name.' '.$household->child_last_name) : $application->guardian_name }}</flux:link></td>
                                <td class="break-all">{{ $reference }}</td>
                                <td>
                                    @if (in_array($status, ['for_assessment', 'needs_information'], true))
                                        {{ \App\Models\BeneficiaryApplication::CASEWORKER_REVIEW_STATUSES[$application->caseworkerReviewStatus()] }}
                                    @else
                                        @include('applications.workspace-status', ['status' => $status])
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ $application->updated_at?->copy()->timezone('Asia/Manila')->format('M j, Y') }}</td>
                            @else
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
                            <td class="whitespace-nowrap">@include('applications.workspace-status', ['status' => $status])</td>
                            <td>
                                @if ($isPpi)
                                    <form method="post" action="{{ route('ppi-applications.assign', $application) }}" x-ref="assignment" x-on:change="if ($event.target.value) $el.requestSubmit()">
                                        @csrf
                                        <input type="hidden" name="from_list" value="1">
                                        <div class="ppi-caseworker-select">
                                            <select name="caseworker_id" aria-label="Assign caseworker for {{ $reference }}" required @disabled(! $canAssign)>
                                                <option value="" disabled @selected(! $canAssign || ! $caseworkers->contains('id', $case?->assigned_caseworker_id))>{{ $assignedName }}</option>
                                                @if ($canAssign)
                                                    @foreach ($caseworkers as $caseworker)
                                                        <option value="{{ $caseworker->id }}" @selected($case?->assigned_caseworker_id === $caseworker->id)>{{ $caseworker->name }}</option>
                                                    @endforeach
                                                @endif
                                            </select>
                                            <flux:icon.chevron-down variant="mini" class="size-4" aria-hidden="true" />
                                        </div>
                                        @if ($canAssign)
                                            <noscript><flux:button type="submit" size="sm">Assign</flux:button></noscript>
                                        @endif
                                    </form>
                                @else
                                    {{ $assignedName }}
                                @endif
                            </td>
                            <td>
                                @if ($isPpi)
                                    <flux:dropdown align="end" class="ppi-row-actions">
                                        <button type="button" class="ppi-row-trigger" aria-label="Options for {{ $reference }}">
                                            <flux:icon.ellipsis-horizontal variant="mini" class="size-5" />
                                        </button>
                                        <flux:menu class="ppi-row-menu" :aria-label="'Options for '.$reference">
                                            <flux:menu.item :href="$detailUrl">View application</flux:menu.item>
                                            @if ($canAssign)
                                                <flux:menu.submenu heading="Move to">
                                                    @foreach ($caseworkers as $caseworker)
                                                        <flux:menu.item type="button" :data-caseworker="$caseworker->id" x-on:click="$refs.assignment.elements.caseworker_id.value = $el.dataset.caseworker; $refs.assignment.requestSubmit()">
                                                            {{ $caseworker->name }}
                                                        </flux:menu.item>
                                                    @endforeach
                                                </flux:menu.submenu>
                                            @endif
                                        </flux:menu>
                                    </flux:dropdown>
                                @else
                                    <flux:button size="sm" :href="$detailUrl" :aria-label="'View application '.$reference">View</flux:button>
                                @endif
                            </td>
                            @endif
                            <td class="whitespace-nowrap">
                                @if ($roundUrl)
                                    <flux:link :href="$roundUrl">{{ $roundOptions->get($roundId) ?? 'Intake round' }}</flux:link>
                                @elseif ($roundId)
                                    {{ $roundOptions->get($roundId) ?? 'Intake round' }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="whitespace-nowrap"><flux:link :href="$taskUrl.'#next-application-action'">{{ $nextAction }}</flux:link></td>
                        </tr>
                    @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">{{ $applications->links() }}</div>
    @else
        <p class="p-5 text-sm text-zinc-600 dark:text-zinc-300">No applications match this queue and its filters.</p>
    @endif
</section>
