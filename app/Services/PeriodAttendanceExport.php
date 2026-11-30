<?php

namespace App\Services;

use App\Models\Instructor;
use App\Models\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Http\Response;

class PeriodAttendanceExport
{
    public function download(Schedule $schedule, Collection $linked, array $period, Instructor $instructor, callable $attendance, string $format = 'pdf'): Response
    {
        $cutoff = min(today()->toDateString(), $period['end']);
        $section = $schedule->section;
        $subject = $schedule->subject;
        $filename = Str::slug(implode(' ', ['attendance', $subject->subject_code, $section->section_name, $period['label'], $period['start'], $period['end']])).'.pdf';

        $headings = [];
        $roster = [];
        $totals = ['present', 'late', 'absent', 'excused'];
        $days = $linked->groupBy(fn ($meeting) => strtolower($meeting->day));
        for ($date = Carbon::parse($period['start']); $date->toDateString() <= $cutoff; $date->addDay()) {
            foreach ($days->get(strtolower($date->format('l')), []) as $meeting) {
                $data = $attendance($meeting, $date);
                $cancelled = $data['class']['cancellation_status'] === 'approved';
                $column = count($headings);
                $headings[] = $date->toDateString().' '.$data['class']['time_label'].($cancelled ? ' (Cancelled)' : '');
                foreach ($data['students'] as $student) {
                    $id = $student['student_no'];
                    $roster[$id] ??= ['name' => $student['name'], 'cells' => [], 'totals' => array_fill_keys($totals, 0)];
                    $status = $cancelled ? 'cancelled' : $student['status'];
                    $roster[$id]['cells'][$column] = ucfirst($status);
                    if (isset($roster[$id]['totals'][$status])) {
                        $roster[$id]['totals'][$status]++;
                    }
                }
            }
        }
        uasort($roster, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        if ($format === 'xlsx') {
            return app(InstructorAttendanceWorkbook::class)->period($filename, $headings, $roster, $totals);
        }

        return app(AttendancePdf::class)->download($filename, compact('subject', 'section', 'period', 'instructor', 'cutoff', 'headings', 'roster', 'totals'));
    }
}