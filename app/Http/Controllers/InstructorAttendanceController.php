<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Schedule;
use App\Models\Student;
use App\Services\EnrollmentWorkflow;
use App\Services\PersonnelAttendancePages;
use App\Services\ScheduleOccurrenceResolver;
use App\Services\StudentScheduleEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Response;

class InstructorAttendanceController extends Controller
{
    public function history(Request $request, PersonnelAttendancePages $pages)
    {
        return view('instructor.history', $pages->history($request->user(), $request->only([
            'from', 'to', 'status', 'punctuality', 'page', 'per_page',
        ])));
    }

    public function summary(Request $request, PersonnelAttendancePages $pages)
    {
        return view('instructor.summary', $pages->monthly(
            $request->user(),
            (int) $request->input('month', now()->month),
            (int) $request->input('year', now()->year),
        ));
    }

    public function issues(Request $request, PersonnelAttendancePages $pages)
    {
        return view('instructor.issues', $pages->issues($request->user()));
    }

    public function schedule(Request $request)
    {
        $instructor = $request->user()->instructor;
        abort_unless($instructor, 403);
        $dayOrder = collect(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday']);
        $scheduleGroups = $instructor->schedules()->active()
            ->select(['id', 'subject_id', 'instructor_id', 'section_id', 'day', 'start_time', 'end_time', 'room', 'recurring_schedule_group_id'])
            ->with(['subject:id,subject_code,subject_name', 'section:id,section_name'])
            ->orderBy('start_time')->get()
            ->groupBy(fn (Schedule $schedule) => $schedule->recurring_schedule_group_id ?? implode('|', [
                'legacy',
                $schedule->subject_id,
                $schedule->section_id,
                $schedule->instructor_id,
                substr((string) $schedule->start_time, 0, 5),
                substr((string) $schedule->end_time, 0, 5),
                $schedule->room,
            ]))
            ->map(function ($schedules) use ($dayOrder) {
                $first = $schedules->first();
                $byDay = $schedules->keyBy('day');
                $days = $dayOrder->filter(fn (string $day) => $byDay->has($day))->values();

                return [
                    'key' => 'schedule-'.$first->id,
                    'roster_url' => $first->recurring_schedule_group_id ? route('instructor.subjects.show', $first->recurring_schedule_group_id) : null,
                    'subject_code' => $first->subject?->subject_code ?? 'Subject',
                    'subject_name' => $first->subject?->subject_name ?? 'Unnamed subject',
                    'section' => $first->section?->section_name ?? 'No section',
                    'room' => $first->room ?: 'TBD',
                    'start_time' => Carbon::parse($first->start_time)->format('g:i A'),
                    'end_time' => Carbon::parse($first->end_time)->format('g:i A'),
                    'days_label' => $days->map(fn (string $day) => $this->shortDay($day))->implode(''),
                    'days' => $days->map(fn (string $day) => [
                        'name' => $day,
                        'label' => ucfirst($day),
                        'schedule_id' => $byDay[$day]->id,
                    ])->values(),
                ];
            })->values();

        $cancellations = \App\Models\ClassCancellationRequest::where('requester_id', $request->user()->id)->with('schedule.subject')->latest()->limit(30)->get();
        $approvedLeaves = $request->user()->leaveRequests()->where('status', 'approved')->whereDate('end_date', '>=', now()->toDateString())->orderBy('start_date')->get();
        $leaveClasses = $approvedLeaves->map(function ($leave) use ($scheduleGroups) {
            $classes = $scheduleGroups->flatMap(fn ($group) => collect($group['days'])->filter(function ($day) use ($leave) {
                $first = $leave->start_date->copy()->startOfDay();
                if (strtolower($first->format('l')) !== $day['name']) $first->next($day['name']);
                return $first->lessThanOrEqualTo($leave->end_date->copy()->endOfDay());
            })->map(fn ($day) => $group['subject_code'].' · '.$group['section'].' · '.$day['label'].' '.$group['start_time']));
            return ['leave' => $leave, 'classes' => $classes];
        });
        return view('instructor.schedule', compact('instructor', 'scheduleGroups', 'cancellations', 'leaveClasses'));
    }

    public function classAttendancePage(Request $request, Schedule $schedule)
    {
        $instructor = $request->user()->instructor;
        abort_unless($instructor && $schedule->instructor_id === $instructor->id, 403);
        $group = $this->schedule($request)->getData()['scheduleGroups']
            ->first(fn ($group) => collect($group['days'])->contains('schedule_id', $schedule->id));
        abort_unless($group, 404);

        return view('instructor.class-attendance', compact('group'));
    }

    public function classAttendance(
        Request $request,
        Schedule $schedule,
        ScheduleOccurrenceResolver $occurrences,
        StudentScheduleEligibility $eligibility,
    ): JsonResponse {
        return response()->json($this->classAttendanceData($request, $schedule, $occurrences, $eligibility))
            ->header('Cache-Control', 'no-store');
    }

    public function downloadClassAttendance(
        Request $request,
        Schedule $schedule,
        ScheduleOccurrenceResolver $occurrences,
        StudentScheduleEligibility $eligibility,
    ): Response {
        $format = $request->validate(['format' => ['sometimes', 'required', 'in:pdf,xlsx']])['format'] ?? 'pdf';
        if ($request->hasAny(['start', 'end'])) {
            $instructor = $request->user()->instructor;
            abort_unless($instructor && $schedule->instructor_id === $instructor->id, 403);
            $range = $request->validate([
                'start' => ['required', 'date_format:Y-m-d'],
                'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
                'grading_period' => ['nullable', 'string', 'max:50'],
            ]);
            $linked = $instructor->schedules()->active()->where('subject_id', $schedule->subject_id)
                ->where('section_id', $schedule->section_id)->where('recurring_schedule_group_id', $schedule->recurring_schedule_group_id);
            if (! $schedule->recurring_schedule_group_id) {
                $linked->where('start_time', $schedule->start_time)->where('end_time', $schedule->end_time)->where('room', $schedule->room);
            }
            return app(\App\Services\PeriodAttendanceExport::class)->download(
                $schedule, $linked->with(['subject', 'section'])->orderBy('start_time')->orderBy('id')->get(),
                $range + ['label' => 'Date range'], $instructor,
                fn ($meeting, $date) => $this->meetingAttendance($meeting, $date, $instructor, $occurrences, $eligibility),
                $format,
            );
        }
        $attendance = $this->classAttendanceData($request, $schedule, $occurrences, $eligibility);
        $class = $attendance['class'];
        $filename = 'class-attendance-'.Str::slug($class['subject_code']).'-'.Str::slug($class['section']).'-'.$class['date'].'.pdf';

        if ($format === 'xlsx') {
            return app(\App\Services\InstructorAttendanceWorkbook::class)->meeting($filename, $attendance);
        }

        return app(\App\Services\AttendancePdf::class)->download($filename, compact('class', 'attendance'));
    }

    private function classAttendanceData(
        Request $request,
        Schedule $schedule,
        ScheduleOccurrenceResolver $occurrences,
        StudentScheduleEligibility $eligibility,
    ): array {
        $instructor = $request->user()->instructor;
        abort_unless($instructor && $schedule->instructor_id === $instructor->id, 403);

        $validated = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = Carbon::createFromFormat('!Y-m-d', $validated['date'], config('app.timezone'));

        return $this->meetingAttendance($schedule, $date, $instructor, $occurrences, $eligibility);
    }

    private function meetingAttendance(
        Schedule $schedule,
        Carbon $date,
        \App\Models\Instructor $instructor,
        ScheduleOccurrenceResolver $occurrences,
        StudentScheduleEligibility $eligibility,
    ): array {
        $occurrence = $occurrences->forDate($schedule, $date);

        if (! $occurrence) {
            throw ValidationException::withMessages([
                'date' => 'The selected date is not a valid class day for this schedule.',
            ]);
        }

        $schedule->loadMissing(['subject:id,subject_code,subject_name', 'section:id,section_name']);
        $roster = $eligibility->studentsForSchedule($schedule, $occurrence->startsAt);
        if (app(EnrollmentWorkflow::class)->enabled()) {
            // Preserve recorded history and include students approved mid-session
            // if they actually scanned, without assigning them a retroactive absence.
            $roster = Student::query()->where(fn ($query) => $query
                ->whereIn('students.id', $roster->select('students.id'))
                ->orWhereIn('students.user_id', AttendanceLog::canonical()->where('schedule_id', $schedule->id)
                    ->where('attendance_type', 'time_in')->whereBetween('scan_time', [$occurrence->opensAt, $occurrence->endsAt])->select('user_id')));
        }
        $students = $roster
            ->select(['id', 'user_id', 'student_no', 'first_name', 'last_name', 'middle_name', 'section_id', 'status'])
            ->orderBy('last_name')->orderBy('first_name')->get();

        $logs = AttendanceLog::canonical()->where('schedule_id', $schedule->id);
        \App\Services\ScannerCoverage::filterStored($logs, 'attendance_logs');
        $logs = $logs
            ->whereBetween('scan_time', [$occurrence->opensAt, $occurrence->endsAt])
            ->where('attendance_type', 'time_in')
            ->whereIn('user_id', $students->pluck('user_id'))
            ->select(['id', 'user_id', 'scan_time', 'status'])
            ->orderBy('scan_time')->get()->keyBy('user_id');
        $cutoffPassed = now(config('app.timezone'))->greaterThan($occurrence->presentUntil)
            && !\App\Services\ScannerCoverage::held('class', (string) $schedule->id, $date);
        $cancellationStatus = app(\App\Services\ClassCancellationService::class)->status($occurrence);

        $rows = $students->map(function (Student $student) use ($logs, $cutoffPassed, $cancellationStatus) {
            $log = $logs->get($student->user_id);
            $status = $log?->status ?? ($cutoffPassed && ! $cancellationStatus ? 'absent' : 'pending');
            $hasScan = $log && $log->status !== 'absent';

            return [
                'student_no' => $student->student_no,
                'name' => $student->fullName(),
                // Automatic absence rows retain their occurrence timestamp for reporting,
                // but they are not student QR scans and must never appear as a time-in.
                'time_in' => $hasScan ? $log->scan_time->timezone(config('app.timezone'))->format('g:i A') : null,
                'status' => $status,
                'recorded' => $hasScan,
            ];
        })->values();

        return [
            'class' => [
                'schedule_id' => $schedule->id,
                'cancellation_status' => $cancellationStatus,
                'subject_code' => $schedule->subject?->subject_code ?? 'Subject',
                'subject_name' => $schedule->subject?->subject_name ?? 'Unnamed subject',
                'instructor' => $instructor->fullName(),
                'section' => $schedule->section?->section_name ?? 'No section',
                'room' => $schedule->room ?: 'TBD',
                'date' => $date->toDateString(),
                'date_label' => $date->format('l, F j, Y'),
                'time_label' => $occurrence->startsAt->format('g:i A').' - '.$occurrence->endsAt->format('g:i A'),
            ],
            'summary' => [
                'present' => $cancellationStatus === 'approved' ? 0 : $rows->whereIn('status', ['present', 'late'])->count(),
                'absent' => $cancellationStatus === 'approved' ? 0 : $rows->where('status', 'absent')->count(),
                'excused' => $cancellationStatus === 'approved' ? 0 : $rows->where('status', 'excused')->count(),
                'pending' => $cancellationStatus === 'approved' ? 0 : $rows->where('status', 'pending')->count(),
            ],
            'has_students' => $rows->isNotEmpty(),
            'has_records' => $rows->contains('recorded', true),
            'students' => $rows,
        ];
    }

    private function shortDay(string $day): string
    {
        return match ($day) {
            'tuesday' => 'T',
            'thursday' => 'Th',
            'saturday' => 'Sa',
            'sunday' => 'Su',
            default => strtoupper(substr($day, 0, 1)),
        };
    }
}
