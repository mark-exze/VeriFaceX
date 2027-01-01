<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class IncrementOneDatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function fixtures(): array
    {
        $role = Role::create(['role_name' => 'Test']);
        $instructor = User::create(['university_id' => 'I1', 'email' => 'i@gmail.com', 'password' => 'secret123', 'first_name' => 'I', 'last_name' => 'One', 'role_id' => $role->role_id]);
        $student1 = User::create(['university_id' => 'S1', 'email' => 's1@gmail.com', 'password' => 'secret123', 'first_name' => 'S', 'last_name' => 'One', 'role_id' => $role->role_id]);
        $student2 = User::create(['university_id' => 'S2', 'email' => 's2@gmail.com', 'password' => 'secret123', 'first_name' => 'S', 'last_name' => 'Two', 'role_id' => $role->role_id]);
        $course = Course::create(['course_code' => 'T101', 'course_title' => 'Test']);
        $section = AcademicSection::create(['program' => 'BSIT', 'year_level' => 3, 'section' => 'T']);
        $offering = CourseOffering::create(['course_id' => $course->course_id, 'instructor_id' => $instructor->user_id, 'section_id' => $section->section_id, 'semester' => '1', 'academic_year' => '2026', 'status' => 'active']);
        $room = Room::create(['room_name' => 'T1', 'building_name' => 'Test']);
        $schedule = Schedule::create(['offering_id' => $offering->offering_id, 'room_id' => $room->room_id, 'day_of_week' => 'Monday', 'start_time' => '08:00', 'end_time' => '09:00']);

        return compact('instructor', 'student1', 'student2', 'course', 'section', 'offering', 'room', 'schedule');
    }

    public function test_course_offerings_enrollments_sessions_and_logs_are_related(): void
    {
        $f = $this->fixtures();
        CourseOffering::create(['course_id' => $f['course']->course_id, 'instructor_id' => $f['instructor']->user_id, 'section_id' => $f['section']->section_id, 'semester' => '2', 'academic_year' => '2026', 'status' => 'active']);
        Enrollment::create(['offering_id' => $f['offering']->offering_id, 'student_id' => $f['student1']->user_id]);
        Enrollment::create(['offering_id' => $f['offering']->offering_id, 'student_id' => $f['student2']->user_id]);
        $status = AttendanceStatus::create(['status_name' => 'Present']);
        $session1 = AttendanceSession::create(['course_offering_id' => $f['offering']->offering_id, 'schedule_id' => $f['schedule']->schedule_id, 'room_id' => $f['room']->room_id, 'opened_by' => $f['instructor']->user_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $session2 = AttendanceSession::create(['course_offering_id' => $f['offering']->offering_id, 'room_id' => $f['room']->room_id, 'opened_by' => $f['instructor']->user_id, 'session_date' => today()->addDay(), 'opens_at' => now()->addDay(), 'status' => 'scheduled']);
        AttendanceRecord::create(['session_id' => $session1->session_id, 'user_id' => $f['student1']->user_id, 'status_id' => $status->status_id, 'attendance_method' => 'barcode']);
        AttendanceRecord::create(['session_id' => $session1->session_id, 'user_id' => $f['student2']->user_id, 'status_id' => $status->status_id, 'attendance_method' => 'barcode']);
        AttendanceRecord::create(['session_id' => $session2->session_id, 'user_id' => $f['student1']->user_id, 'status_id' => $status->status_id, 'attendance_method' => 'face']);
        $type = VerificationType::firstOrCreate(['type_name' => 'Barcode']);
        VerificationLog::create(['session_id' => $session1->session_id, 'user_id' => $f['student1']->user_id, 'verification_type_id' => $type->verification_type_id, 'result' => 'accepted', 'verified_at' => now()]);

        $this->assertCount(2, $f['course']->offerings()->get());
        $this->assertCount(2, $f['offering']->enrollments()->get());
        $this->assertCount(2, $session1->attendanceRecords()->get());
        $this->assertSame($f['room']->room_id, $f['schedule']->room->room_id);
        $this->assertSame($f['student1']->user_id, VerificationLog::first()->user_id);
    }

    public function test_unique_database_constraints_are_enforced(): void
    {
        $f = $this->fixtures();
        Enrollment::create(['offering_id' => $f['offering']->offering_id, 'student_id' => $f['student1']->user_id]);
        try {
            Enrollment::create(['offering_id' => $f['offering']->offering_id, 'student_id' => $f['student1']->user_id]);
            $this->fail('Duplicate enrollment was accepted.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
        BarcodeCredential::create(['user_id' => $f['student1']->user_id, 'barcode_value_hash' => str_repeat('a', 64), 'issued_at' => now()]);
        $this->expectException(QueryException::class);
        BarcodeCredential::create(['user_id' => $f['student2']->user_id, 'barcode_value_hash' => str_repeat('a', 64), 'issued_at' => now()]);
    }

    public function test_duplicate_attendance_is_rejected_and_future_tables_remain(): void
    {
        $f = $this->fixtures();
        $status = AttendanceStatus::create(['status_name' => 'Present']);
        $session = AttendanceSession::create(['course_offering_id' => $f['offering']->offering_id, 'room_id' => $f['room']->room_id, 'opened_by' => $f['instructor']->user_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $f['student1']->user_id, 'status_id' => $status->status_id, 'attendance_method' => 'manual']);
        foreach (['face_embeddings', 'face_images', 'devices', 'cameras', 'occupancy_logs', 'reports', 'system_logs', 'verification_types'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
        $this->expectException(QueryException::class);
        AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $f['student1']->user_id, 'status_id' => $status->status_id, 'attendance_method' => 'barcode']);
    }

    public function test_duplicate_course_offering_and_exact_schedule_are_rejected(): void
    {
        $f = $this->fixtures();

        try {
            CourseOffering::create([
                'course_id' => $f['course']->course_id,
                'instructor_id' => $f['instructor']->user_id,
                'section_id' => $f['section']->section_id,
                'semester' => '1',
                'academic_year' => '2026',
                'status' => 'active',
            ]);
            $this->fail('Duplicate course offering was accepted.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->expectException(QueryException::class);
        Schedule::create([
            'offering_id' => $f['offering']->offering_id,
            'room_id' => $f['room']->room_id,
            'day_of_week' => 'Monday',
            'start_time' => '08:00',
            'end_time' => '09:00',
        ]);
    }

    public function test_application_duplicate_check_handles_null_sections(): void
    {
        $f = $this->fixtures();
        $attributes = [
            'course_id' => $f['course']->course_id,
            'instructor_id' => $f['instructor']->user_id,
            'section_id' => null,
            'semester' => 'Summer',
            'academic_year' => '2026',
            'status' => 'active',
        ];
        CourseOffering::createUnique($attributes);

        $this->expectException(\LogicException::class);
        CourseOffering::createUnique($attributes);
    }

    public function test_issuing_barcode_revokes_previous_and_never_stores_raw_token(): void
    {
        $f = $this->fixtures();
        $first = BarcodeCredential::issueForUser($f['student1']);
        $second = BarcodeCredential::issueForUser($f['student1']);

        $this->assertFalse($first['credential']->fresh()->is_active);
        $this->assertNotNull($first['credential']->fresh()->revoked_at);
        $this->assertTrue($second['credential']->fresh()->is_active);
        $this->assertSame(1, BarcodeCredential::where('user_id', $f['student1']->user_id)->where('is_active', true)->count());
        $this->assertSame(BarcodeCredential::hashValue($second['token']), $second['credential']->barcode_value_hash);
        $this->assertFalse(DB::table('barcode_credentials')->where('barcode_value_hash', $second['token'])->exists());
    }

    public function test_seed_data_matches_vsua_bsit_context_and_is_idempotent(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseHas('academic_sections', ['program' => 'BSIT']);
        $this->assertFalse(Schema::hasTable('addresses'));
        $this->assertFalse(Schema::hasTable('academic_profiles'));
        $this->assertTrue(Schema::hasColumns('users', ['academic_section_id']));
        $this->assertFalse(Schema::hasColumn('users', 'address_id'));
        $this->assertFalse(Schema::hasColumn('users', 'birthdate'));
        $this->assertFalse(Schema::hasColumn('users', 'contact_number'));
        $this->assertDatabaseHas('rooms', ['room_name' => 'ABCB 18', 'building_name' => 'ABCB']);
        $this->assertDatabaseHas('courses', ['course_code' => 'IT 324', 'course_title' => 'Graphics and Visual Computing']);
        $this->assertSame(3, BarcodeCredential::where('is_active', true)->count());
    }

    public function test_seeded_development_barcodes_are_restricted_to_local_and_testing_environments(): void
    {
        $originalEnvironment = app()->environment();

        try {
            app()->detectEnvironment(fn () => 'production');
            app(DatabaseSeeder::class)->run();
            $this->assertDatabaseCount('roles', 3);
            $this->assertDatabaseCount('attendance_statuses', 3);
            $this->assertDatabaseCount('verification_types', 2);
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('courses', 0);
            $this->assertDatabaseCount('course_offerings', 0);
            $this->assertDatabaseCount('rooms', 0);
            $this->assertDatabaseCount('schedules', 0);
            $this->assertDatabaseCount('enrollments', 0);
            $this->assertSame(0, BarcodeCredential::count());

            app()->detectEnvironment(fn () => 'testing');
            app(DatabaseSeeder::class)->run();
            $this->assertSame(3, BarcodeCredential::where('is_active', true)->count());
            $this->assertDatabaseHas('barcode_credentials', [
                'barcode_value_hash' => BarcodeCredential::hashValue('verifacex-dev-student-1'),
            ]);
        } finally {
            app()->detectEnvironment(fn () => $originalEnvironment);
        }
    }

    public function test_structural_migration_blocks_unapproved_legacy_data_drop(): void
    {
        $this->fixtures();
        Env::getRepository()->set('ALLOW_INCREMENT_ONE_LEGACY_DATA_DROP', 'false');
        $migration = require database_path('migrations/2026_08_05_000000_revise_increment_one_database_foundation.php');
        $guard = new ReflectionMethod($migration, 'guardAgainstLegacyDataLoss');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('ALLOW_INCREMENT_ONE_LEGACY_DATA_DROP=true');
        $guard->invoke($migration);
    }
}
