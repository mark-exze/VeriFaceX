<?php

namespace App\Services\Students;

use App\Models\User;
use App\Rules\InstitutionalEmail;
use App\Rules\SafeText;
use App\Rules\UniversityId;
use App\Services\Accounts\TemporaryPasswordDelivery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Shuchkin\SimpleXLSX;

class StudentSpreadsheetImporter
{
    public array $report = [];

    private const REQUIRED_HEADERS = ['university_id', 'first_name', 'last_name', 'email', 'program', 'year_level', 'section'];

    public function __construct(
        private readonly StudentAccountCreator $accounts,
        private readonly TemporaryPasswordDelivery $passwordDelivery,
    ) {}

    /** @return list<array{user_id: int, university_id: string, name: string, temporary_password: string, email_sent: bool}> */
    public function import(UploadedFile $file): array
    {
        $this->report = [];
        $rows = $this->rows($file);
        $headers = array_map($this->normalizeHeader(...), array_shift($rows) ?? []);
        $missing = array_diff(self::REQUIRED_HEADERS, $headers);

        if ($missing !== []) {
            throw ValidationException::withMessages(['student_file' => 'Missing required columns: '.implode(', ', $missing).'.']);
        }

        if (count($headers) !== count(array_unique($headers))) {
            throw ValidationException::withMessages(['student_file' => 'Duplicate column headers are not allowed.']);
        }

        $created = [];
        $deliveryQueue = [];

        foreach ($rows as $offset => $values) {
            if (collect($values)->every(fn ($value) => trim((string) $value) === '')) {
                continue;
            }

            $rowNumber = $offset + 2;
            $row = array_combine($headers, array_pad(array_slice($values, 0, count($headers)), count($headers), null));
            $row = StudentDataSanitizer::sanitize($row);
            $validator = Validator::make($row, [
                'university_id' => ['bail', 'required', 'string', new UniversityId],
                'first_name' => ['bail', 'required', 'string', 'max:255', new SafeText],
                'middle_name' => ['nullable', 'string', 'max:255', new SafeText],
                'last_name' => ['bail', 'required', 'string', 'max:255', new SafeText],
                'email' => ['bail', 'required', 'string', 'email:filter', 'max:255', new InstitutionalEmail],
                'program' => ['bail', 'required', 'string', 'max:255', new SafeText, Rule::in(['BSIT'])],
                'year_level' => ['required', 'integer', 'between:1,5'],
                'section' => ['bail', 'required', 'string', 'max:2', new SafeText, Rule::in(range('A', 'E'))],
            ]);

            if ($validator->fails()) {
                $this->report[] = ['row' => $rowNumber, 'status' => 'failed', 'email_status' => 'not_attempted', 'detail' => implode(' ', $validator->errors()->all())];

                continue;
            }

            if (User::where('university_id', $row['university_id'])->orWhere('email', $row['email'])->exists()) {
                $this->report[] = ['row' => $rowNumber, 'status' => 'skipped', 'email_status' => 'not_attempted', 'detail' => 'ID or email already exists; no account changed and no invitation resent.'];

                continue;
            }
            try {
                $result = DB::transaction(fn () => $this->accounts->create($validator->validated()));
            } catch (\Throwable) {
                $this->report[] = ['row' => $rowNumber, 'status' => 'failed', 'email_status' => 'not_attempted', 'detail' => 'Account could not be created; no email attempted.'];

                continue;
            }
            $this->report[] = ['row' => $rowNumber, 'status' => 'imported', 'email_status' => 'pending', 'detail' => 'Account created.'];
            $reportIndex = array_key_last($this->report);
            $student = $result['student'];
            $created[] = [
                'user_id' => $student->user_id,
                'university_id' => $student->university_id,
                'name' => $student->full_name,
                'temporary_password' => $result['temporary_password'],
            ];
            $deliveryQueue[] = ['report_index' => $reportIndex, 'student' => $student, 'temporary_password' => $result['temporary_password']];
        }

        if ($this->report === []) {
            throw ValidationException::withMessages(['student_file' => 'The file does not contain any student rows.']);
        }

        foreach ($deliveryQueue as $index => $delivery) {
            $created[$index]['email_sent'] = $this->passwordDelivery->send(
                $delivery['student'],
                $delivery['temporary_password'],
            );
            $status = $created[$index]['email_sent'] ? 'accepted_unconfirmed' : 'not_accepted_or_unknown';
            $created[$index]['email_status'] = $status;
            $this->report[$delivery['report_index']]['email_status'] = $status;
        }

        return $created;
    }

    /** @return list<list<mixed>> */
    private function rows(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) === 'csv') {
            $handle = fopen($file->getRealPath(), 'rb');
            $rows = [];
            while (($row = fgetcsv($handle)) !== false) {
                $rows[] = $row;
            }
            fclose($handle);

            return $rows;
        }

        $spreadsheet = SimpleXLSX::parseFile($file->getRealPath());
        if (! $spreadsheet) {
            throw ValidationException::withMessages(['student_file' => 'The Excel file could not be read. '.SimpleXLSX::parseError()]);
        }

        return $spreadsheet->rows();
    }

    private function normalizeHeader(mixed $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $header));

        return strtolower(preg_replace('/[^a-z0-9]+/i', '_', $header));
    }
}
