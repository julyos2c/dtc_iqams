<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Student Attendance</title>
    @include('reports.daily-personnel._styles')
    <style>
        @page { margin: 10mm; }
        body { margin: 0; }
        section.dtr { width: auto; margin: 0; }
        .meta, .summary { margin-bottom: 7pt; }
        .meta td { overflow-wrap: anywhere; }
        .matrix td, .meeting td, .summary td { text-align: center; }
        .matrix .student { width: 23%; text-align: left; }
        .meeting .name { text-align: left; }
        .summary .label { margin-right: 4pt; }
        .range-empty { background: #ededed; padding: 6pt; border: .65pt solid #374151; }
        .grid-table tr, .report-signatures { page-break-inside: avoid; }
        .legend, .report-signatures { margin-top: 10pt; }
        .report-signatures td { padding-right: 8pt; }
        .report-signatures span { display: block; margin-top: 14pt; border-bottom: 1pt solid #172641; }
    </style>
</head>
<body>
@php
    $seal = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/dtc-college-seal.jpg')));
    $codes = ['Present' => 'P', 'Late' => 'L', 'Absent' => 'A', 'Excused' => 'E', 'Cancelled' => 'C', 'Pending' => '?'];
@endphp
@isset($period)
    @php($dateCounts = array_count_values(array_map(fn ($heading) => substr($heading, 0, 10), $headings)))
    @foreach(($roster ? array_chunk($headings, 8, true) : [[]]) as $columns)
        <section class="dtr">
        @include('instructor.attendance-letterhead', ['coverage' => 'Date Range'])
        <table class="meta grid-table">
            <tr><td>Subject: <b>{{ $subject->subject_name }} ({{ $subject->subject_code }})</b></td><td>Section: <b>{{ $section->section_name }}</b></td></tr>
            <tr><td>Instructor: <b>{{ $instructor->fullName() }}</b></td><td>Academic term: <b>{{ $section->school_year }} &middot; {{ $section->semester }}</b></td></tr>
            <tr><td>Coverage: <b>{{ \Illuminate\Support\Carbon::parse($period['start'])->format('M j, Y') }} &ndash; {{ \Illuminate\Support\Carbon::parse($period['end'])->format('M j, Y') }}</b></td><td>Report cutoff: <b>{{ $cutoff }}</b></td></tr>
            @if(!empty($period['grading_period']))
                <tr><td colspan="2">Grading period: <b>{{ $period['grading_period'] }}</b></td></tr>
            @endif
        </table>
        @php($showTotals = $loop->last)
        @if($roster)
        <table class="grid-table matrix">
            <thead><tr><th class="student" rowspan="2">Student Name</th><th colspan="{{ count($columns) }}">Class meetings</th>
                @if($showTotals)<th colspan="{{ count($totals) }}">Period totals</th>@endif
            </tr><tr>
                @foreach($columns as $heading)
                    @php($date = substr($heading, 0, 10))
                    <th>{{ \Illuminate\Support\Carbon::parse($date)->format('M j') }}
                        @if($dateCounts[$date] > 1)<br>{{ substr($heading, 11) }}@endif
                    </th>
                @endforeach
                @if($showTotals)
                    @foreach($totals as $status)<th>{{ $codes[ucfirst($status)] }}</th>@endforeach
                @endif
            </tr></thead>
            <tbody>
                @foreach($roster as $id => $student)
                    <tr><td class="student"><strong>{{ $student['name'] }}</strong><br><small>{{ $id }}</small></td>
                        @foreach($columns as $index => $heading)
                            @php($status = $student['cells'][$index] ?? null)
                            <td>@if($status)<strong>{{ $codes[$status] ?? $status }}</strong>@else &mdash; @endif</td>
                        @endforeach
                        @if($showTotals)
                            @foreach($student['totals'] as $total)<td>{{ $total }}</td>@endforeach
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="legend">@foreach($codes as $status => $code)<strong>{{ $code }}</strong> {{ $status }} &nbsp; @endforeach</p>
        <p>&mdash; = Not enrolled for this meeting</p>
        @else
            <div class="range-empty">
                <strong>{{ $headings ? 'No eligible students for these meetings' : 'No scheduled meetings through the report cutoff' }}</strong>
                @if($headings)
                    <p>Meeting dates: {{ collect($headings)->map(fn ($heading) => \Illuminate\Support\Carbon::parse(substr($heading, 0, 10))->format('M j'))->unique()->implode(', ') }}</p>
                @endif
            </div>
        @endif
        @if($loop->last)
            <table class="report-signatures"><tr>
            <td>Prepared by:<span></span></td><td>Checked by:<span></span></td><td>Date:<span></span></td>
        </tr></table>
        @endif
        </section>
    @endforeach
@else
    <section class="dtr">
        @include('instructor.attendance-letterhead', ['coverage' => 'Selected Meeting'])
    <table class="meta grid-table">
        <tr><td>Subject: <b>{{ $class['subject_name'] }} ({{ $class['subject_code'] }})</b></td><td>Section: <b>{{ $class['section'] }}</b></td></tr>
        <tr><td>Instructor: <b>{{ $class['instructor'] }}</b></td><td>Meeting: <b>{{ $class['date_label'] }} &middot; {{ $class['time_label'] }}</b></td></tr>
    </table>
    @if($class['cancellation_status'])<p>{{ $class['cancellation_status'] === 'approved' ? 'Class Cancelled' : 'Cancellation Pending' }}</p>@endif
    <table class="summary grid-table"><tr>
        @foreach(['present' => 'Present / Late', 'absent' => 'Absent', 'excused' => 'Excused', 'pending' => 'Pending'] as $key => $label)
            <td><span class="label">{{ $label }}</span><b>{{ $attendance['summary'][$key] }}</b></td>
        @endforeach
    </tr></table>
    <table class="grid-table meeting">
        <thead><tr><th style="width: 6%">No.</th><th style="width: 22%">Student No.</th><th class="name" style="width: 42%">Student Name</th><th style="width: 15%">Time In</th><th style="width: 15%">Status</th></tr></thead>
        <tbody>
        @forelse($attendance['students'] as $student)
            <tr><td>{{ $loop->iteration }}</td><td>{{ $student['student_no'] }}</td><td class="name">{{ $student['name'] }}</td><td>{{ $student['time_in'] ?? '—' }}</td><td class="status {{ $student['status'] }}">{{ ucfirst($student['status']) }}</td></tr>
        @empty
            <tr><td colspan="5">No eligible students for this meeting.</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="report-signatures"><tr>
            <td>Prepared by:<span></span></td><td>Checked by:<span></span></td><td>Date:<span></span></td>
        </tr></table>
    </section>
@endisset
</body>
</html>
