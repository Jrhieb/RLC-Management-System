<section class="rlc-panel rlca-matrix" aria-labelledby="attendance-month-title">
    <header class="rlca-matrix-toolbar">
        <h2 id="attendance-month-title">{{ $month->format('F Y') }}</h2>
        <nav aria-label="Attendance month">
            @foreach (['Previous month' => $month->subMonth(), 'Next month' => $month->addMonth()] as $label => $destination)
                <a class="rlc-button" data-attendance-navigation href="{{ route('attendance.index', ['month' => $destination->format('Y-m'), 'search' => $search]) }}" aria-label="{{ $label }}">
                    @if ($loop->first)
                        <flux:icon.chevron-left class="size-4" />
                    @else
                        <flux:icon.chevron-right class="size-4" />
                    @endif
                </a>
            @endforeach
        </nav>
    </header>
    <form class="rlca-matrix-search" method="GET" action="{{ route('attendance.index') }}" data-matrix-navigation>
        <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
        @if ($activity)
            <input type="hidden" name="activity_id" value="{{ $activity->id }}">
        @endif
        <label class="sr-only" for="attendance-roster-search">Search roster by name or beneficiary ID</label>
        <input id="attendance-roster-search" type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search by name or beneficiary ID">
        <button type="submit" class="rlc-button">Search</button>
    </form>
    @if ($columns->isEmpty())
        <p class="rlca-empty">No activities are scheduled this month.</p>
    @else
        <div class="rlca-matrix-scroll" tabindex="0" role="region" aria-label="Monthly attendance spreadsheet">
            <table>
                <thead>
                    <tr>
                        <th class="rlca-matrix-name" scope="col">Beneficiary</th>
                        @foreach ($columns as $column)
                            <th scope="col" @class(['rlca-matrix-selected' => $activity?->is($column)])>
                                <a data-attendance-navigation href="{{ route('attendance.index', ['activity_id' => $column->id, 'month' => $month->format('Y-m'), 'search' => $search, 'roster_page' => $roster->currentPage()]) }}" @if ($activity?->is($column)) aria-current="true" @endif>
                                    <time datetime="{{ $column->activity_date->toDateString() }}">{{ $column->activity_date->format('M j') }}</time>
                                    <span>{{ $column->title }}</span>
                                </a>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($roster as $beneficiary)
                        <tr>
                            <th class="rlca-matrix-name" scope="row">
                                {{ $beneficiary->full_name }}
                                <small>{{ $beneficiary->beneficiary_id }}</small>
                            </th>
                            @foreach ($columns as $column)
                                @php
                                    $status = $column->attendance_closed_at
                                        ? ($closedStatuses[$beneficiary->id][$column->id] ?? null)
                                        : (isset($present[$beneficiary->id][$column->id]) ? 'present' : ($beneficiary->status === 'active' && ! $beneficiary->trashed() ? 'pending' : null));
                                @endphp
                                <td @class(['rlca-matrix-selected' => $activity?->is($column)])>
                                    @if ($column->attendance_closed_at && $status && Gate::allows('recordAttendance', $column))
                                        <form method="POST" action="{{ route('attendance.sheet.update', [$column, $beneficiary->id]) }}" data-matrix-navigation>
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" data-status="{{ $status }}" aria-label="Attendance status for {{ $beneficiary->full_name }} at {{ $column->title }} on {{ $column->activity_date->format('M j') }}">
                                                <option value="present" @selected($status === 'present')>Present</option>
                                                <option value="absent" @selected($status === 'absent')>Absent</option>
                                            </select>
                                            <button class="rlc-button" type="submit">Save</button>
                                        </form>
                                    @else
                                        <span class="rlca-sheet-status" data-status="{{ $status }}">{{ $status ? ucfirst($status) : '—' }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="{{ $columns->count() + 1 }}">No beneficiaries match this roster.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($roster->hasPages())
            <div class="rlca-matrix-pagination" data-matrix-pagination>{{ $roster->links() }}</div>
        @endif
    @endif
</section>
