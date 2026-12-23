<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Monthly Assistance Report · {{ $month->format('F Y') }}</title>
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
        <section class="report" aria-label="Monthly assistance report page {{ $pageIndex + 1 }}">
            @if ($showHeaders)
                <p class="report-running-text">Monthly Assistance Report &middot; {{ $month->format('F Y') }}</p>
            @endif
            <p class="brand">RISEN LORD CHURCH / RLCP</p>
            <h1>Monthly Assistance Report</h1>

            <table class="metadata" role="presentation">
                <tr>
                    <td><strong>Caseworker</strong>{{ $caseworkerName }}</td>
                    <td><strong>Month / Year</strong>{{ $month->format('F Y') }}</td>
                </tr>
            </table>

            <table class="roster" aria-label="Assistance released to each beneficiary">
                <thead>
                    {{-- Dompdf uses the first row to size a fixed-layout table. --}}
                    <tr class="column-widths" aria-hidden="true">
                        <td style="width: 4%"></td>
                        <td style="width: 12%"></td>
                        <td style="width: 28%"></td>
                        @foreach ($categories as $label)
                            <td style="width: {{ 48 / count($categories) }}%"></td>
                        @endforeach
                        <td style="width: 8%"></td>
                    </tr>
                    <tr class="section-label">
                        <th colspan="3">Beneficiary Roster</th>
                        <th colspan="{{ count($categories) }}">Assistance Released</th>
                        <th>Monthly Total</th>
                    </tr>
                    <tr>
                        <th scope="col">No.</th>
                        <th scope="col">Beneficiary ID</th>
                        <th scope="col">Beneficiary Name</th>
                        @foreach ($categories as $label)
                            <th scope="col">{{ $label }}</th>
                        @endforeach
                        <th scope="col">Releases</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($page as $row)
                        <tr>
                            <td>{{ $row['number'] }}</td>
                            <td>{{ $row['reference'] }}</td>
                            <td class="name">{{ $row['name'] }}</td>
                            @foreach ($categories as $key => $label)
                                <td>{{ $row['counts'][$key] ? '✓'.($row['counts'][$key] > 1 ? ' '.$row['counts'][$key] : '') : '' }}</td>
                            @endforeach
                            <td>{{ $row['total'] }}</td>
                        </tr>
                    @endforeach
                    @for ($line = count($page); $line < 20; $line++)
                        <tr>
                            @for ($cell = 0; $cell < count($categories) + 4; $cell++)
                                <td></td>
                            @endfor
                        </tr>
                    @endfor
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3" class="name">Total releases</th>
                        @foreach ($totals as $total)
                            <td>{{ $total }}</td>
                        @endforeach
                        <td>{{ array_sum($totals) }}</td>
                    </tr>
                </tfoot>
            </table>
            <p class="legend">✓ Released this month. A number means more than one release.</p>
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
</body>
</html>
