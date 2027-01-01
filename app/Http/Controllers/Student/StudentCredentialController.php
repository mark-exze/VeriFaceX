<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\Students\StudentCredentialPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StudentCredentialController extends Controller
{
    public function preview(Request $request, StudentCredentialPdf $pdf): Response
    {
        return $this->pdfResponse($request, $pdf, 'inline');
    }

    public function image(Request $request): Response
    {
        $barcode = new \TCPDF2DBarcode($request->user()->university_id, StudentCredentialPdf::BARCODE_TYPE);
        $svg = $barcode->getBarcodeSVGcode(1, 3);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(Request $request, StudentCredentialPdf $pdf): Response
    {
        return $this->pdfResponse($request, $pdf, 'attachment');
    }

    private function pdfResponse(Request $request, StudentCredentialPdf $pdf, string $disposition): Response
    {
        $student = $request->user();

        return response($pdf->render($student), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="verifacex-'.$student->university_id.'-pdf417.pdf"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
