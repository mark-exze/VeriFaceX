<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportStudentsRequest;
use App\Services\Students\StudentSpreadsheetImporter;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class StudentImportController extends Controller
{
    public function __invoke(ImportStudentsRequest $request, StudentSpreadsheetImporter $importer): RedirectResponse
    {
        $credentials = $importer->import($request->file('student_file'));
        $rows = collect($importer->report);
        $summary = $rows->where('status', 'imported')->count().' imported; '
            .$rows->where('status', 'skipped')->count().' skipped; '
            .$rows->where('status', 'failed')->count().' failed. '
            .$rows->where('email_status', 'accepted_unconfirmed')->count().' emails accepted by transport (delivery unconfirmed); '
            .$rows->where('email_status', 'not_accepted_or_unknown')->count().' not accepted or outcome unknown.';

        return redirect()->route('admin.students')
            ->with('success', $summary)
            ->with('student_import_results', $importer->report)
            ->with('created_student_credentials', $credentials);
    }

    public function template(): Response
    {
        $csv = "university_id,first_name,middle_name,last_name,email,program,year_level,section\r\n".
            "A23-01-00001,Juan,,Dela Cruz,juan.delacruz@vsu.edu.ph,BSIT,4,A\r\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="verifacex-student-import-template.csv"',
        ]);
    }
}
