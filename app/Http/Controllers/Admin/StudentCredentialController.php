<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Students\StudentCredentialPdf;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\Response;

class StudentCredentialController extends Controller
{
    public function show(User $student): View
    {
        $this->ensureStudent($student);

        return view('admin.student-barcode', compact('student'));
    }

    public function image(User $student): Response
    {
        $this->ensureStudent($student);
        $barcode = new \TCPDF2DBarcode($student->university_id, StudentCredentialPdf::BARCODE_TYPE);

        return response($barcode->getBarcodeSVGcode(1, 3), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(User $student, StudentCredentialPdf $pdf): Response
    {
        $this->ensureStudent($student);

        return $this->pdfResponse($student, $pdf, 'attachment');
    }

    public function preview(User $student, StudentCredentialPdf $pdf): Response
    {
        $this->ensureStudent($student);

        return $this->pdfResponse($student, $pdf, 'inline');
    }

    private function ensureStudent(User $student): void
    {
        abort_unless($student->role === 'Student', 404);
        $student->loadMissing('academicSection');
    }

    private function pdfResponse(User $student, StudentCredentialPdf $pdf, string $disposition): Response
    {
        return response($pdf->render($student), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="verifacex-'.$student->university_id.'-pdf417.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
