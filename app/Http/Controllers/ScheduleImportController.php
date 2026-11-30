<?php

namespace App\Http\Controllers;

use App\Models\Instructor;
use App\Models\Schedule;
use App\Models\Section;
use App\Models\Subject;
use App\Services\AuditLogger;
use App\Services\ImportWorkbook;
use App\Services\ScheduleWorkbook;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ScheduleImportController extends Controller
{
    public function index()
    {
        return view('schedules.import');
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Schedules');
            $sheet->fromArray(ScheduleWorkbook::COLUMNS);
            $sheet->getStyle('A1:G1')->getFont()->setBold(true);
            $sheet->getStyle('A2:G101')->getNumberFormat()->setFormatCode('@');
            foreach (range('A', 'G') as $col) {
                $sheet->getColumnDimension($col)->setWidth($col === 'D' ? 36 : 22);
            }
            $sheet->freezePane('A2');
            $instructors = Instructor::orderBy('employee_no')->whereNotNull('employee_no')->where('employee_no', '!=', '')
                ->cursor()->map(fn ($instructor) => [$instructor->employee_no, $instructor->fullName()]);
            $this->addChoices($book, $sheet, 'Instructors', 'EmployeeNumbers', 'B', ['Employee no.', 'Instructor'], $instructors);

            $sections = Section::active()->with('course:id,course_code')->orderBy('section_name')->orderBy('id')->get();
            $nameCounts = $sections->countBy(fn ($section) => Str::lower($section->section_name));
            $sectionRows = $sections->map(function ($section) use ($nameCounts) {
                $name = $section->section_name;
                $value = $nameCounts[Str::lower($name)] > 1 || preg_match('/^#\d+$/', $name) ? '#'.$section->id : $name;
                return [$value, $name, $section->course->course_code, $section->school_year, $section->semester];
            });
            $this->addChoices($book, $sheet, 'Sections', 'ScheduleSections', 'C',
                ['Section entry', 'Section name', 'Course', 'School year', 'Semester'], $sectionRows);

            $rooms = Schedule::active()->selectRaw('TRIM(room) as room_name')->whereRaw("TRIM(room) <> ''")
                ->distinct()->orderBy('room_name')->pluck('room_name')->unique(fn ($room) => Str::lower($room))
                ->map(fn ($room) => [$room]);
            $this->addChoices($book, $sheet, 'Rooms', 'ScheduleRooms', 'G', ['Room'], $rooms, true);
            $subjects = $book->createSheet()->setTitle('Subjects');
            $subjects->fromArray(['Subject code', 'Subject name']);
            $subjects->getStyle('A1:B1')->getFont()->setBold(true);
            $subjects->getColumnDimension('A')->setWidth(22);
            $subjects->getColumnDimension('B')->setWidth(55);
            $row = 2;
            foreach (Subject::active()->orderBy('subject_code')->cursor() as $subject) {
                $subjects->setCellValueExplicit("A$row", $subject->subject_code, DataType::TYPE_STRING);
                $subjects->setCellValueExplicit("B$row", $subject->subject_name, DataType::TYPE_STRING);
                $row++;
            }
            if ($row > 2) {
                $book->addNamedRange(new NamedRange('SubjectCodes', $subjects, '$A$2:$A$'.($row - 1)));
                $sheet->setDataValidation('A2:A101', (new DataValidation)->setType(DataValidation::TYPE_LIST)
                    ->setFormula1('SubjectCodes')->setShowDropDown(true)->setAllowBlank(true)
                    ->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)
                    ->setError('Choose a subject code from the list.'));
            } else {
                $subjects->setCellValue('A2', 'No active subjects. Add a subject and download the template again.');
            }
            $days = array_map('ucfirst', ScheduleWorkbook::DAYS);
            $choices = array_merge($days, ['Monday, Wednesday, Friday', 'Tuesday, Thursday']);
            $combinations = [[]];
            foreach ($days as $day) {
                foreach ($combinations as $previous) {
                    $next = [...$previous, $day];
                    $combinations[] = $next;
                    $choices[] = implode(', ', $next);
                }
            }
            $choices = array_values(array_unique($choices));
            $options = $book->createSheet()->setTitle('Day options');
            $options->fromArray(array_chunk($choices, 1));
            $options->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            $book->addNamedRange(new NamedRange('ScheduleDays', $options, '$A$1:$A$'.count($choices)));
            $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)
                ->setFormula1('ScheduleDays')->setShowDropDown(true)->setAllowBlank(true)
                ->setShowErrorMessage(true)->setErrorStyle(DataValidation::STYLE_STOP)
                ->setError('Choose the meeting days from the dropdown.');
            $sheet->setDataValidation('D2:D101', $validation);
            $sheet->getStyle('E2:F101')->getNumberFormat()->setFormatCode('h:mm AM/PM');
            $timeHint = (new DataValidation)->setShowInputMessage(true)
                ->setPromptTitle('Time format (h:mm AM/PM)')
                ->setPrompt('Enter the hour first (1–12), then the minutes and AM or PM. Examples: 8:30 AM and 2:05 PM.');
            $sheet->setDataValidation('E2:F101', $timeHint);
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'schedule-import-template.xlsx');
    }

    private function addChoices(Spreadsheet $book, Worksheet $sheet, string $title, string $range, string $column,
        array $headers, iterable $rows, bool $allowNew = false): void
    {
        $options = $book->createSheet()->setTitle($title);
        $options->fromArray($headers);
        $options->getStyle('A1:'.$options->getHighestColumn().'1')->getFont()->setBold(true);
        foreach (range('A', $options->getHighestColumn()) as $letter) {
            $options->getColumnDimension($letter)->setWidth($letter === 'B' ? 40 : 22);
        }
        $number = 2;
        foreach ($rows as $row) {
            foreach ($row as $offset => $value) {
                $options->setCellValueExplicit([$offset + 1, $number], (string) $value, DataType::TYPE_STRING);
            }
            $number++;
        }
        if ($number === 2) {
            $options->setCellValue('A2', $allowNew ? 'Type a new room on the Schedules sheet.' : 'No entries available.');
            return;
        }
        $book->addNamedRange(new NamedRange($range, $options, '$A$2:$A$'.($number - 1)));
        $sheet->setDataValidation($column.'2:'.$column.'101', (new DataValidation)->setType(DataValidation::TYPE_LIST)
            ->setFormula1($range)->setShowDropDown(true)->setAllowBlank(true)->setShowErrorMessage(! $allowNew)
            ->setErrorStyle(DataValidation::STYLE_STOP)->setError('Choose an entry from the list.'));
    }

    public function preview(Request $request, ScheduleWorkbook $workbook)
    {
        try {
            $rows = ImportWorkbook::rows($request, ScheduleWorkbook::COLUMNS);
        } catch (ValidationException $e) {
            return to_route('schedules.import')->withErrors($e->errors());
        }

        $preview = $accepted = $ready = [];
        foreach ($rows as $index => $cells) {
            $row = array_combine(ScheduleWorkbook::COLUMNS, array_map(fn ($cell) => trim((string) $cell), $cells));
            if (implode('', $row) === '') {
                continue;
            }
            $input = $row;
            foreach (['start_time', 'end_time'] as $field) {
                $value = $row[$field];
                if (is_numeric($value) && $value >= 0 && $value < 1) {
                    $input[$field] = gmdate('H:i', (int) round((float) $value * 86400));
                } elseif (preg_match('/^(0?[1-9]|1[0-2]):([0-5]\d)\s*(am|pm)$/i', $value, $parts)) {
                    $hour = (int) $parts[1] % 12 + (strtolower($parts[3]) === 'pm' ? 12 : 0);
                    $input[$field] = sprintf('%02d:%s', $hour, $parts[2]);
                }
                if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $input[$field])) {
                    $row[$field] = \DateTimeImmutable::createFromFormat('!H:i', $input[$field])->format('g:i A');
                }
            }
            $number = $index + 2;
            $errors = [];
            try {
                $data = $workbook->resolve($input);
                if ($reason = $workbook->conflict($data, $accepted)) {
                    $errors[] = $reason;
                } else {
                    $accepted[$number] = $data;
                    $ready[] = ['row' => $input, 'data' => $data];
                }
            } catch (ValidationException $e) {
                $errors = Arr::flatten($e->errors());
            }
            $preview[] = compact('row', 'number', 'errors');
        }
        if (! $preview) {
            return to_route('schedules.import')->withErrors(['file' => 'Add at least one schedule below the headings.']);
        }
        $token = (string) Str::uuid();
        if ($ready) {
            Cache::put($this->key($request, $token), $ready, now()->addMinutes(20));
        }

        return view('schedules.import', ['preview' => $preview, 'count' => count($ready), 'token' => $token]);
    }

    public function confirm(Request $request, ScheduleWorkbook $workbook, AuditLogger $audit)
    {
        $key = $this->key($request, $request->validate(['token' => 'required|uuid'])['token']);
        $lock = Cache::lock('schedule-import-confirm', 300);
        if (! $lock->get()) {
            return to_route('schedules.import')
                ->withErrors(['file' => 'Another schedule import is running. Preview your workbook again.']);
        }
        try {
            $rows = Cache::get($key);
            if (! $rows) {
                return to_route('schedules.import')->withErrors(['file' => 'Preview expired or already imported. Upload the workbook again.']);
            }
            $created = DB::transaction(function () use ($rows, $workbook, $audit, $request) {
                $created = 0;
                foreach ($rows as $item) {
                    $data = $workbook->resolve($item['row']);
                    if ($data != $item['data'] || $workbook->conflict($data)) {
                        throw ValidationException::withMessages(['file' => 'Schedule data changed. Preview the workbook again.']);
                    }
                    $group = (string) Str::uuid();
                    foreach ($data['days'] as $day) {
                        $schedule = Schedule::create(Arr::except($data, ['days']) + ['day' => $day, 'recurring_schedule_group_id' => $group]);
                        $audit->record('record.created', $schedule, ['record' => 'schedule'], $request->user(), $request);
                        $created++;
                    }
                }
                return $created;
            }, 3);
            Cache::forget($key);

            return to_route('schedules.index')->with('success', "$created schedule record(s) imported.");
        } catch (ValidationException|UniqueConstraintViolationException $e) {
            return to_route('schedules.import')->withErrors(['file' => 'Schedule data changed. Preview the workbook again.']);
        } finally {
            $lock->release();
        }
    }

    private function key(Request $request, string $token): string
    {
        return 'schedule-import:'.$request->user()->id.':'.$token;
    }
}
