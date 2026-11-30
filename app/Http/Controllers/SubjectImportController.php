<?php

namespace App\Http\Controllers;

use App\Models\Subject;
use App\Services\AuditLogger;
use App\Services\ImportWorkbook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SubjectImportController extends Controller
{
    private const COLUMNS = ['subject_code', 'subject_name', 'units'];

    public function index()
    {
        return view('subjects.import');
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle('Subjects');
            $sheet->fromArray(self::COLUMNS);
            $sheet->getStyle('A1:C1')->getFont()->setBold(true);
            $sheet->getColumnDimension('A')->setWidth(22);
            $sheet->getColumnDimension('B')->setWidth(48);
            $sheet->getStyle('A2:A101')->getNumberFormat()->setFormatCode('@');
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'subject-import-template.xlsx');
    }

    public function preview(Request $request)
    {
        try {
            $rows = ImportWorkbook::rows($request, self::COLUMNS);
        } catch (ValidationException $e) {
            return to_route('subjects.import')->withErrors($e->errors());
        }

        $preview = $ready = $seen = [];
        foreach ($rows as $index => $cells) {
            $row = array_combine(self::COLUMNS, array_map(fn ($cell) => trim((string) $cell), $cells));
            if (implode('', $row) === '') {
                continue;
            }
            $number = $index + 2;
            $validator = Validator::make($row, [
                'subject_code' => 'required|string|max:20|unique:subjects,subject_code',
                'subject_name' => 'required|string|max:255',
                'units' => 'required|integer|min:0|max:10',
            ]);
            $errors = $validator->errors()->all();
            $code = Str::lower($row['subject_code']);
            if (isset($seen[$code])) {
                $errors[] = 'Duplicate of row '.$seen[$code].'.';
            }
            if (! $errors) {
                $ready[] = $row;
                $seen[$code] = $number;
            }
            $preview[] = compact('row', 'number', 'errors');
        }
        if (! $preview) {
            return to_route('subjects.import')->withErrors(['file' => 'Add at least one subject below the headings.']);
        }
        $token = (string) Str::uuid();
        if ($ready) {
            Cache::put($this->key($request, $token), $ready, now()->addMinutes(20));
        }

        return view('subjects.import', ['preview' => $preview, 'count' => count($ready), 'token' => $token]);
    }

    public function confirm(Request $request, AuditLogger $audit)
    {
        $token = $request->validate(['token' => 'required|uuid'])['token'];
        $key = $this->key($request, $token);
        $rows = Cache::get($key);
        if (! $rows) {
            return to_route('subjects.import')->withErrors(['file' => 'Preview expired or already imported. Upload the workbook again.']);
        }
        $created = DB::transaction(function () use ($rows, $request, $audit) {
            $count = 0;
            foreach ($rows as $row) {
                $subject = Subject::firstOrCreate(['subject_code' => $row['subject_code']], $row);
                if ($subject->wasRecentlyCreated) {
                    $audit->record('record.created', $subject, ['record' => 'subject'], $request->user(), $request);
                    $count++;
                }
            }
            return $count;
        }, 3);
        Cache::forget($key);
        $skipped = count($rows) - $created;

        return to_route('subjects.index')->with('success', "$created subject(s) imported.".($skipped ? " $skipped already existed at confirmation." : ''));
    }

    private function key(Request $request, string $token): string
    {
        return 'subject-import:'.$request->user()->id.':'.$token;
    }
}
