<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Http\Response;

class AttendancePdf
{
    public function download(string $filename, array $data): Response
    {
        $pdf = new Dompdf;
        $pdf->loadHtml(view('instructor.attendance-pdf', $data)->render(), 'UTF-8');
        $pdf->setPaper('a4', isset($data['period']) ? 'landscape' : 'portrait');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
