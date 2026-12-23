<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Monthly Attendance Report · {{ $month->format('F Y') }}</title>
    @include('activities.partials.monthly-report-styles')
</head>
<body>
    @if ($print)
        <button type="button" class="print-button" onclick="window.print()">Print report</button>
    @endif

    @foreach ($sheets as $sheet)
        <div class="sheet">
        @if ($perSheet === 2)
            <table class="two-up" role="presentation"><tbody><tr>
        @endif
        @foreach ($sheet as $pageIndex => $page)
        @if ($perSheet === 2)
            <td>
        @endif
        <section class="report" aria-label="Monthly attendance report page {{ $pageIndex + 1 }}">
            @if ($showHeaders)
                <p class="report-running-text">Monthly Attendance Report &middot; {{ $month->format('F Y') }}</p>
            @endif
            <p class="brand">RISEN LORD CHURCH / RLCP</p>
            <h1>Monthly Attendance Report</h1>

            <table class="metadata" role="presentation">
                <tr>
                    <td>
                        @if ($isWla)
                            <strong>Caseworker</strong>{{ $caseworkerName ?? 'All caseworkers' }}
                        @else
                            <strong>Program / Activity</strong>{{ $activity?->title ?? 'All activities' }}
                        @endif
                    </td>
                    <td><strong>Month / Year</strong>{{ $month->format('F Y') }}</td>
                    <td><strong>Group / Location</strong>{{ $groups ?: '—' }} / {{ $activity?->location ?? ($activity ? '—' : 'All locations') }}</td>
                </tr>
            </table>

            <table class="roster" aria-label="Beneficiary roster and daily attendance">
                <thead>
                    {{-- Dompdf uses the first row to size a fixed-layout table. --}}
                    <tr class="column-widths" aria-hidden="true">
                        <td style="width: 3%"></td>
                        <td style="width: 9%"></td>
                        <td style="width: 21%"></td>
                        @foreach ($days as $day)
                            <td style="width: {{ 51 / $days->count() }}%"></td>
                        @endforeach
                        <td style="width: 3%"></td>
                        <td style="width: 3%"></td>
                        <td style="width: 10%"></td>
                    </tr>
                    <tr class="section-label">
                        <th colspan="3">Beneficiary Roster</th>
                        <th colspan="{{ $days->count() }}">Daily Attendance</th>
                        <th colspan="3">Monthly Totals</th>
                    </tr>
                    <tr>
                        <th scope="col" rowspan="2">No.</th>
                        <th scope="col" rowspan="2">Beneficiary ID</th>
                        <th scope="col">Beneficiary Name</th>
                        @foreach ($days as $day)
                            <th scope="col">{{ $day }}</th>
                        @endforeach
                        <th scope="col" rowspan="2" aria-label="Present">{{ $isWla ? '✓' : 'P' }}</th>
                        <th scope="col" rowspan="2" aria-label="Absent">{{ $isWla ? '×' : 'A' }}</th>
                        <th scope="col" rowspan="2">Remarks</th>
                    </tr>
                    <tr>
                        <th class="name">Day of week</th>
                        @foreach ($days as $day)
                            <th>{{ substr($month->day($day)->format('D'), 0, 2) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page as $row)
                        <tr>
                            <td>{{ $row['number'] }}</td>
                            <td>{{ $row['reference'] }}</td>
                            <td class="name">{{ $row['name'] }}</td>
                            @foreach ($row['cells'] as $cell)
                                <td>{{ $isWla ? match ($cell) { 'P' => '✓', 'A' => '×', default => '' } : $cell }}</td>
                            @endforeach
                            <td>{{ $row['present'] }}</td>
                            <td>{{ $row['absent'] }}</td>
                            <td></td>
                        </tr>
                    @endforeach
                    @for ($blank = count($page); $blank < 20; $blank++)
                        <tr aria-hidden="true">
                            @for ($cell = 0; $cell < $days->count() + 6; $cell++)
                                <td></td>
                            @endfor
                        </tr>
                    @endfor
                </tbody>
                @if ($pageIndex === $pageCount - 1)
                    <tfoot>
                        <tr>
                            <th scope="row" colspan="3">Daily present total</th>
                            @foreach ($dailyPresent as $total)
                                <td>{{ $total }}</td>
                            @endforeach
                            <td>{{ array_sum($dailyPresent) }}</td><td></td><td></td>
                        </tr>
                        <tr>
                            <th scope="row" colspan="3">Daily absent total</th>
                            @foreach ($dailyAbsent as $total)
                                <td>{{ $total }}</td>
                            @endforeach
                            <td></td><td>{{ array_sum($dailyAbsent) }}</td><td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>

            <p class="legend">@if ($isWla) &#10003; = Present &middot; &#215; = Absent @else P = Present &middot; A = Absent @endif &middot; Blank = Unmarked or no scheduled session.</p>
            <table class="signatures" role="presentation">
                <tr>
                    <td><strong>Prepared by / Signature</strong><span></span></td>
                    <td><strong>Reviewed by / Signature</strong><span></span></td>
                    <td><strong>Date completed</strong><span></span></td>
                </tr>
            </table>
            @if ($showHeaders)
                <p class="report-running-text report-page-number">Page {{ $pageIndex + 1 }} of {{ $pageCount }}</p>
            @endif
        </section>
        @if ($perSheet === 2)
            </td>
        @endif
        @endforeach
        @if ($perSheet === 2)
            @if (count($sheet) === 1)
                <td></td>
            @endif
            </tr></tbody></table>
        @endif
        </div>
    @endforeach

    @if ($print)
        <script>window.addEventListener('load', () => window.print(), { once: true });</script>
    @endif
</body>
</html>
