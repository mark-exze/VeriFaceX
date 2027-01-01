<?php

namespace App\Services\Students;

use App\Models\User;
use TCPDF;

class StudentCredentialPdf
{
    /**
     * A wide, low-row PDF417 layout suited to the university ID format.
     *
     * The previous 2:1 / level-6 configuration produced a very dense 96-row
     * symbol. This 8:1 / level-2 configuration retains error correction while
     * keeping the short University ID payload to roughly 20 rows.
     */
    public const BARCODE_TYPE = 'PDF417,8,2';

    public function render(User $student): string
    {
        $pdf = new TCPDF('L', 'mm', [86, 54], true, 'UTF-8', false);
        $pdf->SetCreator('VeriFaceX');
        $pdf->SetTitle("Student barcode - {$student->university_id}");
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(6, 5, 6);
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 11);
        $pdf->Cell(0, 5, 'VeriFaceX Student ID', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 7.5);
        $pdf->Cell(0, 4, $student->full_name, 0, 1, 'C');
        $pdf->write2DBarcode($student->university_id, self::BARCODE_TYPE, 7, 17, 72, 20, [
            'border' => false,
            'padding' => 0,
            'fgcolor' => [0, 0, 0],
            'bgcolor' => [255, 255, 255],
        ], 'N');
        $pdf->SetY(40);
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(0, 5, $student->university_id, 0, 0, 'C');

        return $pdf->Output('', 'S');
    }
}
