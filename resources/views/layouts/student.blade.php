<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.brand-icons')
    @include('layouts.partials.theme-init')
    <meta charset="UTF-8">
    <link rel="manifest" href="{{ asset('student.webmanifest') }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('page-title', 'VeriFaceX - Student')</title>
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f8fafc; font-size: 16px; }
        .layout { display: flex; min-height: 100vh; }
        .sidebar {
            width: 260px;
            background: #1e293b;
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            z-index: 50;
            transition: transform 0.25s ease;
        }
        .sidebar-header { padding: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .logo { font-size: 1.25rem; font-weight: 700; color: #006341; }
        .logo span { color: white; }
        .nav-menu { padding: 15px 0; }
        .nav-item { display: block; padding: 14px 20px; color: #94a3b8; text-decoration: none; transition: 0.2s; font-size: 1.05rem; }
        .nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-item i { margin-right: 10px; width: 22px; }
        .main-content { flex: 1; margin-left: 260px; min-width: 0; display: flex; flex-direction: column; }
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
        .menu-toggle { display: none; align-items: center; justify-content: center; width: 42px; height: 42px; background: none; border: 1px solid #e2e8f0; border-radius: 9px; color: #334155; font-size: 1.5rem; cursor: pointer; }
        .sidebar-backdrop { display: none; }
.header-left { font-size: 1.1rem; font-weight: 600; color: #1e293b; }
.header-right { display: flex; align-items: center; gap: 20px; }
.clock { color: #6b7280; font-size: 1rem; }
        .notification-btn { position: relative; background: none; border: none; font-size: 1.25rem; cursor: pointer; }
        .notification-badge { position: absolute; top: -5px; right: -5px; background: #dc2626; color: white; font-size: 0.65rem; padding: 2px 5px; border-radius: 10px; }
        .profile-btn { display: flex; align-items: center; gap: 8px; background: none; border: none; cursor: default; font-size: 1rem; }
        .profile-avatar { width: 40px; height: 40px; background: #006341; color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 0.95rem; }
        .profile-chevron { color: #64748b; transition: transform .2s ease; }
        .profile-btn[aria-expanded="true"] .profile-chevron { transform: rotate(180deg); }
        .dropdown-menu { display: none; position: absolute; top: 100%; right: 0; background: var(--vx-surface); border: 1px solid #e5e7eb; border-radius: 8px; min-width: 180px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .dropdown-menu.show { display: block; }
        .dropdown-item { display: block; padding: 10px 15px; color: #374151; text-decoration: none; }
        .dropdown-item:hover { background: #f3f4f6; }
        .page-content { padding: 30px; flex: 1; }
        .footer { background: var(--vx-surface); padding: 20px 30px; border-top: 1px solid #e5e7eb; text-align: center; color: #6b7280; font-size: 1rem; }
        @media (max-width: 768px) {
            body.menu-open { overflow: hidden; }
            .sidebar { width: min(82vw, 290px); transform: translateX(-100%); box-shadow: 12px 0 30px rgba(15,23,42,.22); }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: inline-flex; }
            .sidebar-backdrop { display: none; position: fixed; inset: 0; z-index: 40; border: 0; background: rgba(15,23,42,.48); }
            .sidebar-backdrop.show { display: block; }
            .top-bar { padding: 10px 15px; }
            .header-left, .clock { display: none; }
            .profile-btn > span { display: none; }
            .profile-btn { gap: 3px; }
            .profile-chevron { font-size: .9rem; }
            .page-content { padding: 20px 15px; }
            .footer { padding: 16px; font-size: .8rem; }
        }

        .card { background: var(--vx-surface); border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-bottom: 20px; overflow: hidden; }
        .card-header { padding: 20px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; }
        .card-title { font-size: 1.25rem; font-weight: 600; color: #1e293b; }
        .card-body { padding: 20px; }

        .table-container { overflow-x: auto; }
        .table { width: 100%; border-collapse: collapse; }
        .table th, .table td { padding: 14px 18px; text-align: left; border-bottom: 1px solid #f1f5f9; }
        .table th { background: #f8fafc; font-weight: 600; color: #475569; font-size: 1rem; }
        .table td { color: #334155; font-size: 1rem; }
        .table tbody tr:hover { background: #f8fafc; }

        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 12px 18px; border-radius: 8px; font-size: 1rem; font-weight: 500; cursor: pointer; border: none; transition: 0.2s; text-decoration: none; }
        .btn-primary { background: #006341; color: white; }
        .btn-primary:hover { background: #005336; }
        .btn-secondary { background: #f1f5f9; color: #475569; }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-danger { background: #dc2626; color: white; }
        .btn-danger:hover { background: #b91c1c; }
        .btn-sm { padding: 8px 14px; font-size: 0.95rem; }

        .form-input { width: 100%; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 1rem; transition: 0.2s; }
        .form-input:focus { outline: none; border-color: #006341; box-shadow: 0 0 0 3px rgba(0,99,65,0.1); }

        .current-week { font-weight: 500; color: #334155; }

        .kpi-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 25px; }
        .kpi-card { background: var(--vx-surface); border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .kpi-icon { width: 52px; height: 52px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 15px; }
        .kpi-icon.attendance { background: #dbeafe; color: #2563eb; }
        .kpi-icon.present { background: #dcfce7; color: #16a34a; }
        .kpi-icon.late { background: #fef3c7; color: #d97706; }
        .kpi-value { font-size: 2.25rem; font-weight: 700; color: #1e293b; }
        .kpi-label { color: #64748b; font-size: 1rem; margin-top: 5px; }

        .summary-stats { display: flex; gap: 30px; margin-bottom: 20px; justify-content: center; }
        .summary-item { text-align: center; }
        .summary-value { font-size: 2.25rem; font-weight: 700; }
        .summary-value.present { color: #16a34a; }
        .summary-value.late { color: #d97706; }
        .summary-value.absent { color: #dc2626; }
        .summary-label { color: #64748b; font-size: 1rem; }

        .notification-item { display: flex; gap: 16px; padding: 20px; border-bottom: 1px solid #e2e8f0; }
        .notification-item:last-child { border-bottom: none; }
        .notif-icon { font-size: 1.5rem; color: #006341; width: 40px; height: 40px; background: #dcfce7; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .notif-content { flex: 1; }
        .notif-content p { margin: 0 0 5px; color: #334155; font-size: 1rem; }
        .notif-time { font-size: 0.95rem; color: #94a3b8; }


        .form-group { margin-bottom: 15px; }
        .form-label { display: block; margin-bottom: 5px; color: #334155; font-weight: 500; font-size: 1rem; }
        .form-input:disabled { background: #f1f5f9; color: #64748b; }

        .face-enrollment-section h4, .privacy-section h4, .password-section h4 { margin-bottom: 15px; color: #1e293b; font-size: 1.1rem; }
        .face-status { margin-bottom: 15px; }
        .face-status p { color: #64748b; font-size: 1rem; margin-top: 5px; }

        .consent-card { background: #f8fafc; padding: 15px; border-radius: 8px; margin-bottom: 15px; }
        .consent-card label { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; cursor: pointer; font-size: 1rem; }
        .consent-date { color: #64748b; font-size: 0.95rem; margin-top: 10px; }

        .alert { padding: 14px 18px; border-radius: 6px; margin-bottom: 15px; font-size: 1rem; }
        .alert-success { background: #dcfce7; color: #16a34a; }
        .alert-danger { background: #fee2e2; color: #dc2626; }

        .filter-card { margin-bottom: 25px; }
        .filter-form { display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end; }
        .filter-group { display: flex; flex-direction: column; gap: 5px; min-width: 150px; }
        .filter-group label { font-size: 1rem; color: #64748b; }

        .schedule-table { width: 100%; border-collapse: collapse; }
        .schedule-table th, .schedule-table td { padding: 14px; text-align: center; border: 1px solid #e2e8f0; font-size: 1rem; }
        .schedule-table th { background: #f8fafc; font-weight: 600; color: #334155; }
        .time-slot { background: #f8fafc; font-weight: 500; color: #64748b; width: 100px; }
        .class-card { background: #dcfce7; padding: 10px; border-radius: 6px; margin: 4px 0; text-align: left; }
        .class-card strong { display: block; color: #16a34a; font-size: 1rem; }
        .class-card span { font-size: 0.9rem; color: #64748b; }

        @media (max-width: 768px) {
            .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .filter-form { flex-direction: column; align-items: stretch; }
            .summary-stats { flex-wrap: wrap; }
        }
        :focus-visible { outline: 3px solid rgba(0, 99, 65, .3); outline-offset: 2px; }
.student-account-menu{position:relative}
.student-account-menu summary{list-style:none}
.student-account-menu summary::-webkit-details-marker{display:none}
.student-account-menu nav{position:absolute;right:0;top:100%;z-index:120;width:min(240px,calc(100vw - 24px));padding:6px;border:1px solid var(--vx-border);border-radius:12px;background:var(--vx-surface);box-shadow:var(--vx-shadow-sm)}
.student-account-menu nav a{display:flex;align-items:center;gap:10px;min-height:44px;padding:11px 12px;border-radius:7px;color:var(--vx-text);text-decoration:none;font-size:.85rem}
.student-account-menu nav a i{color:var(--vx-brand);font-size:1rem}
.student-account-menu nav a:is(:hover,:focus-visible){background:var(--vx-surface-muted)}
</style>
    @yield('extra-styles')
    @vite(['resources/css/design-system.css', 'resources/css/student-portal.css', 'resources/js/auto-search.js'])
    @vite(['resources/css/password-fields.css', 'resources/js/password-fields.js'])
    @vite('resources/css/portal-density.css')
    @vite('resources/css/themes.css')
</head>
<body class="portal-ui student-portal-shell">
    <div class="layout">
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="logo"><img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo" style="width: 32px; height: 32px; margin-right: 8px; vertical-align: middle;">VeriFace<span>X</span></div>
                <div style="color:#94a3b8;font-size:.78rem;margin-top:6px;">Student Portal</div>
            </div>
            <nav class="nav-menu">
                <div class="nav-section">Overview</div>
                <a href="{{ route('student.dashboard') }}" class="nav-item {{ request()->is('student/dashboard*') ? 'active' : '' }}">
                    <i class="ri-dashboard-line"></i> Dashboard
                </a>
                <div class="nav-section">Academics</div>
                <a href="{{ route('student.schedule') }}" class="nav-item {{ request()->is('student/schedule*') ? 'active' : '' }}">
                    <i class="ri-calendar-line"></i> Schedule
                </a>
                <a href="{{ route('student.attendance.history') }}" class="nav-item {{ request()->is('student/attendance-history*') ? 'active' : '' }}">
                    <i class="ri-history-line"></i> Activity History
                </a>
                @if(config('learning.enabled'))
                <a href="{{ route('activity.index') }}" class="nav-item {{ request()->routeIs('activity.*', 'student.camera-evaluation.*') ? 'active' : '' }}"><i class="ri-puzzle-line"></i> Learning Activity</a>
                @endif
                <div class="nav-section">Account</div>
                <a href="{{ route('student.profile') }}" class="nav-item {{ request()->routeIs('student.profile*', 'student.face-enrollment.*') ? 'active' : '' }}">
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
        <button type="button" class="sidebar-backdrop" id="sidebarBackdrop" aria-label="Close navigation" onclick="closeSidebar()"></button>

        <main class="main-content">
            <header class="top-bar">
                <button type="button" class="topbar-context" data-sidebar-opener aria-controls="sidebar" aria-expanded="false" aria-label="Open navigation for @yield('header-page', 'Student Workspace')">
                    <span class="topbar-context-icon"><i class="@yield('header-icon', 'ri-graduation-cap-line')" aria-hidden="true"></i></span>
                    <span class="topbar-context-copy"><span>@yield('header-section', 'Student Portal')</span><strong>@yield('header-page', 'Student Workspace')</strong></span>
                </button>
                <div class="header-right">
                    @include('layouts.partials.theme-toggle')
                    <button type="button" id="studentNotificationBell" class="student-notification-bell" aria-label="Notifications" aria-controls="studentNotificationDrawer" aria-expanded="false">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span id="studentNotificationCount" hidden>0</span>
                    </button>
                    <span class="clock"><i class="ri-time-line" aria-hidden="true"></i><span id="clock"></span></span>
                    <details class="student-account-menu" data-account-menu>
                        <summary class="profile-btn profile-shortcut" aria-label="Student profile shortcuts">
                            <div class="profile-avatar" aria-hidden="true">{{ substr(Auth::user()->first_name, 0, 1) }}{{ substr(Auth::user()->last_name, 0, 1) }}</div>
                            <span class="profile-copy"><strong>{{ Auth::user()->full_name }}</strong><small>Student</small></span>
                        </summary>
                        <nav aria-label="Profile shortcuts">
                            <a href="{{ route('student.profile') }}"><i class="ri-user-line" aria-hidden="true"></i>Personal and academic info</a>
                            <a href="{{ route('student.profile') }}#studentBarcode"><i class="ri-barcode-line" aria-hidden="true"></i>My barcode</a>
                            <a href="{{ route('student.face-enrollment.show') }}"><i class="ri-user-smile-line" aria-hidden="true"></i>Face Enrollment</a>
                            <a href="{{ route('student.profile') }}#passwordSecurity"><i class="ri-key-2-line" aria-hidden="true"></i>Change Password</a>
                        </nav>
                    </details>
                    @include('layouts.partials.account-menu-control')
                </div>
             </header>
             <div class="page-content">
                 @include('layouts.partials.student-back-navigation')
                @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if(session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
                @endif
                @if($errors->any() && !(request()->routeIs('student.profile') && $errors->hasAny(['current_password', 'password', 'password_confirmation'])))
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
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('logoutModal').style.display !== 'flex') {
                closeSidebar();
            }
        });

        document.querySelectorAll('#sidebar .nav-item').forEach(function(link) {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768 && link.getAttribute('href') !== '#') {
                    closeSidebar();
                }
            });
        });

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
            if (!window.studentEvaluation?.beforeLogout()) {
                document.getElementById('logout-form').requestSubmit();
            }
        }
        document.addEventListener('keydown', function(event) {
            const modal = document.getElementById('logoutModal');
            if (modal.style.display !== 'flex') return;
            if (event.key === 'Escape') {
                event.preventDefault();
                hideLogoutModal();
            }
            if (event.key === 'Tab') {
                const buttons = [...modal.querySelectorAll('button')];
                const first = buttons[0], last = buttons[buttons.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault(); last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault(); first.focus();
                }
            }
        });
    </script>

    <div id="logoutModal" class="modal-overlay student-logout-overlay" style="display: none;">
        <section class="student-logout-dialog" role="dialog" aria-modal="true" aria-labelledby="studentLogoutTitle" aria-describedby="studentLogoutDescription">
            <div class="student-logout-symbol" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 4H4v16h6M9 12h11m-4-4 4 4-4 4" /></svg></div>
            <h2 id="studentLogoutTitle">Log out of VeriFaceX?</h2>
            <p id="studentLogoutDescription">You?ll need to sign in again to access your student portal.</p>
            <div class="student-logout-actions">
                <button type="button" id="cancelStudentLogout" class="btn btn-secondary" onclick="hideLogoutModal()">Cancel</button>
                <button type="button" class="btn btn-danger" onclick="confirmLogout()">Log out</button>
            </div>
        </section>
    </div>
    <style>
        #logoutModal { z-index: 1400; padding: 20px; backdrop-filter: blur(3px); }
        #logoutModal .student-logout-dialog { width: min(100%, 400px); max-height: calc(100dvh - 40px); overflow-y: auto; padding: 28px; border: 1px solid var(--vx-border); border-radius: 18px; background: var(--vx-surface); color: var(--vx-text); box-shadow: 0 24px 70px rgba(0,0,0,.22); text-align: center; }
        #logoutModal .student-logout-symbol { display: grid; place-items: center; width: 52px; height: 52px; margin: 0 auto 18px; border-radius: 16px; background: var(--vx-danger-soft, #fee2e2); color: var(--vx-danger-strong); font-size: 1.55rem; }
        #studentLogoutTitle { margin: 0; font-size: 1.2rem; line-height: 1.35; font-weight: 700; letter-spacing: -.02em; }
        #studentLogoutDescription { margin: 10px 0 24px; color: var(--vx-text-muted); font-size: .88rem; line-height: 1.6; }
        #logoutModal .student-logout-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        #logoutModal .student-logout-actions .btn { min-height: 42px; justify-content: center; font-size: .84rem !important; }
        #logoutModal .btn:focus-visible { outline: 3px solid var(--vx-brand); outline-offset: 3px; }
        @media(max-width: 480px) { #logoutModal .student-logout-dialog { padding: 24px 20px; } }
</style>
    <style>
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .alert-success { background: #d1fae5; color: #065f46; }
        .alert-danger { background: #fee2e2; color: #991b1b; }

        .modal-overlay {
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
        .modal-overlay.show { display: flex; }
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 100%;
            max-width: 380px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            padding: 30px;
            text-align: center;
        }
        .modal-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }
        .modal-icon i {
            font-size: 1.75rem;
            color: #dc2626;
        }
        .modal-header {
            padding: 0;
            border: none;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .modal-header h3 { margin: 0; color: #1e293b; font-size: 1.35rem; font-weight: 600; }
        .modal-body { padding: 10px 0; color: #64748b; }
        .modal-body p { margin: 0; font-size: 1.05rem; }
        .modal-footer {
            padding: 20px 0 0;
            border: none;
            display: flex;
            justify-content: center;
            gap: 12px;
        }
        .btn { padding: 10px 24px; border-radius: 8px; font-weight: 500; cursor: pointer; border: none; transition: all 0.2s; }
        .btn-secondary { background: #f1f5f9; color: #475569; }
        .btn-secondary:hover { background: #e2e8f0; }
        .btn-danger { background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%); color: white; }
         .btn-danger:hover { background: linear-gradient(135deg, #b91c1c 0%, #991b1b 100%); }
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
    @yield('extra-scripts')
    @unless(request()->routeIs('activity.*', 'student.camera-evaluation.*')) @include('student.partials.evaluation-modal') @endunless
    @include('student.partials.notifications')
 @include('layouts.partials.session-history-guard')
</body>
</html>
