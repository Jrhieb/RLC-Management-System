<x-layouts::app :title="'Attendance sheet'">
    <main class="rlc-dashboard rlc-attendance-workspace rlca-sheet">
        <header class="rlca-page-header">
            <div>
                <nav class="rlca-breadcrumb" aria-label="Breadcrumb">
                    <a href="{{ route('attendance.index') }}" wire:navigate>Attendance</a>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">Attendance sheet</span>
                </nav>
                <h1>{{ $activity->title }}</h1>
                <p class="rlca-muted">{{ $activity->activity_date->format('M j, Y') }} &middot; {{ $closed ? 'Closed' : 'Open' }}</p>
            </div>
            @unless ($closed)
                <div class="rlca-page-buttons">
                    @can('recordAttendance', $activity)
                        <a class="rlc-button rlc-button-primary" href="{{ route('attendance.index', ['activity_id' => $activity->id]) }}" wire:navigate>Open check-in workspace</a>
                    @endcan
                    @can('closeAttendance', $activity)
                        <flux:modal.trigger name="close-attendance">
                            <flux:button>Close attendance</flux:button>
                        </flux:modal.trigger>

                        <flux:modal name="close-attendance" class="max-w-md">
                            <form method="POST" action="{{ route('attendance.close', $activity) }}" class="space-y-4">
                                @csrf
                                <h2 class="text-lg font-semibold">Close attendance?</h2>
                                <p>Beneficiaries without a check-in remain unmarked. Staff can record a status after closing.</p>
                                <div class="flex flex-wrap gap-2">
                                    <flux:modal.close>
                                        <flux:button type="button">Cancel</flux:button>
                                    </flux:modal.close>
                                    <flux:button type="submit" variant="primary">Close attendance</flux:button>
                                </div>
                            </form>
                        </flux:modal>
                    @endcan
                </div>
            @endunless
        </header>

        @if (session('success'))
            <p class="rlca-notice" role="status">{{ session('success') }}</p>
        @endif
        @error('status')
            <p class="rlca-error" role="alert">{{ $message }}</p>
        @enderror

        <section class="rlc-panel rlca-sheet-panel" aria-labelledby="sheet-title">
            <div class="rlca-sheet-toolbar">
                <div>
                    <h2 id="sheet-title">Beneficiary roster</h2>
                    <p class="rlca-muted">
                        {{ number_format($totals['present'] ?? 0) }} present &middot;
                        {{ number_format($totals[$closed ? 'absent' : 'pending'] ?? 0) }} {{ $closed ? 'absent' : 'not checked in' }} @if ($closed) · {{ number_format($totals['pending'] ?? 0) }} unmarked @endif
                    </p>
                </div>
                <form method="GET" action="{{ route('attendance.sheet', $activity) }}" class="rlca-sheet-search">
                    <label for="attendance-sheet-search" class="sr-only">Search by name or beneficiary ID</label>
                    <input id="attendance-sheet-search" name="search" type="search" value="{{ $search }}" maxlength="100" placeholder="Search by name or ID">
                    <button class="rlc-button" type="submit">Search</button>
                    @if ($search !== '')
                        <a class="rlc-button" href="{{ route('attendance.sheet', $activity) }}">Clear</a>
                    @endif
                </form>
            </div>

            <div class="rlca-sheet-scroll" role="region" aria-label="Beneficiary attendance" tabindex="0">
                <table class="rlca-sheet-table">
                    <thead>
                        <tr><th scope="col">Beneficiary</th><th scope="col">Beneficiary ID</th><th scope="col">Status</th><th scope="col">Check-in (PHT)</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <th scope="row">{{ $row->full_name }}</th>
                                <td>{{ $row->beneficiary_id }}</td>
                                <td>
                                    @if ($closed && ! $row->trashed() && Gate::allows('recordAttendance', $activity))
                                        <form class="rlca-sheet-edit" method="POST" action="{{ route('attendance.sheet.update', [$activity, $row->id]) }}" x-data="{ saving: false }" x-on:submit="saving = true" x-on:pageshow.window="saving = false">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="attendance-status-{{ $row->id }}">Status for {{ $row->full_name }} ({{ $row->beneficiary_id }})</label>
                                            <select id="attendance-status-{{ $row->id }}" name="status" data-status="{{ $row->attendance_status }}">
                                                <option value="pending" @selected($row->attendance_status === 'pending')>Unmarked</option>
                                                <option value="present" @selected($row->attendance_status === 'present')>Present</option>
                                                <option value="absent" @selected($row->attendance_status === 'absent')>Absent</option>
                                            </select>
                                            <button type="submit" class="rlc-button" x-bind:disabled="saving" x-text="saving ? 'Saving...' : 'Save'">Save</button>
                                        </form>
                                    @else
                                        <span class="rlca-sheet-status" data-status="{{ $row->attendance_status }}">{{ match ($row->attendance_status) { 'present' => 'Present', 'absent' => 'Absent', default => 'Not checked in' } }}</span>
                                    @endif
                                </td>
                                <td>{{ $row->checked_in_at ? \Illuminate\Support\Carbon::parse($row->checked_in_at, 'UTC')->timezone('Asia/Manila')->format('M j, Y, g:i A') : '?' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">{{ $search === '' ? 'No beneficiaries in this roster.' : 'No beneficiaries match your search.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $rows->links() }}
        </section>
    </main>
</x-layouts::app>
