<?php

namespace App\Services;

use App\Models\Instructor;
use App\Models\Schedule;
use App\Models\Section;
use App\Models\Subject;
use App\Rules\ValidScheduleTimeWindow;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ScheduleWorkbook
{
    public const COLUMNS = ['subject_code', 'employee_no', 'section', 'days', 'start_time', 'end_time', 'room'];
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function resolve(array $row): array
    {
        $sectionQuery = Section::active();
        $sections = preg_match('/^#(\d+)$/', $row['section'], $match)
            ? $sectionQuery->whereKey($match[1])->pluck('id')
            : $sectionQuery->where('section_name', $row['section'])->limit(2)->pluck('id');
        $data = [
            'subject_id' => Subject::active()->where('subject_code', $row['subject_code'])->value('id'),
            'instructor_id' => Instructor::where('employee_no', $row['employee_no'])->value('id'),
            'section_id' => $sections->count() === 1 ? $sections->first() : null,
            'days' => array_map('trim', explode(',', strtolower($row['days']))),
            'start_time' => $row['start_time'],
            'end_time' => $row['end_time'],
            'room' => $row['room'],
        ];

        return Validator::make($data, [
            'subject_id' => 'required',
            'instructor_id' => 'required',
            'section_id' => 'required',
            'days.*' => ['required', 'distinct', Rule::in(self::DAYS)],
            'start_time' => 'required|date_format:H:i',
            'end_time' => ['required', 'date_format:H:i', new ValidScheduleTimeWindow($data['start_time'])],
            'room' => 'required|string|max:50',
            'days' => 'required|array',
        ], [
            'subject_id.required' => 'Enter an active subject code.',
            'instructor_id.required' => 'Enter an existing instructor employee number.',
            'section_id.required' => $sections->count() > 1 ? 'Multiple sections match. Use # followed by the section ID.' : 'Enter an active section.',
            'days.*.in' => 'Use full weekday names separated by commas.',
            'start_time.date_format' => 'Enter the start time with AM or PM, for example 8:30 AM.',
            'end_time.date_format' => 'Enter the end time with AM or PM, for example 2:05 PM.',
        ])->validate();
    }

    public function conflict(array $data, array $accepted = []): ?string
    {
        $existing = Schedule::active()->where(function ($query) use ($data) {
            $query->where('instructor_id', $data['instructor_id'])->orWhere('section_id', $data['section_id'])
                ->orWhereRaw('LOWER(TRIM(room)) = ?', [Str::lower($data['room'])]);
        })->get(['instructor_id', 'section_id', 'room', 'day', 'start_time', 'end_time']);

        foreach ($existing as $meeting) {
            $reason = $this->overlap($data, $meeting->toArray() + ['days' => [$meeting->day]]);
            if ($reason) {
                return "$reason conflicts with an existing schedule.";
            }
        }
        foreach ($accepted as $number => $other) {
            if ($reason = $this->overlap($data, $other)) {
                return "$reason conflicts with workbook row $number.";
            }
        }

        return null;
    }

    private function overlap(array $a, array $b): ?string
    {
        $resource = match (true) {
            $a['instructor_id'] == $b['instructor_id'] => 'Instructor',
            $a['section_id'] == $b['section_id'] => 'Section',
            Str::lower($a['room']) === Str::lower(trim($b['room'])) => 'Room',
            default => null,
        };
        if ($resource === null) {
            return null;
        }
        foreach ($this->intervals($a) as [$start, $end]) {
            foreach ($this->intervals($b) as [$otherStart, $otherEnd]) {
                if ($start < $otherEnd && $end > $otherStart) {
                    return $resource;
                }
            }
        }
        return null;
    }

    private function intervals(array $data): array
    {
        $intervals = [];
        $minutes = static fn ($time) => (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
        foreach ($data['days'] as $day) {
            $offset = array_search($day, self::DAYS, true) * 1440;
            $start = $offset + $minutes($data['start_time']);
            $end = $offset + $minutes($data['end_time']);
            if ($end < $start) {
                $end += 1440;
            }
            $intervals[] = [$start, $end];
            if ($end > 10080) {
                $intervals[] = [0, $end - 10080];
            }
        }
        return $intervals;
    }
}
