<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_are_instructor_only_and_privacy_links_are_real(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $administrator = $this->user('Administrator');

        $this->get(route('instructor.reports'))->assertRedirect(route('login'));
        $this->actingAs($student)->get(route('instructor.reports'))->assertForbidden();
        $this->actingAs($administrator)->get(route('instructor.reports'))->assertForbidden();
        $this->actingAs($instructor)->get(route('instructor.reports'))
            ->assertOk()
            ->assertSee('Download Student Summary')->assertSee('Download Activity Log')
            ->assertSee('Print This Page')
            ->assertSee(route('instructor.reports.csv'), false);

        $this->get(route('privacy'))->assertOk()->assertSee('Privacy Policy');
        $this->get(route('landing'))->assertSee(route('privacy'), false);
        $this->get(route('login'))->assertSee(route('privacy'), false);
    }

    public function test_report_data_and_csv_are_scoped_to_the_authenticated_instructor(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        $this->attendance($offering, $student, 'Present');

        $otherInstructor = User::create([
            'university_id' => 'REPORT-OTHER-INSTRUCTOR',
            'email' => 'report.other.instructor@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => Role::where('role_name', 'Instructor')->value('role_id'),
            'status' => 'Active',
        ]);
        $otherOffering = CourseOffering::createUnique([
            'course_id' => $offering->course_id,
            'instructor_id' => $otherInstructor->user_id,
            'section_id' => $offering->section_id,
            'semester' => 'Second Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);
        $otherStudent = User::create([
            'university_id' => 'REPORT-OTHER-STUDENT',
            'email' => 'report.other.student@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Other',
            'last_name' => 'Student',
            'role_id' => Role::where('role_name', 'Student')->value('role_id'),
            'status' => 'Active',
        ]);
        $this->attendance($otherOffering, $otherStudent, 'Late');

        $response = $this->actingAs($instructor)->get(route('instructor.reports', ['type' => 'comparison']));
        $response->assertOk()
            ->assertSee($student->university_id)
            ->assertDontSee('REPORT-OTHER-STUDENT')
            ->assertViewHas('summary', fn (array $summary) => $summary['All Activity'] === 1 && $summary['Attendance'] === 1);

        $csv = $this->get(route('instructor.reports.csv'));
        $csv->assertOk()->assertDownload();
        $content = $csv->streamedContent();
        $this->assertStringContainsString($student->university_id, $content);
        $this->assertStringNotContainsString('REPORT-OTHER-STUDENT', $content);

        $this->get(route('instructor.reports', ['offering_ids' => [$otherOffering->offering_id]]))
            ->assertSessionHasErrors('offering_ids.0');
    }

    public function test_schedule_activity_report_unifies_barcode_face_entry_attendance_and_alerts(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        $session = $this->attendance($offering, $student, 'Present');
        $barcodeType = VerificationType::where('type_name', 'Barcode')->value('verification_type_id');
        $faceType = VerificationType::where('type_name', 'Face')->value('verification_type_id');
        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'verification_type_id' => $barcodeType,
            'result' => 'accepted',
            'verified_at' => '2026-08-18 08:04:00',
        ]);
        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'verification_type_id' => $faceType,
            'result' => 'rejected',
            'failure_reason' => 'face_mismatch',
            'verified_at' => '2026-08-18 08:04:30',
        ]);
        $occupancy = OccupancyLog::create([
            'session_id' => $session->session_id,
            'camera_id' => Camera::where('room_id', $session->room_id)->value('camera_id'),
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => 2,
            'observed_at' => '2026-08-18 08:06:00',
        ]);
        EntryEvidence::create([
            'occupancy_log_id' => $occupancy->id,
            'expected_user_id' => $student->user_id,
            'status' => 'capture_unavailable',
            'capture_status' => 'no_face',
            'face_count' => 0,
            'captured_at' => '2026-08-18 08:06:01',
            'expires_at' => '2026-09-17 08:06:01',
        ]);

        $response = $this->actingAs($instructor)->get(route('instructor.reports'));
        $response->assertOk()
            ->assertSee('Schedule Activity Timeline')
            ->assertSee('Barcode verification accepted')
            ->assertSee('Face verification rejected')
            ->assertSee('Room entry detected')
            ->assertSee('Attendance recorded')
            ->assertSee('Attendance and room-count alert')
            ->assertSee('Face Mismatch')
            ->assertViewHas('summary', fn (array $summary) => $summary['Barcode Scans'] === 1
                && $summary['Face Checks'] === 1
                && $summary['Attendance'] === 1
                && $summary['Entries / Exits'] === '1 / 0'
                && $summary['Alerts'] >= 2);

        $this->get(route('instructor.reports', ['activity' => 'barcode']))
            ->assertOk()->assertSee('Barcode verification accepted')->assertDontSee('Face verification rejected');
        $this->get(route('instructor.reports', ['activity' => 'alert']))
            ->assertOk()->assertSee('Face verification rejected')->assertDontSee('Barcode verification accepted');

        $multiFilters = ['activity' => ['barcode', 'face'], 'level' => ['success', 'alert']];
        $this->get(route('instructor.reports', $multiFilters))
            ->assertOk()->assertViewHas('matchingEventCount', 2)
            ->assertSee('Rows per page');
        $this->get(route('instructor.reports', $multiFilters + ['per_page' => 10]))
            ->assertOk()
            ->assertViewHas('timeline', fn ($timeline) => $timeline->perPage() === 10)
            ->assertSee('name="activity[0]"', false);
        $filteredCsv = $this->get(route('instructor.reports.csv', $multiFilters))->streamedContent();
        $this->assertStringContainsString('Barcode,"Barcode accepted"', $filteredCsv);
        $this->assertStringContainsString('Face,"Face mismatch"', $filteredCsv);
        $this->assertStringNotContainsString('Entry,', $filteredCsv);

        $content = $this->get(route('instructor.reports.csv'))->streamedContent();
        $this->assertStringContainsString('Activity,Result', $content);
        $this->assertStringContainsString('Barcode,"Barcode accepted"', $content);
        $this->assertStringContainsString('Face,"Face mismatch"', $content);
        $this->assertStringContainsString('Entry,"Entry counted"', $content);
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($roles) => $roles->where('role_name', $role))->firstOrFail();
    }

    public function test_timeline_paginates_filtered_events_while_csv_exports_every_match(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        for ($day = 1; $day <= 26; $day++) {
            $this->attendance($offering, $student, 'Present', sprintf('2026-08-%02d', $day));
        }

        $filters = ['activity' => ['attendance'], 'offering_ids' => [$offering->offering_id]];
        $this->actingAs($instructor)->get(route('instructor.reports', $filters))
            ->assertOk()->assertViewHas('events', fn ($events) => $events->count() === 25)
            ->assertSee('Rows per page')->assertSee('Go to page 2');
        $this->get(route('instructor.reports', $filters + ['page' => 2]))
            ->assertOk()->assertViewHas('events', fn ($events) => $events->count() === 1)
            ->assertViewHas('matchingEventCount', 26)
            ->assertViewHas('chartData', fn (array $chart) => count($chart['labels']) === 26);
        $csv = $this->get(route('instructor.reports.csv', $filters + ['page' => 2]))->streamedContent();
        $this->assertSame(26, substr_count($csv, 'Attendance,Present'));
        $summary = $this->get(route('instructor.reports.csv', $filters + ['format' => 'summary', 'page' => 2]))->streamedContent();
        $lines = explode("\n", trim($summary));
        $this->assertCount(2, $lines);
        $row = array_combine(str_getcsv($lines[0], escape: ''), str_getcsv($lines[1], escape: ''));
        $this->assertSame($student->university_id, $row['Student ID']);
        $this->assertSame('26', $row['Present']);
    }

    public function test_semester_summary_filters_counts_and_csv_keep_terms_separate(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 11, 23));
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        $other = CourseOffering::createUnique([
            'course_id' => $offering->course_id, 'instructor_id' => $instructor->user_id,
            'section_id' => $offering->section_id, 'academic_year' => '2027-2028',
            'semester' => 'Special Term', 'status' => 'active',
        ]);
        foreach (['Present', 'Late', 'Absent'] as $index => $status) {
            $this->attendance($offering, $student, $status, '2026-08-'.(18 + $index));
        }
        $this->attendance($other, $student, 'Present');
        $filters = ['academic_year' => $offering->academic_year, 'semester' => $offering->semester, 'course_id' => $offering->course_id, 'section_id' => $offering->section_id];
        $response = $this->actingAs($instructor)->get(route('instructor.reports.semester', $filters))->assertOk()
            ->assertSee('Semester Attendance Summary')->assertSee('Download Semester Summary')
            ->assertViewHas('semesterRows', fn ($rows) => $rows->total() === 1 && $rows[0]['present'] === 1 && $rows[0]['late'] === 1 && $rows[0]['absent'] === 1 && $rows[0]['recorded'] === 3);
        if ($directory = getenv('IMPROVEMENT_UI_FIXTURES')) {
            file_put_contents($directory.'/semester-report.html', $response->getContent());
        }
        $csv = $this->get(route('instructor.reports.csv', $filters + ['format' => 'semester', 'activity' => ['face']]))->streamedContent();
        $this->assertStringContainsString('Recorded absences', $csv);
        $this->assertStringNotContainsString('2027-2028', $csv);
        $lines = explode("\n", trim($csv));
        $this->assertCount(2, $lines);
        $row = array_combine(str_getcsv($lines[0], escape: ''), str_getcsv($lines[1], escape: ''));
        $this->assertSame('1', $row['Present']);
        $this->assertSame('1', $row['Late']);
        $this->assertSame('1', $row['Recorded absences']);
        $this->get(route('instructor.reports.semester', ['semester' => 'Unknown Term']))->assertSessionHasErrors('semester');
    }

    public function test_six_month_report_archive_preserves_history_and_exports_boundary_records(): void
    {
        $this->seed();
        $this->travelTo(now(config('attendance.schedule_timezone'))->setDate(2026, 11, 23)->setTime(12, 0));
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        $this->attendance($offering, $student, 'Present', '2026-05-23');
        $this->attendance($offering, $student, 'Late', '2026-05-22');
        $this->actingAs($instructor)->get(route('instructor.reports.semester'))->assertOk()
            ->assertViewHas('semesterRows', fn ($rows) => $rows[0]['present'] === 1 && $rows[0]['late'] === 0);
        $this->get(route('instructor.reports.semester', ['retention' => 'archive']))->assertOk()
            ->assertViewHas('semesterRows', fn ($rows) => $rows[0]['present'] === 0 && $rows[0]['late'] === 1);
        $this->get(route('instructor.reports.semester', ['retention' => 'all']))->assertOk()
            ->assertViewHas('semesterRows', fn ($rows) => $rows[0]['recorded'] === 2);
        $csv = $this->get(route('instructor.reports.csv', ['retention' => 'archive', 'format' => 'semester']))->streamedContent();
        $lines = explode("\n", trim($csv));
        $row = array_combine(str_getcsv($lines[0], escape: ''), str_getcsv($lines[1], escape: ''));
        $this->assertSame('1', $row['Late']);
        $this->assertDatabaseCount('attendance_records', 2);
        $this->assertDatabaseCount('attendance_sessions', 2);
        $this->get(route('instructor.reports.semester', ['retention' => 'purge']))->assertSessionHasErrors('retention');
    }

    public function test_dedicated_summary_and_details_are_scoped_and_do_not_change_attendance(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 11, 23));
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail();
        $this->attendance($offering, $student, 'Present', '2026-08-18');
        $this->attendance($offering, $student, 'Late', '2026-08-19');
        $this->attendance($offering, $student, 'Absent', '2026-04-10');
        $this->get(route('instructor.reports.semester'))->assertRedirect(route('login'));
        $this->actingAs($student)->get(route('instructor.reports.semester'))->assertForbidden();
        $this->actingAs($instructor)->get(route('instructor.reports'))->assertOk()
            ->assertSee('View Semester Attendance Summary')->assertDontSee('id="semesterSummaryTitle"', false)
            ->assertDontSee('Download Semester Summary');
        $summaryResponse = $this->get(route('instructor.reports.semester', ['sort' => 'term', 'direction' => 'desc']))->assertOk()
            ->assertSee('View Details')->assertSee('Student Attendance Details')->assertSee('data-close-attendance-details', false)
            ->assertSee('Download Semester Summary')->assertSee('Back to Reports');
        $url = route('instructor.reports.semester.details', ['offering' => $offering->offering_id, 'student' => $student->user_id]);
        $detailResponse = $this->getJson($url)->assertOk()->assertJsonCount(2, 'records')->assertJsonPath('records.0.date', '2026-08-19')
            ->assertJsonPath('records.0.status', 'Late')->assertJsonPath('records.0.time', '4:05:00 PM');
        if ($directory = getenv('FINAL_IMPROVEMENT_UI_FIXTURES')) {
            file_put_contents($directory.'/summary.html', $summaryResponse->getContent());
            file_put_contents($directory.'/details.json', $detailResponse->getContent());
        }
        $this->getJson($url.'?retention=archive')->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.status', 'Absent');
        $this->getJson($url.'?date_from=2026-08-19')->assertOk()->assertJsonCount(1, 'records');
        $other = User::create(['university_id' => 'DETAIL-OTHER', 'email' => 'details-other@example.test', 'password' => 'synthetic-password', 'first_name' => 'Other', 'last_name' => 'Teacher', 'role_id' => $instructor->role_id, 'status' => 'Active']);
        $this->actingAs($other)->getJson($url)->assertForbidden();
        $this->actingAs($this->user('Administrator'))->getJson(route('admin.teaching.reports.semester.details', ['offering' => $offering->offering_id, 'student' => $student->user_id]))->assertOk()->assertJsonCount(2, 'records');
        $this->assertDatabaseCount('attendance_records', 3);
    }

    private function attendance(CourseOffering $offering, User $student, string $status, string $date = '2026-08-18'): AttendanceSession
    {
        $room = Room::firstOrFail();
        $session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => $room->room_id,
            'opened_by' => $offering->instructor_id,
            'session_date' => $date,
            'opens_at' => $date.' 08:00:00',
            'closes_at' => $date.' 09:00:00',
            'status' => 'closed',
        ]);
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->value('status_id'),
            'check_in_at' => $date.' 08:05:00',
            'attendance_method' => AttendanceMethod::Manual,
        ]);

        return $session;
    }
}
