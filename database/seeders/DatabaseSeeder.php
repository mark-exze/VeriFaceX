<?php

namespace Database\Seeders;

use App\Models\AcademicSection;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\Camera;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roles = collect(['Administrator', 'Instructor', 'Student'])->mapWithKeys(fn ($name) => [$name => Role::firstOrCreate(['role_name' => $name])]);
        $statuses = collect(['Present', 'Late', 'Absent'])->mapWithKeys(fn ($name) => [
            $name => AttendanceStatus::firstOrCreate(['status_name' => $name]),
        ]);
        $excused = AttendanceStatus::whereRaw('LOWER(status_name) = ?', ['excused'])->first();
        if ($excused) {
            DB::table('attendance_records')->where('status_id', $excused->status_id)->update(['status_id' => $statuses['Absent']->status_id]);
            $excused->delete();
        }
        foreach (['Barcode', 'Face'] as $name) {
            VerificationType::firstOrCreate(['type_name' => $name]);
        }

        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $section = AcademicSection::firstOrCreate(['program' => 'BSIT', 'year_level' => 3, 'section' => 'A']);
        $room = Room::firstOrCreate(['room_name' => 'ABCB 18'], ['building_name' => 'ABCB', 'floor' => '1st Floor', 'status' => 'Active']);
        Camera::firstOrCreate(
            ['room_id' => $room->room_id, 'camera_name' => 'ABCB 18 Camera B'],
            ['camera_type' => 'line_crossing', 'status' => 'Active']
        );

        // These accounts and this shared password are development-only sample data.
        $password = bcrypt('development-only-password');
        User::updateOrCreate(['email' => 'dev.admin@vsu.edu.ph'], ['university_id' => 'DEV-ADMIN-001', 'password' => $password, 'role_id' => $roles['Administrator']->role_id, 'first_name' => 'Sample', 'last_name' => 'Administrator', 'status' => 'Active']);
        $instructor = User::updateOrCreate(['email' => 'dev.instructor@vsu.edu.ph'], ['university_id' => 'DEV-INST-001', 'password' => $password, 'role_id' => $roles['Instructor']->role_id, 'first_name' => 'Sample', 'last_name' => 'Instructor', 'status' => 'Active']);
        $students = collect(range(1, 3))->map(fn ($n) => User::updateOrCreate(['email' => "dev.student{$n}@vsu.edu.ph"], ['university_id' => sprintf('A26-01-%05d', $n), 'password' => $password, 'role_id' => $roles['Student']->role_id, 'academic_section_id' => $section->section_id, 'first_name' => 'Student', 'last_name' => (string) $n, 'status' => 'Active']));

        $course = Course::firstOrCreate(['course_code' => 'IT 324'], ['course_title' => 'Graphics and Visual Computing']);
        $offering = CourseOffering::firstOrCreate(['course_id' => $course->course_id, 'instructor_id' => $instructor->user_id, 'section_id' => $section->section_id, 'semester' => 'First Semester', 'academic_year' => '2026-2027'], ['status' => 'active']);
        Schedule::firstOrCreate(['offering_id' => $offering->offering_id, 'room_id' => $room->room_id, 'day_of_week' => 'Monday', 'start_time' => '08:00:00', 'end_time' => '09:30:00']);
        foreach ($students as $index => $student) {
            Enrollment::firstOrCreate(['offering_id' => $offering->offering_id, 'student_id' => $student->user_id], ['enrolled_at' => now(), 'status' => 'active']);

            $developmentToken = env('DEV_STUDENT_'.($index + 1).'_BARCODE', 'verifacex-dev-student-'.($index + 1));
            $activeCredential = $student->barcodeCredentials()->where('is_active', true)->first();
            if ($developmentToken && $activeCredential?->barcode_value_hash !== BarcodeCredential::hashValue($developmentToken)) {
                BarcodeCredential::issueForUser($student, $developmentToken);
            }
        }
    }
}
