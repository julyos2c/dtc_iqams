<?php

namespace App\Http\Controllers;

use App\Services\AccountCredentialsSender;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use App\Services\ImportWorkbook;

abstract class PersonnelImportController extends Controller
{
    abstract protected function units(): array;

    public function index()
    {
        return view('instructors.import', ['staff' => static::ROLE === 'staff']);
    }

    public function template()
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet()->setTitle(static::TITLE);
            $sheet->fromArray(static::COLUMNS);
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);
            $sheet->getStyle('A2:A101')->getNumberFormat()->setFormatCode('@');
            foreach (range('A', 'H') as $column) {
                $sheet->getColumnDimension($column)->setWidth(26);
            }
            $sheet->freezePane('A2');
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, static::ROLE.'-import-template.xlsx');
    }

    public function preview(Request $request)
    {
        try {
            return $this->previewWorkbook($request);
        } catch (ValidationException $e) {
            return redirect()->route(static::PREFIX.'.import')->with('error', collect($e->errors())->flatten()->first());
        }
    }

    private function previewWorkbook(Request $request)
    {
        $rows = ImportWorkbook::rows($request, static::COLUMNS);
        $units = $this->units();
        $units = array_change_key_case($units, CASE_LOWER);
        $preview = $ready = $seen = [];
        foreach ($rows as $index => $cells) {
            $row = array_combine(static::COLUMNS, array_map(fn ($cell) => trim((string) $cell), $cells));
            if (implode('', $row) === '') {
                continue;
            }
            $row[static::UNIT_ID] = $units[strtolower($row[static::UNIT_CODE])] ?? null;
            $validator = Validator::make($row, static::REGISTRATION::rules(), [static::UNIT_ID.'.required' => 'Enter an active '.static::UNIT_LABEL.' code.']);
            $errors = $validator->errors()->all();
            foreach (['employee_no', 'email'] as $field) {
                $value = strtolower($row[$field]);
                if ($value !== '' && isset($seen[$field][$value])) {
                    $errors[] = "Duplicate $field (also in row ".$seen[$field][$value].').';
                }
                $seen[$field][$value] ??= $index + 2;
            }
            $preview[] = ['number' => $index + 2, 'row' => $row, 'errors' => $errors];
            if (! $errors) {
                $ready[] = $validator->validated();
            }
        }
        if (! $preview) {
            throw ValidationException::withMessages(['file' => 'Add at least one '.static::ROLE.' below the headings.']);
        }
        $token = null;
        if (count($ready) === count($preview)) {
            $token = (string) Str::uuid();
            Cache::put($this->key($request, $token), $ready, now()->addMinutes(20));
        }
        return view('instructors.import', compact('preview', 'token') + ['staff' => static::ROLE === 'staff']);
    }

    public function confirm(Request $request, AccountCredentialsSender $sender)
    {
        $token = $request->validate(['token' => 'required|uuid'])['token'];
        $key = $this->key($request, $token);
        $rows = Cache::get($key);
        if (! $rows) {
            return redirect()->route(static::PREFIX.'.import')->with('error', 'This preview has expired or was imported. Upload the file again.');
        }
        try {
            $accounts = DB::transaction(function () use ($request, $rows) {
                $accounts = [];
                foreach ($rows as $row) {
                    $data = Validator::make($row, static::REGISTRATION::rules())->validate();
                    [$user, $password] = app(static::REGISTRATION)->create($data, $request->user());
                    app(AuditLogger::class)->record('account.created', $user, ['role' => static::ROLE], $request->user(), $request);
                    $accounts[] = [$user, $password];
                }
                return $accounts;
            });
        } catch (ValidationException|UniqueConstraintViolationException $e) {
            return redirect()->route(static::PREFIX.'.import')->with('error', 'Account or assignment data changed. Preview the file again to see the affected rows.');
        }
        Cache::forget($key);
        $failed = 0;
        foreach ($accounts as [$user, $password]) {
            if (! $sender->send($user, $password)) {
                $failed++;
            }
        }
        return redirect()->route(static::PREFIX.'.index')->with('success', count($accounts).' '.static::ROLE.' accounts imported. '.($failed ? "$failed credentials email(s) could not be sent." : 'Credentials emails sent.'));
    }

    private function key(Request $request, string $token): string
    {
        return static::ROLE.'-import:'.$request->user()->id.':'.$token;
    }
}
