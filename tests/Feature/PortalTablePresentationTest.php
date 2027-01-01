<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\EntryEvidence;
use App\Models\FaceEmbedding;
use App\Models\FaceReenrollmentRequest;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationEvidence;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PortalTablePresentationTest extends TestCase
{
    use RefreshDatabase;

    private CourseOffering $offering;

    private Room $room;

    private AttendanceSession $session;

    /** Refuse to run migrations if a local configuration cache overrides PHPUnit's database. */
    protected function beforeRefreshingDatabase(): void
    {
        $this->assertTrue(app()->environment('testing'), 'Table fixtures require APP_ENV=testing.');
        $this->assertFalse(app()->configurationIsCached(), 'Use a unique, nonexistent APP_CONFIG_CACHE path.');
        $this->assertSame('sqlite', config('database.default'), 'Table fixtures must never use the application database.');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $now = Carbon::parse('2026-09-07 08:15:00', 'Asia/Manila');
        $this->travelTo($now);
        CarbonImmutable::setTestNow($now);
        $this->seed();
        $this->withSession(['_token' => 'portal-table-fixture-csrf']);

        $this->offering = CourseOffering::firstOrFail();
        $schedule = Schedule::firstOrFail();
        $this->room = $schedule->room;
        $this->session = AttendanceSession::create([
            'course_offering_id' => $this->offering->offering_id,
            'schedule_id' => $schedule->schedule_id,
            'room_id' => $this->room->room_id,
            'opened_by' => $this->offering->instructor_id,
            'session_date' => '2026-09-07',
            'opens_at' => Carbon::parse('2026-09-07 07:45:00', 'Asia/Manila'),
            'closes_at' => Carbon::parse('2026-09-07 09:30:00', 'Asia/Manila'),
            'status' => 'open',
        ]);

        // Two assigned rooms exercise the selector instead of its one-room redirect.
        $secondRoom = Room::create(['room_name' => 'ABCB 20', 'building_name' => 'ABCB', 'floor' => '2nd Floor', 'status' => 'Active']);
        Schedule::create([
            'offering_id' => $this->offering->offering_id,
            'room_id' => $secondRoom->room_id,
            'day_of_week' => 'Tuesday',
            'start_time' => '10:00:00',
            'end_time' => '11:30:00',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_consolidated_workspaces_render_real_records_without_mutations(): void
    {
        $this->populateActivity();
        $this->actingAs($this->userWithRole('Administrator'));
        foreach (['users' => 2, 'operations' => 7] as $workspace => $cards) {
            $before = $this->domainState();
            $response = $this->get(route('admin.'.$workspace))->assertOk()->assertDontSee('<table', false);
            $this->assertSame($before, $this->domainState());
            $this->assertSame($cards, substr_count($response->getContent(), 'class="hub-card"'));
            foreach ($response->viewData('sections') as $section) {
                $response->assertSee(route($section['route'], $section['parameters'] ?? []), false);
            }
            $this->writeSnapshot('admin.'.$workspace, [], 'populated', $response->getContent());
        }
        $before = $this->domainState();
        $response = $this->get(route('admin.academics'))->assertOk()->assertDontSee('<table', false);
        foreach (['admin.courses', 'admin.rooms', 'admin.course-offerings'] as $destination) {
            $response->assertSee(route($destination), false);
        }
        foreach (['Lecture', 'Laboratory'] as $type) {
            $response->assertSee(route('admin.schedules'), false);
        }
        $this->assertSame(5, substr_count($response->getContent(), 'class="hub-card"'));
        $response->assertDontSee(route('admin.enrollments'), false);
        $this->get(route('admin.schedules'))->assertOk()->assertDontSee(route('admin.enrollments'), false);
        $this->assertSame($before, $this->domainState());
        $this->writeSnapshot('admin.academics', [], 'populated', $response->getContent());
        $this->actingAs($this->userWithRole('Student'))->get(route('admin.users'))->assertForbidden();
        $this->actingAs($this->userWithRole('Instructor'))->get(route('admin.academics'))->assertForbidden();
    }

    public function test_admin_offerings_drill_down_by_section_and_scope_the_roster(): void
    {
        $this->actingAs($this->userWithRole('Administrator'));
        $section = AcademicSection::create(['program' => 'BSIT', 'year_level' => 1, 'section' => 'Z']);
        $other = AcademicSection::create(['program' => 'BSIT', 'year_level' => 2, 'section' => 'Z']);
        $this->offering->update(['section_id' => $section->section_id]);
        $response = $this->get(route('admin.course-offerings'))->assertOk()->assertSee($section->display_name);
        $this->writeSnapshot('admin.course-offerings', [], 'sections', $response->getContent());
        $parameters = ['section' => $section->section_id];
        $response = $this->get(route('admin.course-offerings', $parameters))->assertOk()->assertSee($this->offering->course->course_code);
        $this->writeSnapshot('admin.course-offerings', [], 'courses', $response->getContent());
        $parameters['offering'] = $this->offering->offering_id;
        $response = $this->get(route('admin.course-offerings', $parameters))->assertOk()->assertSee('Enrolled students');
        $response->assertViewHas('enrollments', fn ($rows) => $rows->every(fn ($row) => $row->offering_id === $this->offering->offering_id && $row->status === EnrollmentStatus::Active));
        $this->writeSnapshot('admin.course-offerings', [], 'roster', $response->getContent());
        $this->get(route('admin.course-offerings', ['section' => $other->section_id, 'offering' => $this->offering->offering_id]))->assertNotFound();
        $this->get(route('admin.course-offerings', ['offering' => $this->offering->offering_id]))->assertNotFound();
        $this->offering->update(['section_id' => null]);
        $this->get(route('admin.course-offerings'))->assertOk()->assertSee('Unassigned section');
        $this->get(route('admin.course-offerings', ['section' => 'unassigned']))->assertOk()->assertSee($this->offering->course->course_code);
        $this->actingAs($this->userWithRole('Student'))->get(route('admin.course-offerings', $parameters))->assertForbidden();
    }

    /** Every reachable table page, including the three distinct administrator reports. */
    public static function portalPages(): iterable
    {
        $pages = [
            ['admin.dashboard', [], 1],
            ['admin.students', [], 1],
            ['admin.faculty', [], 1],
            ['admin.courses', [], 1],
            ['admin.course-offerings', [], 0],
            ['admin.enrollments', [], 1],
            ['admin.rooms', [], 1],
            ['admin.schedules', [], 1],
            ['admin.face-enrollment', [], 1],
            ['admin.face-reenrollment-requests.index', [], 1],
            ['admin.live-monitoring.index', [], 1],
            ['admin.live-monitoring.show', ['room' => '@room'], 1],
            ['admin.attendance-logs', [], 1],
            ['admin.verification-activity', [], 1],
            ['admin.occupancy-logs', [], 2],
            ['admin.operational-attention', [], 1],
            ['admin.reports', ['report' => 'attendance'], 1],
            ['admin.reports', ['report' => 'sessions'], 1],
            ['admin.reports', ['report' => 'audit'], 1],
            ['instructor.dashboard', [], 1],
            ['instructor.courses', [], 0],
            ['instructor.class-roster', ['course' => '@offering'], 1],
            ['instructor.attendance-sessions.index', [], 1],
            ['instructor.attendance-sessions.show', ['attendanceSession' => '@session'], 3],
            ['instructor.enrollment', ['offering_id' => '@offering'], 1],
            ['instructor.live-monitoring.index', [], 1],
            ['instructor.reports', [], 1],
            ['student.dashboard', [], 1],
            ['student.attendance.history', [], 0],
        ];

        foreach ($pages as [$route, $parameters, $tables]) {
            foreach (['populated', 'empty'] as $state) {
                yield $route.($parameters['report'] ?? '').'-'.$state => [$route, $parameters, $tables, $state];
            }
        }
    }

    #[DataProvider('portalPages')]
    public function test_role_pages_keep_compact_aligned_tables_and_render_both_data_states(
        string $routeName,
        array $parameters,
        int $populatedTableCount,
        string $state,
    ): void {
        $role = match (explode('.', $routeName)[0]) {
            'admin' => 'Administrator',
            'instructor' => 'Instructor',
            'student' => 'Student',
        };
        $actor = $this->userWithRole($role);
        $parameters = array_map(fn ($value) => match ($value) {
            '@room' => $this->room->room_id,
            '@offering' => $this->offering->offering_id,
            '@session' => $this->session->session_id,
            default => $value,
        }, $parameters);

        if ($state === 'populated') {
            $this->populateActivity();
        } else {
            $this->prepareEmptyPage($routeName);
        }

        $this->actingAs($actor);
        $url = route($routeName, $parameters);
        $before = $this->domainState();
        $response = $this->get($url)->assertOk();

        // These two existing routes synchronize schedule lifecycle during a GET.
        if (! in_array($routeName, ['instructor.dashboard', 'instructor.attendance-sessions.index'], true)) {
            $after = $this->domainState();
            if (in_array($routeName, ['admin.reports', 'admin.face-reenrollment-requests.index', 'admin.verification-activity'], true)) {
                $oldLogs = json_decode($before['system_logs'], true);
                $newLogs = json_decode($after['system_logs'], true);
                $this->assertCount(count($oldLogs) + 1, $newLogs);
                $this->assertSame($oldLogs, array_slice($newLogs, 0, count($oldLogs)));
                $this->assertSame($routeName, end($newLogs)['action']);
                $this->assertSame($actor->getKey(), end($newLogs)['user_id']);
                $before['system_logs'] = $after['system_logs'];
            }
            $this->assertSame($before, $after, $routeName.' must not change domain data.');
        }

        $html = $response->getContent();
        $this->writeSnapshot($routeName, $parameters, $state, $html);
        $document = new DOMDocument;
        $previousErrors = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }
        $xpath = new DOMXPath($document);
        $this->assertSearchAndFilterPlacement($xpath, $routeName);
        if ($routeName === 'admin.students') {
            foreach ($xpath->query('//tr[@data-student-summary-row]') as $row) {
                $toggle = $xpath->query('.//button[@data-student-row-toggle]', $row)->item(0);
                $this->assertNotNull($toggle, 'A student name needs a keyboard-accessible details link.');
                $this->assertSame('dialog', $toggle->getAttribute('aria-haspopup'));
                $detail = $xpath->query('following-sibling::tr[1][@data-student-details-row]', $row)->item(0);
                $this->assertNotNull($detail);
                $this->assertTrue($detail->hasAttribute('hidden'));
                $this->assertSame($detail->getAttribute('id'), $toggle->getAttribute('data-detail-source'));
                $this->assertSame(0, $xpath->query('.//*[@class="student-id"]', $row)->length, 'University ID belongs in the collapsed details.');
                $this->assertSame(1, $xpath->query('.//button[contains(@onclick, "editStudent(")]', $row)->length, 'Edit must be available in the student action menu.');
                $this->assertSame(1, $xpath->query('.//details[@class="action-menu"]', $row)->length, 'More actions must be always visible in the summary row.');
                $this->assertSame(0, $xpath->query('.//a[@class="student-email"]', $row)->length, 'Email links belong in the collapsed details.');
                $this->assertStringContainsString('University ID', $detail->textContent);
                $this->assertStringContainsString('Email', $detail->textContent);
                $this->assertSame(0, $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " edit-action ")]', $detail)->length, 'Edit belongs in the summary row, not the collapsed details.');
            }
        }
        $tables = $xpath->query('//table[thead]');
        if ($state === 'populated') {
            $this->assertCount($populatedTableCount, $tables, $routeName.' must exercise every populated table.');
        }

        foreach ($tables as $tableIndex => $table) {
            $headers = $xpath->query('./thead/tr[1]/th', $table);
            $columnCount = $this->columnCount($headers);
            $label = $routeName.' table '.($tableIndex + 1);
            $this->assertNotSame('', trim($table->getAttribute('aria-label')), $label.' needs an accessible name.');
            foreach ($headers as $header) {
                $this->assertSame('col', $header->getAttribute('scope'), $label.' needs scoped column headers.');
            }
            $this->assertGreaterThan(0, $xpath->query('ancestor::*[@role="region" and @tabindex="0" and (@aria-label or @aria-labelledby)]', $table)->length, $label.' needs a named keyboard-scrollable region.');
            $this->assertGreaterThan(0, $columnCount, $label.' needs column headers.');
            $this->assertLessThanOrEqual(6, $columnCount, $label.' should have at most six main columns.');
            foreach ($xpath->query('./tbody/tr', $table) as $row) {
                $this->assertSame($columnCount, $this->columnCount($xpath->query('./td|./th', $row)), $label.' row cells and empty-state colspan must match its headers.');
            }

            if ($state === 'populated') {
                $this->assertGreaterThan(0, $xpath->query('./tbody/tr[not(@hidden)]/td[not(@colspan)]', $table)->length, $label.' needs a real populated row.');
            } else {
                $this->assertSame(0, $xpath->query('./tbody/tr[not(@hidden)]/td[not(@colspan)]', $table)->length, $label.' must exercise its empty state.');
            }
        }

        if ($state === 'empty') {
            $this->assertMatchesRegularExpression('/\bNo\b|\bNone\b|\bNot recorded\b/i', $document->textContent, $routeName.' needs an understandable empty state.');
        }

        $response->assertDontSee('table-fixture-sensitive-value')->assertDontSee('development-only-password');
        if ($routeName === 'student.dashboard') {
            $this->assertCount(1, $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " mobile-card-list ")]'));
        }
        if ($routeName === 'student.attendance.history' && $state === 'populated') {
            $response->assertSee('Barcode verification accepted')->assertSee('Face verification rejected')->assertSee('Room entry detected');
        }
    }

    private function assertSearchAndFilterPlacement(DOMXPath $xpath, string $routeName): void
    {
        foreach ($xpath->query('//details[@data-filter-panel]') as $panel) {
            $this->assertFalse($panel->hasAttribute('open'), $routeName.' optional filters must start collapsed.');
        }

        foreach ($xpath->query('//form[translate(@method, "get", "GET")="GET" and not(contains(@class, "offering-picker")) and not(contains(@class, "vx-pagination-size"))] | //*[@data-roster-filters]') as $filters) {
            $panels = $xpath->query('ancestor::details[@data-filter-panel]', $filters);
            $optionalControls = $xpath->query('.//select | .//textarea | .//input[not(@type="hidden" or @type="submit" or @type="button" or @type="reset") and not(@name="search" or @name="audit_search" or @data-roster-search)]', $filters);
            if ($optionalControls->length > 0) {
                $this->assertCount(1, $panels, $routeName.' optional filters must use the shared disclosure.');
            } else {
                $this->assertCount(0, $panels, $routeName.' search-only forms must stay visible without a filter disclosure.');
            }
        }

        foreach ($xpath->query('//input[not(@type="hidden") and (@name="search" or @name="audit_search" or @data-roster-search)]') as $search) {
            $this->assertCount(0, $xpath->query('ancestor::details[@data-filter-panel]', $search), $routeName.' search must remain outside the collapsed filters.');
            $this->assertCount(0, $xpath->query('ancestor-or-self::*[@hidden]', $search), $routeName.' search must remain visible.');

            // Enrollment searches filter both rosters in the browser and intentionally
            // do not submit a value with the enclosing enrollment-save form.
            if ($search->hasAttribute('data-roster-search')) {
                continue;
            }

            $ownerForms = [];
            if ($search->hasAttribute('form')) {
                $formId = $search->getAttribute('form');
                $this->assertNotSame('', $formId, $routeName.' external search needs an explicit form association.');
                foreach ($xpath->query('//form[@id]') as $form) {
                    if ($form->getAttribute('id') === $formId) {
                        $ownerForms[] = $form;
                    }
                }
            } else {
                $ownerForms = iterator_to_array($xpath->query('ancestor::form[1]', $search));
            }
            $this->assertCount(1, $ownerForms, $routeName.' search must resolve to exactly one form so its value is submitted.');
            $this->assertSame('GET', strtoupper($ownerForms[0]->getAttribute('method')), $routeName.' searching must remain read-only.');

            if ($search->hasAttribute('form')) {
                $shellQuery = 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " vx-filter-shell ")][1]';
                $searchShell = $xpath->query($shellQuery, $search);
                $formShell = $xpath->query($shellQuery, $ownerForms[0]);
                $this->assertCount(1, $searchShell, $routeName.' external search needs the shared filter toolbar.');
                $this->assertCount(1, $formShell, $routeName.' search and optional filters must belong to the same toolbar.');
                $this->assertTrue($searchShell->item(0)->isSameNode($formShell->item(0)), $routeName.' search must submit with its own filters, not another form.');
                $this->assertCount(1, $xpath->query('ancestor::details[@data-filter-panel]', $ownerForms[0]), $routeName.' externally associated search must preserve its collapsed filter form.');
            }
        }
    }

    private function populateActivity(): void
    {
        $students = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->orderBy('user_id')->get();
        foreach ($students as $index => $student) {
            $this->attendance($this->session, $student, ['Present', 'Late', 'Absent'][$index]);
        }
        foreach (['Late', 'Absent'] as $index => $status) {
            $date = now()->subDays($index + 1);
            $earlierSession = AttendanceSession::create([
                'course_offering_id' => $this->offering->offering_id,
                'room_id' => $this->room->room_id,
                'opened_by' => $this->offering->instructor_id,
                'session_date' => $date->toDateString(),
                'opens_at' => $date->copy()->setTime(8, 0),
                'closes_at' => $date->copy()->setTime(9, 30),
                'status' => 'closed',
            ]);
            $this->attendance($earlierSession, $students->first(), $status);
        }

        $available = $students->first()->replicate(['university_id', 'email']);
        $available->university_id = 'DEV-STUDENT-004';
        $available->email = 'dev.student4@vsu.edu.ph';
        $available->first_name = 'Available';
        $available->last_name = 'Student';
        $available->save();

        foreach (['Barcode' => 'accepted', 'Face' => 'rejected'] as $type => $result) {
            $verification = VerificationLog::create([
                'session_id' => $this->session->session_id,
                'user_id' => $students->first()->user_id,
                'verification_type_id' => VerificationType::where('type_name', $type)->value('verification_type_id'),
                'result' => $result,
                'failure_reason' => $result === 'rejected' ? 'face_mismatch' : null,
                'metadata' => ['raw_barcode' => 'table-fixture-sensitive-value'],
                'verified_at' => now()->subMinutes($type === 'Barcode' ? 2 : 1),
            ]);
            VerificationEvidence::create([
                'verification_id' => $verification->verification_id,
                'snapshot_path' => 'table-fixtures/synthetic-verification.jpg',
                'captured_at' => now(),
            ]);
        }

        foreach ([$this->session->session_id, null] as $sessionId) {
            $event = OccupancyLog::create([
                'session_id' => $sessionId,
                'camera_id' => Camera::firstOrFail()->camera_id,
                'direction' => 'IN',
                'enter_count' => 1,
                'exit_count' => 0,
                'resulting_occupancy' => 1,
                'observed_at' => now(),
            ]);
            EntryEvidence::create([
                'occupancy_log_id' => $event->getKey(),
                'expected_user_id' => $students->first()->user_id,
                'recognized_user_id' => $students->first()->user_id,
                'status' => 'confirmed',
                'capture_status' => 'captured',
                'snapshot_path' => 'table-fixtures/synthetic-entry.jpg',
                'face_count' => 1,
                'captured_at' => now(),
            ]);
        }

        FaceEmbedding::forceCreate([
            'user_id' => $students->first()->user_id,
            'embedding_vector' => array_fill(0, 128, 0.123456),
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
        FaceReenrollmentRequest::create([
            'student_id' => $students->first()->user_id,
            'model_version' => config('biometrics.phase_2a_model_version'),
            'status' => 'pending',
            'requested_at' => now(),
        ]);
        SystemLog::create([
            'user_id' => $this->userWithRole('Administrator')->user_id,
            'action' => 'student_updated',
            'description' => 'Updated the synthetic student account for table presentation review.',
            'timestamp' => now(),
        ]);
    }

    private function attendance(AttendanceSession $session, User $student, string $status): void
    {
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->value('status_id'),
            'check_in_at' => $status === 'Absent' ? null : $session->session_date->copy()->setTime(8, $status === 'Late' ? 15 : 5),
            'attendance_method' => $status === 'Absent' ? 'manual' : 'multi_verification',
        ]);
    }

    private function prepareEmptyPage(string $routeName): void
    {
        if (in_array($routeName, ['admin.faculty', 'admin.courses', 'admin.course-offerings', 'instructor.courses', 'instructor.dashboard', 'admin.rooms', 'admin.live-monitoring.index', 'admin.schedules', 'instructor.live-monitoring.index'], true)) {
            AttendanceSession::query()->delete();
            Enrollment::query()->delete();
            Schedule::query()->delete();
            CourseOffering::query()->delete();
        }

        match ($routeName) {
            'admin.students', 'admin.face-enrollment', 'instructor.enrollment' => User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->delete(),
            'admin.faculty' => User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->delete(),
            'admin.courses' => Course::query()->delete(),
            'admin.course-offerings', 'instructor.courses', 'instructor.dashboard' => CourseOffering::query()->delete(),
            'admin.enrollments', 'instructor.class-roster', 'instructor.attendance-sessions.index', 'student.dashboard' => Enrollment::query()->delete(),
            'admin.rooms', 'admin.live-monitoring.index' => Room::query()->delete(),
            'admin.schedules', 'instructor.live-monitoring.index' => Schedule::query()->delete(),
            'admin.operational-attention', 'admin.reports' => AttendanceSession::query()->delete(),
            default => null,
        };
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->orderBy('user_id')->firstOrFail();
    }

    private function columnCount(iterable $cells): int
    {
        $count = 0;
        foreach ($cells as $cell) {
            /** @var DOMElement $cell */
            $count += max(1, (int) $cell->getAttribute('colspan'));
        }

        return $count;
    }

    private function domainState(): array
    {
        $state = [];
        foreach ([User::class, Course::class, CourseOffering::class, Room::class, Camera::class, Schedule::class, Enrollment::class, AttendanceSession::class, AttendanceRecord::class, VerificationLog::class, VerificationEvidence::class, OccupancyLog::class, EntryEvidence::class, FaceReenrollmentRequest::class, SystemLog::class] as $class) {
            $model = new $class;
            $state[$model->getTable()] = DB::table($model->getTable())->orderBy($model->getKeyName())->get()->toJson();
        }

        return $state;
    }

    /** Optional local-only HTML fixtures retain production styles for browser visual review. */
    private function writeSnapshot(string $routeName, array $parameters, string $state, string $html): void
    {
        $directory = getenv('PORTAL_TABLE_SNAPSHOTS');
        if (! $directory) {
            return;
        }

        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        $filename = str_replace('.', '-', $routeName).(isset($parameters['report']) ? '-'.$parameters['report'] : '').'-'.$state.'.html';
        $this->assertNotFalse(file_put_contents($directory.DIRECTORY_SEPARATOR.$filename, $html));
    }
}
