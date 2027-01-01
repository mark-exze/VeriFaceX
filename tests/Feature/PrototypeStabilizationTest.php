<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Students\EmailDomainValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PrototypeStabilizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    public function test_active_accounts_login_by_role_name_and_inactive_accounts_are_denied(): void
    {
        foreach (['Administrator' => 'admin.dashboard', 'Instructor' => 'instructor.dashboard', 'Student' => 'student.dashboard'] as $role => $dashboard) {
            $user = $this->user($role);
            $this->post(route('login'), ['login' => $user->email, 'password' => 'development-only-password'])
                ->assertRedirect(route($role === 'Student' ? 'student.dashboard' : $dashboard));
            $this->post(route('logout'));
        }

        $student = $this->user('Student');
        $student->update(['status' => 'Inactive']);

        $this->post(route('login'), ['login' => $student->email, 'password' => 'development-only-password'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_primary_navigation_contains_current_scope_and_hides_later_increment_features(): void
    {
        $admin = $this->actingAs($this->user('Administrator'))->get(route('admin.dashboard'));
        $admin->assertOk()
            ->assertSee('Super Administrator Portal')
            ->assertSee(route('admin.academics'), false)
            ->assertSee(route('admin.operations'), false)
            ->assertSee(route('admin.evaluations.index'), false)
            ->assertSee('id="menuToggle"', false)
            ->assertSee('aria-controls="sidebar"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-label="Collapse navigation"', false)
            ->assertDontSee('Unresolved Alerts');

        $instructor = $this->actingAs($this->user('Instructor'))->get(route('instructor.dashboard'));
        $instructor->assertOk()
            ->assertSee('Instructor Portal')
            ->assertSee(route('instructor.live-monitoring.index'), false)
            ->assertSee('id="menuToggle"', false)
            ->assertSee('aria-controls="sidebar"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-label="Collapse navigation"', false)
            ->assertDontSee('Alerts by');

        $student = $this->actingAs($this->user('Student'))->get(route('student.dashboard'));
        $student->assertOk()->assertSee('Student Portal')->assertSee('id="studentNotificationDrawer"', false);
    }

    public function test_instructor_profile_updates_real_fields_and_password(): void
    {
        $this->mock(EmailDomainValidator::class, fn ($mock) => $mock->shouldReceive('accepts')->with('gmail.com')->andReturn(true));
        $instructor = $this->user('Instructor');

        $this->actingAs($instructor)->post(route('instructor.profile.update'), [
            'email' => 'updated.instructor@gmail.com',
        ])->assertRedirect()->assertSessionHas('success');

        $this->post(route('instructor.profile.change-password'), [
            'current_password' => 'development-only-password',
            'password' => 'new-development-password',
            'password_confirmation' => 'new-development-password',
        ])->assertRedirect()->assertSessionHas('success');

        $instructor->refresh();
        $this->assertSame('updated.instructor@gmail.com', $instructor->email);
        $this->assertTrue(Hash::check('new-development-password', $instructor->password));
    }

    public function test_later_increment_occupancy_ingestion_is_not_publicly_routed(): void
    {
        $this->post('/api/occupancy/update', ['room_id' => 1, 'count' => 99])->assertNotFound();
    }

    public function test_instructor_layout_supplies_shared_component_styles(): void
    {
        $response = $this->actingAs($this->user('Instructor'))->get(route('instructor.dashboard'));

        $response->assertOk()
            ->assertSee('class="kpi-grid"', false)
            ->assertSee('class="card"', false)
            ->assertSee('class="table-container"', false)
            ->assertSee('.kpi-grid {', false)
            ->assertSee('.kpi-card {', false)
            ->assertSee('.card {', false)
            ->assertSee('.table-container {', false)
            ->assertSee('.btn-primary {', false)
            ->assertSee('@media (max-width: 768px)', false);

        // Status colours are a single shared component so a badge reads the same
        // in every portal. No layout may reintroduce a private status palette.
        $designSystem = file_get_contents(resource_path('css/design-system.css'));

        $this->assertStringContainsString('.status-scheduled', $designSystem);
        $this->assertStringContainsString('--vx-badge-bg', $designSystem);
        foreach (['admin', 'instructor', 'student'] as $layout) {
            $styles = file_get_contents(resource_path("views/layouts/{$layout}.blade.php"));
            $this->assertStringNotContainsString('.status-scheduled {', $styles, "The {$layout} layout must not redefine status colours.");
            $this->assertStringNotContainsString('.status-active {', $styles, "The {$layout} layout must not redefine status colours.");
        }
    }

    public function test_no_view_reintroduces_a_private_status_or_empty_state_palette(): void
    {
        // Status colours and the stacked empty state are shared components. A
        // view-level copy silently diverges, which is how the same badge came
        // to render in five different greens across the portals.
        $statusStates = ['status-active', 'status-inactive', 'status-present', 'status-absent', 'status-late', 'status-scheduled', 'status-open', 'status-closed', 'status-cancelled', 'status-enrolled'];
        $offenders = [];

        foreach (glob(resource_path('views').'/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
            $markup = file_get_contents($file);
            if (! preg_match('/(?s)<style>(.*?)<\/style>/', $markup, $match)) {
                continue;
            }
            $css = $match[1];
            $relative = str_replace(resource_path('views').'\\', '', $file);

            foreach ($statusStates as $state) {
                if (preg_match('/\.'.$state.'\s*(,[^{]*)?\{[^}]*(background|color)\s*:/', $css)) {
                    $offenders[] = "{$relative} redefines .{$state} colours";
                }
            }

            if (preg_match('/\.empty-state\s*(,[^{]*)?\{[^}]*(background|color|padding)\s*:/', $css)) {
                $offenders[] = "{$relative} redefines .empty-state";
            }

            if (str_contains($markup, 'class="empty-state"><i ') && ! str_contains($markup, 'empty-state--stacked')) {
                $offenders[] = "{$relative} uses a rich empty state without the shared modifier";
            }
        }

        $this->assertSame([], $offenders, "Views must not redefine shared components:\n".implode("\n", $offenders));
    }

    public function test_charts_are_limited_to_bar_line_and_doughnut(): void
    {
        // Three deliberate forms only. Chart.js also offers radar, polarArea,
        // bubble, and scatter, which read as decoration rather than as
        // operational data, so a new chart must pick from this set.
        $allowed = ['bar', 'line', 'doughnut'];
        $used = [];

        foreach (glob(resource_path('views').'/{,*/,*/*/}*.blade.php', GLOB_BRACE) as $file) {
            $source = file_get_contents($file);

            // Gated on the file actually constructing a chart, because an
            // unrelated payload such as `{ type: 'logout' }` also carries a
            // `type` property.
            if (! str_contains($source, 'new Chart')) {
                continue;
            }

            // Both spellings are in use: an explicit `type:` property, and the
            // positional third argument of the dashboard's chart() helper.
            preg_match_all('/type:\s*\'(\w+)\'/', $source, $property);
            preg_match_all('/chart\(\'[^\']+\',\s*\'[^\']+\',\s*\'(\w+)\'/', $source, $positional);

            foreach (array_merge($property[1], $positional[1]) as $type) {
                $used[$type] = str_replace(resource_path('views').'\\', '', $file);
            }
        }

        $this->assertNotEmpty($used, 'The chart-type guard must actually be scanning views.');
        $this->assertSame(
            [],
            array_diff(array_keys($used), $allowed),
            'Charts may only use bar, line, or doughnut. Found: '.implode(', ', array_keys($used))
        );
    }

    public function test_no_source_file_carries_misencoded_unicode(): void
    {
        // A separator such as "·" or "–" re-encoded through Windows-1252 twice
        // renders as literal "Ã‚Â·" in the page. Nothing in the UI needs a byte
        // sequence like that, so its presence always means a mis-encoded write.
        $misencoded = '/[\x{00C2}-\x{00C3}\x{00E0}-\x{00E3}][\x{0080}-\x{00BF}\x{20AC}\x{201A}\x{201C}\x{201E}]/u';
        $offenders = [];
        $paths = [
            resource_path('views'),
            resource_path('css'),
            resource_path('js'),
        ];

        $files = [];
        foreach ($paths as $path) {
            foreach (glob($path.'/{,*/,*/*/}*.{blade.php,php,css,js,mjs}', GLOB_BRACE) as $file) {
                $files[] = $file;
            }
        }

        $this->assertNotEmpty($files, 'The encoding guard must actually be scanning source files.');

        foreach ($files as $file) {
            $source = file_get_contents($file);
            $relative = str_replace(base_path().'\\', '', $file);

            // A truncated multi-byte sequence is the other half of the same
            // accident, and it also defeats the pattern match below, so it is
            // reported on its own rather than passing unnoticed.
            if (! mb_check_encoding($source, 'UTF-8')) {
                $offenders[] = "{$relative} is not valid UTF-8";

                continue;
            }

            if (preg_match_all($misencoded, $source, $matches, PREG_OFFSET_CAPTURE) === false) {
                $offenders[] = "{$relative} could not be pattern matched: ".preg_last_error_msg();

                continue;
            }

            foreach ($matches[0] as $match) {
                $codePoints = array_map(
                    fn (string $char): string => 'U+'.strtoupper(dechex(mb_ord($char, 'UTF-8'))),
                    preg_split('//u', $match[0], -1, PREG_SPLIT_NO_EMPTY)
                );

                $offenders[] = sprintf(
                    '%s line %d: %s',
                    $relative,
                    substr_count(substr($source, 0, $match[1]), "\n") + 1,
                    implode(' ', $codePoints)
                );
            }
        }

        $this->assertSame([], $offenders, "Source files must be UTF-8 encoded exactly once:\n".implode("\n", $offenders));
    }

    public function test_shared_layout_contains_horizontal_overflow_inside_tables(): void
    {
        $styles = file_get_contents(resource_path('css/design-system.css'));
        $students = file_get_contents(resource_path('views/admin/students.blade.php'));
        $faculty = file_get_contents(resource_path('views/admin/faculty.blade.php'));
        $adminLayout = file_get_contents(resource_path('views/layouts/admin.blade.php'));

        $this->assertStringContainsString('overflow-x: hidden', $styles);
        $this->assertStringContainsString('width: calc(100% - 260px)', $styles);
        $this->assertStringContainsString('overscroll-behavior-x: contain', $styles);
        $this->assertStringContainsString('.main-content { width: 100%; max-width: 100%; }', $styles);
        $this->assertStringContainsString('.table-container { width: 100%; max-width: 100%; min-width: 0; margin: 0;', $styles);
        $this->assertStringNotContainsString('padding-right: clamp(72px, 6vw, 96px)', $styles);
        $this->assertStringNotContainsString('.table-container:has(.action-menu) { overflow: visible; }', $styles);
        $this->assertStringNotContainsString('tbody tr:nth-last-child(-n + 2) .action-menu-panel', $styles);
        $this->assertStringContainsString('.action-menu-panel[popover]:popover-open', $styles);
        $this->assertStringContainsString('@media(max-width:820px){.student-table{max-height:none!important;overflow:visible!important}}', $students);
        $this->assertStringContainsString('popover="manual"', $students);
        $this->assertStringContainsString('@media(min-width:1500px){.student-table{overflow:visible!important}}', $students);
        $this->assertStringContainsString('@media(max-width:640px){.faculty-table{overflow:visible}}', $faculty);
        $this->assertStringContainsString('popover="manual"', $faculty);
        $this->assertStringContainsString('@media(min-width:1200px){.faculty-table{overflow:visible}}', $faculty);
        $this->assertStringContainsString('panel.showPopover()', $adminLayout);
        $this->assertStringContainsString('triggerRect.top - panelRect.height - 8', $adminLayout);
        $this->assertStringContainsString("panel.style.setProperty('top', `\${top}px`, 'important')", $adminLayout);
        $this->assertStringContainsString("panel.closest('details.action-menu')?.removeAttribute('open')", $adminLayout);
    }

    public function test_shared_portal_script_preserves_sidebar_scroll_position(): void
    {
        $script = file_get_contents(resource_path('js/auto-search.js'));

        $this->assertStringContainsString('verifacex.sidebar.scrollTop', $script);
        $this->assertStringContainsString("sidebar.addEventListener('scroll'", $script);
        $this->assertStringContainsString("window.addEventListener('pagehide'", $script);
        $this->assertStringContainsString('sidebar.scrollTop = savedPosition', $script);
    }

    public function test_active_instructor_pages_render_with_the_shared_layout(): void
    {
        $instructor = $this->user('Instructor');

        foreach (['instructor.dashboard', 'instructor.courses', 'instructor.attendance-sessions.index', 'instructor.facial-verification', 'instructor.profile'] as $route) {
            $this->actingAs($instructor)->get(route($route))->assertOk()->assertSee('Instructor Portal');
        }
        $this->get(route('instructor.enrollment'))->assertRedirect(route('instructor.courses'));
    }

    public function test_login_uses_neutral_occupancy_anomaly_wording(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Mismatch and tailgating alerts')
            ->assertSee('Occupancy mismatch and possible entry anomaly monitoring');
    }

    public function test_landing_mobile_navigation_has_working_accessible_controls(): void
    {
        $this->get(route('landing'))
            ->assertOk()
            ->assertSee('id="landingMenuToggle"', false)
            ->assertSee('aria-controls="landingNavigation"', false)
            ->assertSee('landingMenuToggle.addEventListener', false)
            ->assertSee('nav.open{display:flex}', false)
            ->assertSee("document.addEventListener('click'", false)
            ->assertSee('href="#home"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('terms').'"', false)
            ->assertSee('href="'.route('privacy').'"', false)
            ->assertSee('id="team"', false)
            ->assertSee('ri-scan-2-line', false)
            ->assertSee('Researcher Two')
            ->assertSee('Researcher Four')
            ->assertSee('Home')
            ->assertSee('Login');
    }
}
