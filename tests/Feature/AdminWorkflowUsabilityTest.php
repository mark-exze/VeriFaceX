<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Mail\TemporaryPasswordMail;
use App\Models\AcademicSection;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminWorkflowUsabilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_student_and_instructor_creation_generate_secure_temporary_passwords(): void
    {
        config()->set('mail.default', 'smtp');
        Mail::fake();

        $studentData = ['university_id' => 'A23-01-10102', 'first_name' => 'new', 'last_name' => 'student', 'email' => 'NEW-S@gmail.com', 'program' => 'bsit', 'year_level' => 3, 'section' => 'a'];
        $response = $this->post(route('admin.students.store'), $studentData)->assertRedirect();
        $student = User::where('university_id', 'A23-01-10102')->firstOrFail();
        $credentials = $response->getSession()->get('created_student_credentials');
        $temporaryPassword = $credentials[0]['temporary_password'];
        $this->assertSame('Student', $student->role);
        $this->assertSame('Active', $student->status);
        $this->assertSame('New', $student->first_name);
        $this->assertTrue($student->must_change_password);
        $this->assertTrue(Hash::check($temporaryPassword, $student->password));
        $this->assertMatchesRegularExpression('/[A-Z]/', $temporaryPassword);
        $this->assertMatchesRegularExpression('/[0-9]/', $temporaryPassword);
        $this->assertMatchesRegularExpression('/[^A-Za-z0-9]/', $temporaryPassword);
        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->hasTo('new-s@gmail.com')
            && $mail->universityId === 'A23-01-10102'
            && $mail->temporaryPassword === $temporaryPassword
            && $mail->roleName === 'Student');

        $instructorData = ['university_id' => 'NEW-I-1', 'first_name' => 'New', 'last_name' => 'Instructor', 'email' => 'new-i@gmail.com'];
        $instructorResponse = $this->post(route('admin.faculty.store'), $instructorData)
            ->assertRedirect(route('admin.faculty'))
            ->assertSessionHas('created_instructor_credentials');
        $instructor = User::where('university_id', 'NEW-I-1')->firstOrFail();
        $instructorCredentials = $instructorResponse->getSession()->get('created_instructor_credentials');
        $instructorTemporaryPassword = $instructorCredentials['temporary_password'];
        $this->assertSame('Instructor', $instructor->role);
        $this->assertSame('Active', $instructor->status);
        $this->assertTrue(Hash::check($instructorTemporaryPassword, $instructor->password));
        $this->assertMatchesRegularExpression('/[A-Z]/', $instructorTemporaryPassword);
        $this->assertMatchesRegularExpression('/[0-9]/', $instructorTemporaryPassword);
        $this->assertMatchesRegularExpression('/[^A-Za-z0-9]/', $instructorTemporaryPassword);
        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->hasTo('new-i@gmail.com')
            && $mail->universityId === 'NEW-I-1'
            && $mail->temporaryPassword === $instructorTemporaryPassword
            && $mail->roleName === 'Instructor');
        Mail::assertSent(TemporaryPasswordMail::class, 2);
    }

    public function test_temporary_password_email_renders_first_login_details(): void
    {
        $mail = new TemporaryPasswordMail(
            recipientName: 'Sample Student',
            roleName: 'Student',
            universityId: 'A23-01-12345',
            temporaryPassword: 'SecureTemp1!',
            loginUrl: route('login'),
        );

        $mail->assertSeeInHtml('Welcome to VeriFaceX');
        $mail->assertSeeInHtml('A23-01-12345');
        $mail->assertSeeInHtml('SecureTemp1!');
        $mail->assertSeeInHtml('Sign in to VeriFaceX');
    }

    public function test_managed_account_creation_restores_a_missing_canonical_role(): void
    {
        User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->delete();
        Role::where('role_name', 'Student')->delete();

        $this->post(route('admin.students.store'), [
            'university_id' => 'A23-01-10103',
            'first_name' => 'Restored',
            'last_name' => 'Student',
            'email' => 'restored.student@gmail.com',
            'program' => 'BSIT',
            'year_level' => 1,
            'section' => 'A',
        ])->assertRedirect(route('admin.students'));

        $student = User::where('university_id', 'A23-01-10103')->firstOrFail();
        $this->assertSame('Student', $student->role);
    }

    public function test_instructor_creation_rejects_a_client_supplied_password(): void
    {
        $payload = [
            'university_id' => 'CONFIRM-S-1',
            'first_name' => 'Confirm',
            'last_name' => 'Student',
            'email' => 'confirm-s@gmail.com',
            'temporary_password' => 'InstructorPass1!',
            'temporary_password_confirmation' => 'InstructorPass1!',
        ];

        $this->post(route('admin.faculty.store'), $payload)->assertSessionHasErrors('temporary_password');
        $this->assertDatabaseMissing('users', ['university_id' => 'CONFIRM-S-1']);
    }

    public function test_admin_edits_managed_accounts_without_changing_password_or_role(): void
    {
        foreach (['Student' => 'admin.students.update', 'Instructor' => 'admin.faculty.update'] as $roleName => $routeName) {
            $user = User::whereHas('role', fn ($roles) => $roles->where('role_name', $roleName))->firstOrFail();
            $originalPassword = $user->password;
            $originalRole = $user->role_id;

            $payload = [
                'university_id' => $user->university_id,
                'first_name' => 'Updated',
                'middle_name' => 'Managed',
                'last_name' => $user->last_name,
                'email' => $user->email,
                'status' => $user->status,
                'role_id' => $this->admin->role_id,
            ];
            if ($roleName === 'Student') {
                $payload['university_id'] = 'A23-01-10104';
                $payload += ['program' => 'BSIT', 'year_level' => 3, 'section' => 'A'];
            }
            $this->put(route($routeName, $user), $payload)->assertRedirect()->assertSessionHas('success');

            $user->refresh();
            $this->assertSame('Updated', $user->first_name);
            $this->assertSame($originalPassword, $user->password);
            $this->assertSame($originalRole, $user->role_id);
        }
    }

    public function test_admin_resets_only_the_expected_managed_role_password(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $payload = ['temporary_password' => 'ReplacementPass1!', 'temporary_password_confirmation' => 'ReplacementPass1!'];

        $this->put(route('admin.students.password', $student), $payload)->assertRedirect();
        $this->assertTrue(Hash::check('ReplacementPass1!', $student->fresh()->password));
        $this->put(route('admin.faculty.password', $instructor), $payload)->assertRedirect();
        $this->assertTrue(Hash::check('ReplacementPass1!', $instructor->fresh()->password));
        $this->put(route('admin.students.password', $this->admin), $payload)->assertNotFound();
        $this->put(route('admin.faculty.password', $student), $payload)->assertNotFound();
    }

    public function test_password_reset_replaces_only_login_password(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $original = $student->only(['university_id', 'first_name', 'last_name', 'email', 'role_id', 'status']);
        $student->update(['password' => 'old-student-password']);

        $this->put(route('admin.students.password', $student), [
            'temporary_password' => 'NewStudentPass1!',
            'temporary_password_confirmation' => 'NewStudentPass1!',
        ])->assertSessionHas('success');

        $student->refresh();
        $this->assertFalse(Hash::check('old-student-password', $student->password));
        $this->assertTrue(Hash::check('NewStudentPass1!', $student->password));
        $this->assertSame($original, $student->only(array_keys($original)));
    }

    public function test_admin_deactivates_and_reactivates_students_and_instructors_without_deleting_history(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $studentEnrollmentIds = $student->enrollments()->pluck('enrollment_id')->all();
        $offeringIds = $instructor->courseOfferings()->pluck('offering_id')->all();

        $this->confirmedMutation('DELETE', route('admin.students.destroy', $student))->assertSessionHas('success', 'Student account deactivated.');
        $this->confirmedMutation('DELETE', route('admin.faculty.destroy', $instructor))->assertSessionHas('success', 'Instructor account deactivated.');
        $this->assertSame('Inactive', $student->fresh()->status);
        $this->assertSame('Inactive', $instructor->fresh()->status);
        $this->assertSame($studentEnrollmentIds, $student->enrollments()->pluck('enrollment_id')->all());
        $this->assertSame($offeringIds, $instructor->courseOfferings()->pluck('offering_id')->all());

        $this->confirmedMutation('PUT', route('admin.students.reactivate', $student))->assertSessionHas('success', 'Student account reactivated.');
        $this->confirmedMutation('PUT', route('admin.faculty.reactivate', $instructor))->assertSessionHas('success', 'Instructor account reactivated.');
        $this->assertSame('Active', $student->fresh()->status);
        $this->assertSame('Active', $instructor->fresh()->status);
    }

    public function test_inactive_managed_accounts_cannot_login_and_reactivated_accounts_can(): void
    {
        foreach (['Student' => 'student.dashboard', 'Instructor' => 'instructor.dashboard'] as $roleName => $dashboard) {
            $user = User::whereHas('role', fn ($roles) => $roles->where('role_name', $roleName))->firstOrFail();
            $user->update(['password' => 'known-login-password', 'status' => 'Inactive']);
            $this->post(route('logout'));

            $this->post(route('login'), ['login' => $user->university_id, 'password' => 'known-login-password'])
                ->assertSessionHas('error', 'Your account is inactive. Please contact the Administrator.');
            $this->assertGuest();

            $user->update(['status' => 'Active']);
            $this->post(route('login'), ['login' => $user->university_id, 'password' => 'known-login-password'])
                ->assertRedirect(route($roleName === 'Student' ? 'student.dashboard' : $dashboard));
            $this->assertAuthenticatedAs($user);
        }
    }

    public function test_managed_account_endpoints_enforce_expected_role(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $payload = ['temporary_password' => 'ReplacementPass1!', 'temporary_password_confirmation' => 'ReplacementPass1!'];

        $this->put(route('admin.students.password', $instructor), $payload)->assertNotFound();
        $this->put(route('admin.students.password', $this->admin), $payload)->assertNotFound();
        $this->put(route('admin.faculty.password', $student), $payload)->assertNotFound();
        $this->put(route('admin.faculty.password', $this->admin), $payload)->assertNotFound();
    }

    public function test_managed_account_pages_explain_password_reset_and_show_status_specific_actions(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $student->update(['status' => 'Inactive']);
        $instructor->update(['status' => 'Inactive']);

        $this->get(route('admin.students'))->assertOk()
            ->assertSee('Reactivate')->assertSee('Reset Student Password')
            ->assertSee('No attendance or account data will be removed.')
            ->assertDontSee('Delete Student');
        $this->get(route('admin.faculty'))->assertOk()
            ->assertSee('Reactivate')->assertSee('Reset Instructor Password')
            ->assertSee('No attendance or account data will be removed.')
            ->assertDontSee('Delete Instructor');
    }

    public function test_admin_actions_use_the_branded_confirmation_dialog_instead_of_browser_popups(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $student->update(['status' => 'Inactive']);

        $this->get(route('admin.students'))->assertOk()
            ->assertSee('id="adminConfirmModal"', false)
            ->assertSee('data-app-confirm', false)
            ->assertSee('Reactivate Student?')
            ->assertDontSee('return confirm(', false)
            ->assertDontSee('alert(', false);

        foreach (['admin.courses', 'admin.rooms', 'admin.face-reenrollment-requests.index'] as $routeName) {
            $this->get(route($routeName))->assertOk()
                ->assertSee('id="adminConfirmModal"', false)
                ->assertDontSee('return confirm(', false)
                ->assertDontSee('alert(', false);
        }
    }

    public function test_student_management_page_renders_navigation_context_and_database_summary(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $student->update(['status' => 'Inactive']);
        $studentAccounts = User::query()->whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'));
        $total = (clone $studentAccounts)->count();
        $active = (clone $studentAccounts)->where('status', 'Active')->count();
        $inactive = (clone $studentAccounts)->where('status', 'Inactive')->count();

        $this->get(route('admin.students'))->assertOk()
            ->assertSee('User Management')
            ->assertSee('Manage Students')
            ->assertSee('<strong>'.number_format($total).'</strong><span>'.str('student')->plural($total).'</span>', false)
            ->assertSee(number_format($active).' Active', false)
            ->assertSee(number_format($inactive).' Inactive', false)
            ->assertSee('Administrator');
    }

    public function test_instructor_management_matches_the_modern_account_directory(): void
    {
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $instructor->update(['status' => 'Inactive']);
        $instructorAccounts = User::query()->whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'));
        $total = (clone $instructorAccounts)->count();
        $active = (clone $instructorAccounts)->where('status', 'Active')->count();
        $inactive = (clone $instructorAccounts)->where('status', 'Inactive')->count();

        $this->get(route('admin.faculty'))->assertOk()
            ->assertSee('User Management')
            ->assertSee('Manage Instructors')
            ->assertSee('<strong>'.number_format($total).'</strong><span>'.str('instructor')->plural($total).'</span>', false)
            ->assertSee(number_format($active).' Active', false)
            ->assertSee(number_format($inactive).' Inactive', false)
            ->assertSee('data-auto-filter', false)
            ->assertDontSee('data-filter-feedback', false)
            ->assertDontSee('class="table-summary"', false)
            ->assertSee($instructor->name_with_middle_initial)
            ->assertSee('Reactivate Instructor?')
            ->assertSee('data-app-confirm', false)
            ->assertDontSee('return confirm(', false);
    }

    public function test_instructor_directory_filters_status_and_supports_page_size(): void
    {
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();
        $instructor->update(['status' => 'Inactive']);

        $this->get(route('admin.faculty', ['status' => 'Inactive', 'per_page' => 10]))->assertOk()
            ->assertSee($instructor->university_id)
            ->assertSee('Inactive');

        $this->get(route('admin.faculty', ['status' => 'Active', 'per_page' => 10]))->assertOk()
            ->assertDontSee($instructor->university_id);
    }

    public function test_student_list_displays_academic_section_values_and_unassigned_fallbacks(): void
    {
        $academicSection = AcademicSection::create([
            'program' => 'BSCS-REGRESSION',
            'year_level' => 4,
            'section' => 'Z-REGRESSION',
        ]);
        $assignedStudent = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $assignedStudent->update([
            'academic_section_id' => $academicSection->section_id,
            'first_name' => 'Kurt',
            'middle_name' => 'Jarred',
            'last_name' => 'Hipe',
        ]);
        $unassignedStudent = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))
            ->whereKeyNot($assignedStudent->user_id)
            ->firstOrFail();
        $unassignedStudent->update(['academic_section_id' => null]);

        $this->get(route('admin.students'))
            ->assertOk()
            ->assertSee('<strong class="table-primary">Hipe, Kurt J.</strong>', false)
            ->assertSeeInOrder(['Student', 'Section', 'Status', 'Actions'])
            ->assertSee('<button class="neutral-action" type="button" onclick="editStudent(', false)
            ->assertSee('<details class="action-menu"', false)
            ->assertSeeInOrder([
                'BSCS-REGRESSION-4Z-REGRESSION',
                $assignedStudent->university_id,
            ])
            ->assertSeeInOrder(['Not assigned', $unassignedStudent->university_id]);
    }

    public function test_admin_oversight_pages_expose_schedule_availability_controls_without_schedule_editing(): void
    {
        $this->get(route('admin.course-offerings'))->assertOk()->assertSee('Choose a section')->assertSee('Create Course Offering')->assertDontSee('Edit Offering')->assertDontSee('Delete Offering')->assertDontSee('academic-table-summary');
        $this->get(route('admin.enrollments'))->assertOk()->assertSee('Enrollment Oversight')->assertDontSee('Enroll Student')->assertDontSee('>Remove<', false)->assertDontSee('academic-table-summary');
        $this->get(route('admin.schedules'))->assertOk()->assertSee('Schedule Oversight')->assertSee('Schedule controls')->assertSee('Deactivate')->assertDontSee('Add Schedule')->assertDontSee('Edit Schedule')->assertDontSee('Delete Schedule')->assertDontSee('academic-table-summary');
        $this->get(route('admin.rooms'))->assertOk()->assertDontSee('academic-table-summary')->assertDontSee('Schedule Oversight');
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Students')->assertSee('Instructors')->assertSee('Academics')->assertSee('Monitoring &amp; Records', false)->assertSee('Reports')->assertDontSee('Quick Actions')->assertDontSee('Create Schedule');
    }

    public function test_enrollment_oversight_supports_search_and_filters(): void
    {
        $enrollments = Enrollment::with(['student', 'offering.section'])->limit(2)->get();
        $this->assertCount(2, $enrollments);
        $active = $enrollments->first();
        $dropped = $enrollments->last();
        $active->update(['status' => EnrollmentStatus::Active]);
        $dropped->update(['status' => EnrollmentStatus::Dropped]);

        $this->get(route('admin.enrollments', [
            'search' => $active->student->university_id,
            'course_id' => $active->offering->course_id,
            'section_id' => $active->offering->section_id,
            'status' => EnrollmentStatus::Active->value,
            'per_page' => 10,
        ]))->assertOk()
            ->assertSee('Search enrollments')
            ->assertSee($active->student->university_id)
            ->assertDontSee($dropped->student->university_id);

        $this->get(route('admin.enrollments', ['status' => EnrollmentStatus::Dropped->value]))
            ->assertOk()
            ->assertSee($dropped->student->university_id)
            ->assertDontSee($active->student->university_id);
    }

    public function test_schedule_oversight_supports_search_and_filters(): void
    {
        $schedules = Schedule::with(['offering.course', 'offering.instructor', 'room'])->get();
        $target = $schedules->first();
        $this->assertNotNull($target);

        $response = $this->get(route('admin.schedules', [
            'search' => $target->offering->course->course_code,
            'course_id' => $target->offering->course_id,
            'instructor_id' => $target->offering->instructor_id,
            'room_id' => $target->room_id,
            'day' => $target->day_of_week,
            'per_page' => 10,
        ]))->assertOk()
            ->assertSee('Search schedules')
            ->assertSee($target->offering->course->course_code);

        $this->assertNotEmpty($response->viewData('schedules'));
        $this->assertTrue($response->viewData('schedules')->every(fn (Schedule $schedule) => $schedule->offering->course_id === $target->offering->course_id
            && $schedule->offering->instructor_id === $target->offering->instructor_id
            && $schedule->room_id === $target->room_id
            && $schedule->day_of_week === $target->day_of_week));
    }

    public function test_empty_admin_pages_offer_appropriate_guidance(): void
    {
        Enrollment::query()->delete();
        Schedule::query()->delete();
        CourseOffering::query()->delete();
        User::whereHas('role', fn ($roles) => $roles->whereIn('role_name', ['Student', 'Instructor']))->delete();
        Course::query()->delete();
        Room::query()->delete();

        $this->get(route('admin.students'))->assertSee('No students have been added yet.');
        $this->get(route('admin.faculty'))->assertSee('No instructors have been added yet.');
        $this->get(route('admin.courses'))->assertSee('No courses have been created yet.');
        $this->get(route('admin.rooms'))->assertSee('No rooms have been configured yet.');
        $this->get(route('admin.course-offerings'))->assertSee('Choose a section');
        $this->get(route('admin.schedules'))->assertSee('No Instructor schedules exist yet.');
    }

    public function test_admin_operational_routes_remain_available(): void
    {
        foreach (['admin.live-monitoring.index', 'admin.attendance-logs', 'admin.occupancy-logs', 'admin.reports'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_searchable_management_pages_load_shared_automatic_search(): void
    {
        foreach (['admin.students', 'admin.faculty', 'admin.courses', 'admin.face-enrollment'] as $route) {
            $this->get(route($route))
                ->assertOk()
                ->assertSee('name="search"', false)
                ->assertSee('auto-search', false);
        }

        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();

        $this->actingAs($instructor)
            ->get(route('instructor.courses'))
            ->assertOk();
    }
}
