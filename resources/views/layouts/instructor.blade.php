<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.brand-icons')
    @include('layouts.partials.theme-init')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('page-title', 'VeriFaceX - Instructor')</title>
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f8fafc; }

        .layout { display: flex; min-height: 100vh; }

        .sidebar {
            width: 260px;
            background: #1e293b;
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-header { padding: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .logo { font-size: 1.25rem; font-weight: 700; color: #006341; }
        .logo span { color: white; }

        .nav-menu { padding: 15px 0; }
        .nav-item { display: block; padding: 12px 20px; color: #94a3b8; text-decoration: none; transition: 0.2s; }
        .nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-item i { margin-right: 10px; width: 20px; }
        .nav-badge { background: #dc2626; color: white; font-size: 0.7rem; padding: 2px 6px; border-radius: 10px; margin-left: auto; }

        .main-content { flex: 1; margin-left: 260px; display: flex; flex-direction: column; min-width: 0; }

.top-bar {
             background: var(--vx-surface);
             padding: 15px 30px;
             display: flex;
             justify-content: space-between;
             align-items: center;
             border-bottom: 1px solid #e5e7eb;
             position: sticky;
             top: 0;
             z-index: 10;
         }

        .menu-toggle { display: none; background: none; border: none; font-size: 1.5rem; cursor: pointer; }

        .header-right { display: flex; align-items: center; gap: 20px; }
        .clock { color: #6b7280; font-size: 0.9rem; }
        .notification-btn { position: relative; background: none; border: none; font-size: 1.25rem; cursor: pointer; }
        .notification-badge { position: absolute; top: -5px; right: -5px; background: #dc2626; color: white; font-size: 0.65rem; padding: 2px 5px; border-radius: 10px; }

        .profile-dropdown { position: relative; }
        .profile-btn { display: flex; align-items: center; gap: 8px; background: none; border: none; cursor: default; }
        .profile-avatar { width: 40px; height: 40px; background: #006341; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.95rem; }

        .dropdown-menu { display: none; position: absolute; top: 100%; right: 0; background: var(--vx-surface); border: 1px solid #e5e7eb; border-radius: 8px; min-width: 180px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .dropdown-menu.show { display: block; }
        .dropdown-item { display: block; padding: 10px 15px; color: #374151; text-decoration: none; }
        .dropdown-item:hover { background: #f3f4f6; }

        .page-content { padding: 0; flex: 1; }

        .card { background: var(--vx-surface); border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08); margin-bottom: 20px; }
        .card-header { display: flex; justify-content: space-between; align-items: center; gap: 15px; margin-bottom: 15px; }
        .card-title { color: #334155; font-size: 1rem; font-weight: 600; }

        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .kpi-card { background: var(--vx-surface); border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08); border-left: 4px solid #006341; }
        .kpi-value { color: #1e293b; font-size: 1.75rem; font-weight: 700; }
        .kpi-label { color: #64748b; font-size: 0.875rem; margin-top: 5px; }

        .table-container { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; color: #334155; font-size: 0.875rem; font-weight: 600; white-space: nowrap; }
        td { color: #475569; font-size: 0.875rem; }
        tbody tr:hover { background: #f8fafc; }

        .btn { display: inline-block; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-size: 0.875rem; font-weight: 500; line-height: 1.4; text-align: center; text-decoration: none; transition: background-color 0.2s, opacity 0.2s; }
        .btn-primary { background: #006341; color: white; }
        .btn-primary:hover { background: #005233; }
        .btn-secondary { background: #64748b; color: white; }
        .btn-secondary:hover { background: #475569; }
        .btn-danger { background: #dc2626; color: white; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }
        .btn:disabled { cursor: not-allowed; opacity: 0.55; }

        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; color: #334155; font-size: 0.875rem; font-weight: 500; }
        .form-input { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; background: var(--vx-surface); color: #334155; font: inherit; font-size: 0.875rem; }
        .form-input:focus { outline: 2px solid rgba(0, 99, 65, 0.15); border-color: #006341; }

                .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-error, .alert-danger { background: #fee2e2; color: #991b1b; }

        .modal { display: none; position: fixed; inset: 0; z-index: 1000; align-items: center; justify-content: center; padding: 20px; background: rgba(15, 23, 42, 0.55); }
        .modal.show { display: flex; }
        .modal-content { width: 100%; max-width: 520px; max-height: calc(100vh - 40px); overflow-y: auto; border-radius: 12px; background: var(--vx-surface); padding: 25px; box-shadow: 0 12px 35px rgba(15, 23, 42, 0.2); }
        .modal-header { display: flex; align-items: center; justify-content: space-between; gap: 15px; margin-bottom: 20px; }
        .modal-close { border: 0; background: transparent; color: #64748b; cursor: pointer; font-size: 1.5rem; }

         .footer {
             background: var(--vx-surface);
             padding: 20px 30px;
             border-top: 1px solid #e5e7eb;
             text-align: center;
             color: #6b7280;
             font-size: 0.85rem;
         }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: 0.3s; }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block; }
            .page-content { padding: 20px 15px; }
            .kpi-grid { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; }
            .card-header { align-items: flex-start; flex-direction: column; }
        }
    </style>
    @yield('extra-styles')
    <template id="instructorPageStylesTemplate">@yield('extra-styles')</template>
    @vite(['resources/css/design-system.css', 'resources/css/instructor-portal.css', 'resources/js/auto-search.js'])
    @vite(['resources/css/password-fields.css', 'resources/js/password-fields.js'])
    @vite('resources/css/portal-density.css')
    @vite('resources/css/themes.css')
</head>
<body class="portal-ui instructor-portal-shell">
    <script>
        (() => {
            const navigation = performance.getEntriesByType?.('navigation')?.[0];
            if (navigation?.type !== 'reload' || location.pathname.startsWith('/instructor/monitoring-station/')) return;
            try {
                const state = JSON.parse(sessionStorage.getItem('verifacex.instructor.persistentMonitoring') || 'null');
                if (!state?.monitoringUrl) return;
                const monitoringUrl = new URL(state.monitoringUrl, location.origin);
                if (monitoringUrl.origin !== location.origin) return;
                monitoringUrl.searchParams.set('workspace', location.href);
                location.replace(monitoringUrl.href);
            } catch (error) {
                // A normal page reload remains available when session storage is unavailable.
            }
        })();
    </script>
    <div class="layout">
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="logo"><img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo" style="width: 32px; height: 32px; margin-right: 8px; vertical-align: middle;">VeriFace<span>X</span></div>
                <div style="color:#94a3b8;font-size:.78rem;margin-top:6px;">Instructor Portal</div>
            </div>
            <nav class="nav-menu">
                <div class="nav-section">Overview</div>
                <a href="{{ route('instructor.dashboard') }}" class="nav-item {{ request()->is('instructor/dashboard*') ? 'active' : '' }}">
                    <i class="ri-dashboard-line"></i> Dashboard
                </a>
                <div class="nav-section">Teaching</div>
                <a href="{{ route('instructor.courses') }}" class="nav-item {{ request()->is('instructor/courses*') ? 'active' : '' }}">
                    <i class="ri-book-2-line"></i> Year &amp; Sections
                </a>

                <a href="{{ route('instructor.schedule') }}" class="nav-item {{ request()->routeIs('instructor.schedule') ? 'active' : '' }}"><i class="ri-calendar-line" aria-hidden="true"></i> Schedule</a>
                <a href="{{ route('instructor.attendance-sessions.index') }}" class="nav-item {{ request()->is('instructor/attendance-sessions*') ? 'active' : '' }}">
                    <i class="ri-file-list-3-line"></i> Attendance
                </a>
                <div class="nav-section">Monitoring</div>
                <a href="{{ route('instructor.live-monitoring.index') }}" data-monitoring-home-link class="nav-item {{ request()->is('instructor/live-monitoring*') || request()->is('instructor/monitoring-station*') ? 'active' : '' }}">
                    <i class="ri-live-line"></i> Live Monitoring
                </a>
                <div class="nav-section">Insights</div>
                <a href="{{ route('instructor.reports') }}" class="nav-item {{ request()->is('instructor/reports*') ? 'active' : '' }}">
                    <i class="ri-bar-chart-box-line"></i> Reports
                </a>
                <div class="nav-section">Account</div>
                <a href="{{ route('instructor.profile') }}" class="nav-item {{ request()->is('instructor/profile*') ? 'active' : '' }}">
                    <i class="ri-user-settings-line"></i> Profile
                </a>
            </nav>
            <div class="sidebar-footer">
                <button type="button" class="nav-item sidebar-logout" onclick="showLogoutModal()">
                    <i class="ri-logout-box-line" aria-hidden="true"></i> Logout
                </button>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" hidden>
                    @csrf
                </form>
            </div>
        </aside>
        @include('layouts.partials.sidebar-toggle')

        <main class="main-content">
            <header class="top-bar">
                <button type="button" class="topbar-context" data-sidebar-opener aria-controls="sidebar" aria-expanded="false" aria-label="Open navigation for @yield('header-page', 'Teaching Workspace')">
                    <span class="topbar-context-icon"><i class="@yield('header-icon', 'ri-presentation-line')"></i></span>
                    <span class="topbar-context-copy"><span>@yield('header-section', 'Instructor Portal')</span><strong>@yield('header-page', 'Teaching Workspace')</strong></span>
                </button>
                <div class="header-right">
                    @include('layouts.partials.theme-toggle')
                    <button type="button" id="studentNotificationBell" class="student-notification-bell" aria-label="Notifications" aria-controls="studentNotificationDrawer" aria-expanded="false">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span id="studentNotificationCount" hidden>0</span>
                    </button>
                    <span class="clock"><i class="ri-time-line" aria-hidden="true"></i><span id="clock"></span></span>
                    <details class="instructor-account-menu" data-account-menu>
                        <summary class="profile-btn profile-shortcut" aria-label="Instructor profile shortcuts">
                            <div class="profile-avatar" aria-hidden="true">{{ substr(Auth::user()->first_name, 0, 1) }}{{ substr(Auth::user()->last_name, 0, 1) }}</div>
                            <span class="profile-copy"><strong>{{ Auth::user()->full_name }}</strong><small>Instructor</small></span>
                        </summary>
                        <nav aria-label="Profile shortcuts">
                            <a href="{{ route('instructor.profile') }}"><i class="ri-user-settings-line" aria-hidden="true"></i> My Profile</a>
                        </nav>
                    </details>
                    @include('layouts.partials.account-menu-control')
                </div>
             </header>
             <div class="page-content">
                 @include('layouts.partials.instructor-back-navigation')
                @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
                @endif
                @if($errors->any())
                <div class="alert alert-danger" role="alert"><strong>Please correct the following:</strong><ul style="margin:8px 0 0 20px;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif

                @yield('content')
            </div>

<x-system-footer />
        </main>
    </div>

    @include('layouts.partials.sidebar-control')
    <script>
        function updateClock() {
            const now = new Date();
            document.getElementById('clock').textContent = now.toLocaleString();
        }
        updateClock();
        setInterval(updateClock, 1000);

        let logoutTrigger = null;
        let logoutScroll = '';
        function showLogoutModal() {
            const modal = document.getElementById('logoutModal');
            if (modal.style.display === 'flex') return;
            logoutTrigger = document.activeElement;
            logoutScroll = document.body.style.overflow;
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
            document.querySelector('.layout').inert = true;
            document.getElementById('cancelStudentLogout').focus();
        }

        function hideLogoutModal() {
            document.getElementById('logoutModal').style.display = 'none';
            document.body.style.overflow = logoutScroll;
            document.querySelector('.layout').inert = false;
            logoutTrigger?.focus();
        }

        function confirmLogout() {
            hideLogoutModal();
            if (!window.studentEvaluation?.beforeLogout()) completeInstructorLogout();
        }

        function completeInstructorLogout() {
            const logoutMessage = JSON.stringify({ type: 'logout', at: Date.now() });
            window.dispatchEvent(new CustomEvent('verifacex:logout'));
            try {
                sessionStorage.removeItem('verifacex.instructor.persistentMonitoring');
            } catch (error) {
                // Logout does not depend on session storage availability.
            }
            try {
                localStorage.setItem('verifacex.instructor.logout', logoutMessage);
            } catch (error) {
                // Logout must still work when browser storage is unavailable.
            }
            try {
                const channel = new BroadcastChannel('verifacex.instructor.session');
                channel.postMessage(JSON.parse(logoutMessage));
                channel.close();
            } catch (error) {
                // The storage event remains the cross-tab fallback.
            }
            document.getElementById('logout-form').requestSubmit();
        }
    </script>

    @include('layouts.partials.portal-logout')
    @include('student.partials.evaluation-modal', ['evaluationPortal' => 'instructor'])

    <style>
        #logoutModal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        #logoutModal.show { display: flex; }
        #logoutModal .modal-content {
            background: var(--vx-surface);
            border-radius: 16px;
            width: 100%;
            max-width: 380px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        #logoutModal .modal-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }
        #logoutModal .modal-icon i {
            font-size: 1.75rem;
            color: #dc2626;
        }
        #logoutModal .modal-header {
            padding: 0;
            border: none;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        #logoutModal .modal-header h3 { margin: 0; color: #1e293b; font-size: 1.25rem; font-weight: 600; }
        #logoutModal .modal-body { padding: 10px 0; color: #64748b; }
        #logoutModal .modal-body p { margin: 0; font-size: 0.95rem; }
        #logoutModal .modal-footer {
            padding: 20px 0 0;
            border: none;
            display: flex;
            justify-content: center;
            gap: 12px;
        }
        #logoutModal .btn { padding: 10px 24px; border-radius: 8px; font-weight: 500; cursor: pointer; border: none; transition: all 0.2s; }
        #logoutModal .btn-secondary { background: #f1f5f9; color: #475569; }
        #logoutModal .btn-secondary:hover { background: #e2e8f0; }
        #logoutModal .btn-danger { background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%); color: white; }
         #logoutModal .btn-danger:hover { background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%); }
     </style>
     <style>
         /* Privacy and Terms Modals */
         #privacyModal, #termsModal {
             z-index: 1001;
         }
         #privacyModal .modal-content, #termsModal .modal-content {
             max-width: 900px;
             max-height: 80vh;
         }
         #privacyModal .modal-body iframe, #termsModal .modal-body iframe {
             width: 100%;
             height: 100%;
             border: none;
         }
     </style>
     @yield('extra-scripts')
     <template id="instructorPageScriptsTemplate">@yield('extra-scripts')</template>
     <div id="privacyModal" class="modal-overlay" style="display: none;">
         <div class="modal-content">
             <div class="modal-icon">
                 <i class="ri-file-text-line"></i>
             </div>
             <div class="modal-header" style="justify-content: center; border: none; padding-bottom: 0;">
                 <h3>Privacy Policy</h3>
             </div>
             <div class="modal-body" style="text-align: center; padding-top: 10px;">
                 @include('shared.policies.privacy')
             </div>
             <div class="modal-footer" style="justify-content: center; border: none; padding-top: 0;">
                 <button class="btn btn-secondary" onclick="hidePrivacyModal()">Close</button>
             </div>
         </div>
     </div>
     <div id="termsModal" class="modal-overlay" style="display: none;">
         <div class="modal-content">
             <div class="modal-icon">
                 <i class="ri-file-text-line"></i>
             </div>
             <div class="modal-header" style="justify-content: center; border: none; padding-bottom: 0;">
                 <h3>Terms of Use</h3>
             </div>
             <div class="modal-body" style="text-align: center; padding-top: 10px;">
                 @include('shared.policies.terms')
             </div>
             <div class="modal-footer" style="justify-content: center; border: none; padding-top: 0;">
                 <button class="btn btn-secondary" onclick="hideTermsModal()">Close</button>
             </div>
         </div>
     </div>
 @include('layouts.partials.chart-type-controls')
@include('student.partials.notifications')
@include('layouts.partials.destructive-action-dialog')
@include('layouts.partials.session-history-guard')
</body>
     <script>
         function openPrivacyModal() {
             document.getElementById('privacyModal').style.display = 'flex';
         }

         function hidePrivacyModal() {
             document.getElementById('privacyModal').style.display = 'none';
         }

         function openTermsModal() {
             document.getElementById('termsModal').style.display = 'flex';
         }

         function hideTermsModal() {
            document.getElementById('termsModal').style.display = 'none';
         }
     </script>
 </html>
