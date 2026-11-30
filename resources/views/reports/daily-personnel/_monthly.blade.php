@include('reports.daily-personnel._styles')
<style>
.dtr .meta { margin-bottom: 7pt; overflow-wrap: anywhere; word-wrap: break-word; }
.dtr .days { text-align: center; }
.dtr .days td:last-child { text-align: left; }
.dtr .weekend { background: #ededed; }
.dtr .absent { background: #f8e7e7; }
.dtr .leave { background: #e8eff8; }
.dtr .incomplete { background: #faf1d8; }
.dtr .bottom { margin-top: 9pt; font-size: 9pt; }
.dtr .bottom > tbody > tr > td { vertical-align: top; }
.dtr .notes { border: .65pt solid #374151; padding: 5pt; }
.dtr .notes p { margin: 5pt 0; }
.dtr .sign { margin-top: 16pt; text-align: center; font-weight: bold; }
.dtr .sign span { display: block; margin: 0 18pt; border-top: 1pt solid; padding-top: 3pt; }

</style>
@php
    $seal = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/dtc-college-seal.jpg')));
@endphp
@forelse($sheets as $sheet)
<section class="dtr">
@include('reports.daily-personnel._heading', ['reportTitle' => 'MONTHLY DAILY TIME RECORD'])
<table class="meta grid-table">
<tr><td>Name: <b>{{ $sheet['name'] }}</b></td><td>Personnel ID: <b>{{ $sheet['personnel_id'] }}</b></td></tr>
<tr><td>Personnel Type: <b>{{ $sheet['personnel_type'] === 'instructor' ? 'Teaching Personnel' : 'Non-Teaching Staff' }}</b></td><td>Month and Year: <b>{{ $date->format('F Y') }}</b></td></tr></table>
<table class="days grid-table"><thead><tr><th rowspan="2" style="width:8%">Date<br>({{ $date->format('M') }})</th>
<th rowspan="2" style="width:9%">Day</th><th colspan="2">Morning</th><th colspan="2">Afternoon</th><th rowspan="2" style="width:21%">Remarks</th></tr>
<tr><th>In</th><th>Out</th><th>In</th><th>Out</th></tr></thead><tbody>
@foreach($sheet['days'] as $day)
@php
    $future = $day['date']->gt($today);
    $reason = $day['exclusionReason'];
    $remark = match (true) {
        $future => '',
        $reason === 'Weekend' => $day['date']->format('l'),
        $reason === 'Pending scanner reconciliation' => 'Pending sync',
        $reason !== null && preg_match('/^Non-working day: .*\bholiday\b/i', $reason) === 1 => 'Holiday',
        $reason !== null => 'Not Scheduled',
        $day['status'] === 'On Leave' => 'Approved Leave',
        $day['status'] === 'Not Started' => '',
        $day['status'] === 'Present' && $day['late'] => 'Late',
        default => $day['status'],
    };
@endphp
<tr @class(['weekend' => in_array($remark, ['Saturday','Sunday','Holiday','Not Scheduled']), 'absent' => $remark === 'Absent', 'leave' => $remark === 'Approved Leave', 'incomplete' => $remark === 'Incomplete'])>
<td><time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->day }}</time></td><td>{{ $day['date']->format('D') }}</td>
@foreach($day['events'] as $event)<td>{{ $future ? '' : ($event?->scan_time?->timezone('Asia/Manila')->format('g:i A') ?? '–') }}</td>@endforeach
<td>{{ $remark }}</td></tr>
@endforeach
</tbody></table>
<table class="bottom"><tbody><tr><td style="width:52%;padding-right:7pt"><table class="grid-table">
<tr><th colspan="2">MONTHLY ATTENDANCE SUMMARY</th></tr>
@foreach(['workingDays'=>'Scheduled working days','presentDays'=>'Days present (complete)','lateCount'=>'Late days','incompleteCount'=>'Incomplete days','absentDays'=>'Absent days','leaveDays'=>'Approved leave days','excludedDays'=>'Non-working days'] as $key=>$label)
<tr><td>{{ $label }}</td><td style="text-align:center">{{ $sheet['totals'][$key] }}</td></tr>
@endforeach
</table></td><td class="notes"><b>Remarks</b><p>Times come from IQAMS personnel attendance records.</p><p>Totals cover elapsed dates. A complete day with a late arrival is included in both figures.</p><p>Pending sync indicates scanner records awaiting reconciliation.</p></td></tr></tbody></table>
<table class="sign"><tr><td><span>Personnel Signature</span></td><td><span>Verified by:<br><i>Authorized Officer</i></span></td></tr></table>
</section>
@empty
<p>No personnel match the selected filters.</p>
@endforelse
