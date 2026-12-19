<header class="space-y-4">
    <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-sm">
        <flux:link :href="$backUrl">Applications</flux:link>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Application details</span>
    </nav>
    <h1 class="text-2xl font-semibold tracking-tight">Application details</h1>
    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-zinc-200 bg-white px-4 py-3 dark:border-zinc-700 dark:bg-zinc-900">
        @include('applications.workspace-status', ['status' => $recordStatus])
        @if ($recordStatus === 'approved')
            <p class="text-sm">Approved for enrollment. Enrollment is a separate step.</p>
        @endif
    </div>
    <dl class="grid grid-cols-2 gap-4 rounded-xl border border-zinc-200 bg-white p-4 text-sm md:grid-cols-3 xl:grid-cols-6 dark:border-zinc-700 dark:bg-zinc-900 [&_dd]:mt-1 [&_dd]:font-semibold [&_dt]:text-zinc-600 dark:[&_dt]:text-zinc-300">
        <div><dt>Reference</dt><dd>{{ $recordReference }}</dd></div>
        <div><dt>Applicant / Guardian</dt><dd>{{ $recordName }}</dd></div>
        <div><dt>Barangay</dt><dd>{{ $recordBarangay }}</dd></div>
        <div><dt>Submitted</dt><dd>{{ $recordDate?->copy()->timezone('Asia/Manila')->format('M j, Y') ?? 'Unavailable' }}</dd></div>
        <div><dt>PPI score</dt><dd class="tabular-nums">{{ $recordScore ?? 'Unavailable' }}</dd></div>
        <div><dt>Caseworker</dt><dd>{{ $recordCaseworker ?? 'Unassigned' }}</dd></div>
    </dl>
</header>
