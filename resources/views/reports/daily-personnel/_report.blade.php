@include('reports.daily-personnel._styles')
<style>
.attendance-table th, .attendance-table td:not(:first-child), .attendance-table .empty-report { text-align: center; }
.attendance-table td:first-child { overflow-wrap: anywhere; }
.attendance-table tr, .report-signatures { page-break-inside: avoid; }
.report-signatures { margin-top: 12pt; font-size: 9pt; }
.report-signatures td { padding-right: 8pt; }
.report-signatures span { display: block; margin-top: 14pt; border-bottom: 1pt solid #172641; }
</style>
@php
    $seal = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/dtc-college-seal.jpg')));
@endphp
<section class="dtr" aria-label="Daily personnel attendance report">
    @include('reports.daily-personnel._heading', ['reportTitle' => 'DAILY ATTENDANCE REPORT'])
    <p style="margin: 0 0 7pt">Date: <b>{{ $date->format('F j, Y') }}</b></p>

    <table class="attendance-table grid-table">
        <colgroup>
            <col style="width: 40%;">
            <col style="width: 15%;">
            <col style="width: 15%;">
            <col style="width: 15%;">
            <col style="width: 15%;">
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2" class="name-column">Name</th>
                <th colspan="2">MORNING</th>
                <th colspan="2">AFTERNOON</th>
            </tr>
            <tr>
                <th>TIME-IN</th>
                <th>TIME-OUT</th>
                <th>TIME-IN</th>
                <th>TIME-OUT</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['morning_time_in'] }}</td>
                    <td>{{ $row['morning_time_out'] }}</td>
                    <td>{{ $row['afternoon_time_in'] }}</td>
                    <td>{{ $row['afternoon_time_out'] }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty-report">No active personnel match the selected filters.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="report-signatures"><tr>
        <td>Prepared by:<span></span></td>
        <td>Checked by:<span></span></td>
        <td>Date:<span></span></td>
    </tr></table>
</section>
