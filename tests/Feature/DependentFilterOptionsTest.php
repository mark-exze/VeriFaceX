<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\CourseOffering;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DependentFilterOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('role_name', $role))->firstOrFail();
    }

    private function filterOptions(string $source, array $filters = [])
    {
        return $this->getJson(route('filters.options', ['source' => $source, 'filters' => $filters]));
    }

    public function test_every_configured_source_resolves_and_roles_cannot_read_other_portals(): void
    {
        $this->seed();
        $this->filterOptions('faces')->assertUnauthorized();
        $this->actingAs($this->actor('Administrator'));
        foreach (['faces', 'students', 'schedules', 'enrollments', 'attendance', 'verification', 'occupancy', 'report-attendance', 'report-sessions', 'audit', 'teaching-sessions', 'teaching-reports'] as $source) {
            $this->filterOptions($source)->assertOk()->assertJsonStructure(['options', 'selected', 'order']);
        }
        $this->filterOptions('unknown')->assertNotFound();
        $this->filterOptions('attendance', ['date_from' => '2026-11-10', 'date_to' => '2026-11-01'])->assertUnprocessable();
        $this->filterOptions('attendance', ['date_to' => '2026-11-10'])->assertOk();
        $this->actingAs($this->actor('Instructor'));
        $this->filterOptions('students')->assertForbidden();
        $this->actingAs($this->actor('Student'));
        $this->filterOptions('teaching-sessions')->assertForbidden();
        $this->filterOptions('student-history')->assertOk();
    }

    public function test_program_and_year_limit_sections_and_invalid_children_are_cleared(): void
    {
        $this->seed();
        $section = AcademicSection::create(['program' => 'RELATED', 'year_level' => 4, 'section' => 'Z']);
        $student = $this->actor('Student');
        $student->update(['academic_section_id' => $section->getKey()]);
        $this->actingAs($this->actor('Administrator'));
        $this->filterOptions('faces', ['program' => 'RELATED', 'year_level' => '4', 'section_id' => '999999'])
            ->assertOk()->assertJsonPath('options.year_level.0.value', '4')
            ->assertJsonCount(1, 'options.section_id')->assertJsonPath('options.section_id.0.value', (string) $section->getKey())
            ->assertJsonMissingPath('selected.section_id');
        $this->filterOptions('faces', ['program' => 'RELATED', 'year_level' => '4', 'section_id' => (string) $section->getKey()])
            ->assertJsonPath('selected.section_id', (string) $section->getKey());
    }

    public function test_dates_limit_report_options_and_student_history_is_owned(): void
    {
        $this->seed();
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $schedule = $offering->schedules->first();
        $student = $this->actor('Student');
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'schedule_id' => $schedule->getKey(), 'room_id' => $schedule->room_id, 'opened_by' => $offering->instructor_id, 'session_date' => '2026-11-10', 'opens_at' => '2026-11-10 08:00:00', 'status' => 'closed']);
        AttendanceRecord::create(['session_id' => $session->getKey(), 'user_id' => $student->getKey(), 'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->getKey(), 'check_in_at' => '2026-11-10 08:00:00', 'attendance_method' => 'manual']);
        $this->actingAs($this->actor('Administrator'));
        $this->filterOptions('report-attendance', ['date_from' => '2026-11-10', 'date_to' => '2026-11-10'])
            ->assertOk()->assertJsonCount(1, 'options.offering_id')->assertJsonPath('options.student_id.0.value', (string) $student->getKey());
        $this->filterOptions('report-attendance', ['date_from' => '2099-01-01'])->assertOk()->assertJsonCount(0, 'options.offering_id');
        $this->actingAs($student);
        $this->filterOptions('student-history', ['date_from' => '2026-11-10'])->assertOk()->assertJsonCount(1, 'options.offering_id');
        $other = User::where('user_id', '<>', $student->getKey())->whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($other);
        $this->filterOptions('student-history')->assertOk()->assertJsonCount(0, 'options.offering_id');
    }

    public function test_teaching_options_do_not_disclose_other_instructor_offerings(): void
    {
        $this->seed();
        $teacher = $this->actor('Instructor');
        $outsider = $teacher->replicate();
        $outsider->email = 'filters-outsider@example.test';
        $outsider->university_id = 'FILTERS-OUTSIDER';
        $outsider->save();
        $this->actingAs($outsider);
        $this->filterOptions('teaching-sessions')->assertOk()->assertJsonCount(0, 'options.offering_id');
        $this->filterOptions('teaching-reports')->assertOk()->assertJsonCount(0, 'options.offering_ids[]');
    }

    public function test_archived_schedules_are_excluded_and_weekday_limits_teaching_choices(): void
    {
        $this->seed();
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $schedule = $offering->schedules->first();
        $this->actingAs($this->actor('Administrator'));
        $this->filterOptions('teaching-sessions', ['offering_id' => (string) $offering->getKey(), 'date' => CarbonImmutable::parse('next '.$schedule->day_of_week)->toDateString()])
            ->assertOk()->assertJsonFragment(['value' => (string) $schedule->getKey()]);
        DB::table('record_archives')->insert([
            'entity_type' => 'schedules', 'record_id' => $schedule->getKey(), 'archive_group' => (string) Str::uuid(),
            'previous_state' => '{}', 'archived_at' => now(),
        ]);
        $choices = $this->filterOptions('teaching-sessions', ['offering_id' => (string) $offering->getKey()])->assertOk()->json('options.schedule_id');
        $this->assertNotContains((string) $schedule->getKey(), array_column($choices, 'value'));
    }
}
