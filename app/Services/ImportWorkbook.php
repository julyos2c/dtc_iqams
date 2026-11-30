<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as Reader;
use ZipArchive;

class ImportWorkbook
{
    public static function rows(Request $request, array $columns): array
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:2048']);
        $path = $request->file('file')->getRealPath();
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Choose a valid Excel workbook.']);
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($size > 16 * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'The workbook is too large. Use the blank template.']);
        }

        try {
            $reader = new Reader;
            $info = $reader->listWorksheetInfo($path)[0];
            if ($info['totalRows'] > 100 + 1 || $info['totalColumns'] > count($columns)) {
                throw ValidationException::withMessages(['file' => 'Use the template columns and up to 100 rows.']);
            }
            $reader->setReadDataOnly(true)->setLoadSheetsOnly([$info['worksheetName']]);
            $book = $reader->load($path);
            $rows = $book->getSheet(0)->rangeToArray('A1:'.chr(64 + count($columns)).max(1, $info['totalRows']), null, false, false);
            $book->disconnectWorksheets();
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages(['file' => 'The workbook could not be read. Use the Excel template.']);
        }
        $header = array_shift($rows);
        if (! array_filter($header) && ! array_filter($rows, fn ($row) => count(array_filter($row)) > 0)) {
            throw ValidationException::withMessages(['file' => 'The workbook is empty. Fill in the Excel template and upload it again.']);
        }
        if ($header !== $columns) {
            throw ValidationException::withMessages(['file' => 'Use the column headings in the downloadable template.']);
        }
        return $rows;
    }
}
