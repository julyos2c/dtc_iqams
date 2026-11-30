<?php

namespace App\Services;

use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class InstructorAttendanceWorkbook
{
    public function meeting(string $filename, array $attendance): Response
    {
        $class = $attendance['class'];
        $rows = [
            [$class['subject_code'], $class['section'], $class['date'], $class['time_label']],
            ['Student No.', 'Student Name', 'Time In', 'Status'],
        ];
        foreach ($attendance['students'] as $student) {
            $rows[] = [(string) $student['student_no'], $student['name'], $student['time_in'],
                $class['cancellation_status'] === 'approved' ? 'Cancelled' : ucfirst($student['status'])];
        }
        $rows[] = [];
        $rows[] = ['Present / Late', 'Absent', 'Excused', 'Pending'];
        $rows[] = array_values($attendance['summary']);

        return $this->download($filename, $rows);
    }

    public function period(string $filename, array $headings, array $roster, array $totals): Response
    {
        $rows = [['Student No.', 'Student Name', ...$headings, ...array_map('ucfirst', $totals)]];
        foreach ($roster as $id => $student) {
            $row = [(string) $id, $student['name']];
            foreach (array_keys($headings) as $column) {
                $row[] = $student['cells'][$column] ?? null;
            }
            $rows[] = [...$row, ...array_values($student['totals'])];
        }

        return $this->download($filename, $rows);
    }

    private function download(string $filename, array $rows): Response
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Class attendance');
        $stream = fopen('php://temp', 'w+b');
        try {
            foreach ($rows as $row => $values) {
                foreach ($values as $column => $value) {
                    if ($value === null) {
                        continue;
                    }
                    $cell = Coordinate::stringFromColumnIndex($column + 1).($row + 1);
                    $sheet->setCellValueExplicit($cell, $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
            foreach ($sheet->getColumnIterator() as $column) {
                $sheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
            }
            (new Xlsx($book))->save($stream);
            rewind($stream);

            return response(stream_get_contents($stream), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.pathinfo($filename, PATHINFO_FILENAME).'.xlsx"',
                'Cache-Control' => 'private, no-store',
            ]);
        } finally {
            fclose($stream);
            $book->disconnectWorksheets();
        }
    }
}
