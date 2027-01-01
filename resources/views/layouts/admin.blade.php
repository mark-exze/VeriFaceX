@php
    $monitoringWorkspace = request()->routeIs('admin.operations', 'admin.password-change-approvals.*', 'admin.face-enrollment*', 'admin.face-reenrollment-requests*', 'admin.live-monitoring*', 'admin.attendance-logs*', 'admin.verification-activity*', 'admin.occupancy-logs*', 'admin.operational-attention*');
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    @include('layouts.partials.brand-icons')
    @include('layouts.partials.theme-init')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('page-title', 'VeriFaceX - Admin')</title>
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
        .nav-section { padding: 16px 20px 5px; color: #64748b; font-size: .68rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .nav-item { display: block; padding: 12px 20px; color: #94a3b8; text-decoration: none; transition: 0.2s; }
        .nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-item i { margin-right: 10px; width: 20px; }

        .main-content { flex: 1; margin-left: 260px; display: flex; flex-direction: column; }

        .top-bar {
            background: linear-gradient(90deg, #f3faf7 0%, #ffffff 58%, #f6faf8 100%);
            padding: 11px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #dbe8e1;
            box-shadow: 0 4px 18px rgba(15, 61, 46, 0.045);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .menu-toggle { display: none; background: none; border: none; font-size: 1.5rem; cursor: pointer; }

        .topbar-context { align-items: center; display: flex; gap: 11px; min-width: 0; }
        .topbar-context-icon { align-items: center; background: #e4f5ed; border: 1px solid #cce9dc; border-radius: 10px; color: #087857; display: flex; flex: 0 0 38px; font-size: 1.05rem; height: 38px; justify-content: center; }
        .topbar-context-copy { display: grid; gap: 2px; min-width: 0; }
        .topbar-context-copy span { color: #718078; font-size: .67rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .topbar-context-copy strong { color: #203a31; font-size: .94rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .header-right { display: flex; align-items: center; gap: 12px; }
        .clock { align-items: center; background: rgba(255,255,255,.8); border: 1px solid #dbe8e1; border-radius: 10px; color: #5e7269; display: inline-flex; font-size: .78rem; gap: 7px; min-width: 0; padding: 8px 11px; white-space: nowrap; }
        .notification-btn { position: relative; background: none; border: none; font-size: 1.25rem; cursor: pointer; color: #64748b; }
        .notification-badge { display: none; }

        .profile-dropdown { position: relative; z-index: 1001; }
        .profile-btn { align-items: center; background: #fff; border: 1px solid #dbe8e1; border-radius: 12px; cursor: pointer; display: flex; gap: 9px; padding: 5px 9px 5px 6px; }
        .profile-btn:hover { background: #f7fbf9; border-color: #bcd9ca; }
        .profile-avatar { width: 34px; height: 34px; background: linear-gradient(145deg,#006341,#0a8a62); border-radius: 10px; display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 0.75rem; }
        .profile-copy { display: grid; gap: 1px; text-align: left; }
        .profile-copy strong { color: #263c34; font-size: .84rem; }
        .profile-copy small { color: #7b8c84; font-size: .67rem; }

        .dropdown-menu { position: absolute; top: 100%; right: 0; background: white; border: 1px solid #e2e8f0; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); display: none; min-width: 150px; z-index: 1000; }
        .dropdown-menu.show { display: block; }
        .dropdown-item { display: block; padding: 10px 15px; color: #334155; text-decoration: none; }
        .dropdown-item:hover { background: #f1f5f9; }

        .page-content { padding: 0; flex: 1; }
        .admin-back-navigation { margin-bottom: 16px; }
        .admin-back-link { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; max-width: 100%; text-decoration: none; }
        .admin-back-link i { flex: 0 0 auto; }
        .admin-back-link span { overflow-wrap: anywhere; }
        .admin-back-link:focus-visible { outline: 3px solid #087857; outline-offset: 3px; }
        @media print { .admin-back-navigation { display: none; } }

        .card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
        .card-title { font-size: 1rem; color: #334155; font-weight: 600; }

        .charts-row { display: grid; grid-template-columns: 3fr 2fr; gap: 20px; margin-bottom: 30px; }
        .left-panel, .right-panel { display: flex; flex-direction: column; gap: 20px; }
        .chart-container { height: 500px; position: relative; }
        .chart-container-sm { height: 200px; position: relative; }
        .charts-split { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .half-card { padding: 15px; }

        .bottom-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }

        .course-select { padding: 6px 12px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.875rem; }

        .status-badge { padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; }
        .status-badge.resolved { background: #dcfce7; color: #16a34a; }
        .status-badge.unresolved { background: #fee2e2; color: #dc2626; }

        .kpi-grid { display: grid; grid-template-columns: repeat(6, 1fr); gap: 20px; margin-bottom: 30px; }
        .kpi-card { background: white; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .kpi-icon { width: 48px; height: 48px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 15px; }
        .kpi-icon.students { background: #dbeafe; color: #2563eb; }
        .kpi-icon.faculty { background: #dcfce7; color: #16a34a; }
        .kpi-icon.courses { background: #fef3c7; color: #d97706; }
        .kpi-icon.alerts { background: #fee2e2; color: #dc2626; }
        .kpi-icon.attendance { background: #e0e7ff; color: #4f46e5; }
        .kpi-icon.occupancy { background: #f3e8ff; color: #9333ea; }
        .kpi-value { font-size: 1.75rem; font-weight: 700; color: #1e293b; }
        .kpi-label { color: #64748b; font-size: 0.875rem; margin-top: 5px; }

        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        th { background: #f8fafc; font-weight: 600; color: #334155; font-size: 0.875rem; }
        td { color: #475569; font-size: 0.875rem; }
        tr:hover { background: #f8fafc; }

        .btn { padding: 8px 16px; border-radius: 6px; border: none; cursor: pointer; font-size: 0.875rem; font-weight: 500; }
        .btn-primary { background: #006341; color: white; }
        .btn-primary:hover { background: #005233; }
        .btn-secondary { background: #64748b; color: white; }
        .btn-danger { background: #ef4444; color: white; }
        .btn-sm { padding: 6px 12px; font-size: 0.8rem; }

        .form-group { margin-bottom: 15px; }
        .form-label { display: block; margin-bottom: 5px; color: #334155; font-weight: 500; font-size: 0.875rem; }
        .form-input { width: 100%; padding: 10px; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.875rem; }
        .form-input:focus { outline: none; border-color: #006341; }

        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; }
        .modal.show { display: flex; align-items: center; justify-content: center; }
        .modal-content { background: white; border-radius: 12px; padding: 25px; width: 90%; max-width: 500px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-title { font-size: 1.25rem; font-weight: 600; }
        .modal-close { background: none; border: none; font-size: 1.5rem; cursor: pointer; }

        .alert { padding: 12px 15px; border-radius: 6px; margin-bottom: 15px; }
        .alert-success { background: #dcfce7; color: #16a34a; }
        .alert-error { background: #fee2e2; color: #dc2626; }

        .filter-bar { display: flex; gap: 15px; flex-wrap: wrap; margin-bottom: 20px; }
        .filter-bar .form-input { width: auto; min-width: 150px; }

        .footer { background: white; padding: 15px 30px; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 0.8rem; color: #64748b; }
        .footer-links { display: flex; gap: 20px; }
        .footer-links a { color: #64748b; text-decoration: none; }

        @media (max-width: 1199px) {
        .charts-row { grid-template-columns: 1fr; }
        .charts-split { grid-template-columns: 1fr; }
        .bottom-row { grid-template-columns: 1fr; }
    }

    @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: 0.3s; }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; }
            .menu-toggle { display: block; }
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .top-bar { padding-inline: 16px; }
            .topbar-context-icon, .topbar-context-copy span, .clock { display: none; }
            .profile-copy small { display: none; }
        }
        .top-bar .header-right { gap: 2px !important; }
        .topbar-context[data-sidebar-opener] { border: 0; padding: 0; background: transparent; text-align: start; cursor: pointer; }
        .top-bar .topbar-context-icon { display: grid; place-items: center; }
        .top-bar :is(.theme-toggle, #studentNotificationBell, .profile-shortcut) { border: 0 !important; background: transparent !important; }
        .top-bar :is(.theme-toggle, #studentNotificationBell) { flex: 0 0 36px; width: 36px; height: 36px; padding: 0; }
        .top-bar :is(.theme-toggle, #studentNotificationBell) svg { width: 18px; height: 18px; }
        .top-bar .profile-shortcut { min-height: 36px; padding: 2px !important; list-style: none; }
        .top-bar .profile-shortcut::-webkit-details-marker { display: none; }
        .top-bar .profile-avatar { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50% !important; font-size: .85rem; }
        .top-bar .clock { margin-inline: 8px; }
        .admin-account-menu { position: relative; }
        .admin-account-menu nav { position: absolute; inset: 100% 0 auto auto; z-index: 120; padding: 6px; border: 1px solid var(--vx-border); border-radius: 12px; background: var(--vx-surface); box-shadow: var(--vx-shadow-sm); }
    </style>
    <style>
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
            border-radius: 12px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        .modal-header {
            padding: 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-header h3 { margin: 0; color: #1e293b; }
        .modal-body { padding: 20px; color: #64748b; }
        .modal-footer {
            padding: 20px;
            border-top: 1px solid #f1f5f9;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
    </style>
    @yield('extra-styles')
    @vite(['resources/css/design-system.css', 'resources/js/auto-search.js'])
    @vite(['resources/css/password-fields.css', 'resources/js/password-fields.js'])
    @vite('resources/css/portal-density.css')
    @vite('resources/css/themes.css')
</head>
<body class="portal-ui">
    <div class="layout">
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="logo"><img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo" style="width: 32px; height: 32px; margin-right: 8px; vertical-align: middle;">Veri<span>FaceX</span></div>
                <div style="color:#94a3b8;font-size:.78rem;margin-top:6px;">Super Administrator Portal</div>
            </div>
            <nav class="nav-menu">
                <a href="{{ route('admin.dashboard') }}" class="nav-item {{ request()->is('admin/dashboard*') ? 'active' : '' }}">
                    <i class="ri-dashboard-line"></i> Dashboard
                </a>
                <div class="nav-section">Management</div>
                <a href="{{ route('admin.users') }}" class="nav-item {{ request()->is('admin/users*', 'admin/students*', 'admin/faculty*') ? 'active' : '' }}"><i class="ri-group-line"></i> Users</a>
                <a href="{{ route('admin.academics') }}" class="nav-item {{ request()->is('admin/teaching*') || request()->is('admin/academics*') || request()->is('admin/courses*') || request()->is('admin/rooms*') || request()->is('admin/course-offerings*') || request()->is('admin/enrollments*') || request()->is('admin/schedules*') ? 'active' : '' }}"><i class="ri-graduation-cap-line"></i> Academics</a>
                <a href="{{ route('admin.operations') }}" class="nav-item {{ $monitoringWorkspace ? 'active' : '' }}"><i class="ri-radar-line"></i> Monitoring &amp; Records</a>
                <div class="nav-section">Reporting</div>
                <a href="{{ route('admin.reports') }}" class="nav-item {{ request()->is('admin/reports*') ? 'active' : '' }}">
                    <i class="ri-file-chart-line"></i> Reports
                </a>
                <a href="{{ route('admin.data.index') }}" class="nav-item {{ request()->routeIs('admin.data.*') ? 'active' : '' }}"><i class="ri-archive-line"></i> Records & Archive</a>
                @if(config('learning.enabled'))
                <a href="{{ route('admin.activities.index') }}" class="nav-item {{ request()->routeIs('admin.activities.*') ? 'active' : '' }}"><i class="ri-puzzle-line"></i> Activities</a>
                @endif
                <a href="{{ route('admin.evaluations.index') }}" class="nav-item {{ request()->routeIs('admin.evaluations.*') ? 'active' : '' }}"><i class="ri-survey-line"></i> Evaluation Results</a>
                @if(config('learning.enabled'))
                <a href="{{ route('admin.camera-evaluation.results') }}" class="nav-item {{ request()->routeIs('admin.camera-evaluation.*') ? 'active' : '' }}"><i class="ri-camera-line"></i> Camera Activity Results</a>
                @endif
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
                <button type="button" class="topbar-context" data-sidebar-opener aria-controls="sidebar" aria-expanded="false" aria-label="Open navigation">
                    <span class="topbar-context-icon"><i class="@yield('header-icon', 'ri-layout-grid-line')"></i></span>
                    <span class="topbar-context-copy"><span>@yield('header-section', 'Administrator Portal')</span><strong>@yield('header-page', 'Dashboard')</strong></span>
                </button>
                <div class="header-right">
                    @include('layouts.partials.theme-toggle')
                    <button type="button" id="studentNotificationBell" class="student-notification-bell" aria-label="Notifications" aria-controls="studentNotificationDrawer" aria-expanded="false">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        <span id="studentNotificationCount" hidden>0</span>
                    </button>
                    <span class="clock"><i class="ri-time-line" aria-hidden="true"></i><span id="clock">Loading...</span></span>
                    <details class="admin-account-menu" data-account-menu>
                        <summary class="profile-btn profile-shortcut" aria-label="Super Administrator account menu">
                            <span class="profile-avatar" aria-hidden="true">SA</span>
                        </summary>
                        <nav aria-label="Account shortcuts">
                            <button type="button" class="btn btn-secondary" onclick="this.closest('details').open = false; showLogoutModal()"><i class="ri-logout-box-line" aria-hidden="true"></i> Logout</button>
                        </nav>
                    </details>
                    @include('layouts.partials.account-menu-control')
                </div>
            </header>

            <div class="page-content {{ $monitoringWorkspace ? 'monitoring-workspace' : '' }}">
                @include('admin.partials.back-navigation')
                @if(session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if(session('error'))
                <div class="alert alert-error">{{ session('error') }}</div>
                @endif
                @if($errors->any())
                <div class="alert alert-error" role="alert"><strong>Please correct the following:</strong><ul style="margin:8px 0 0 20px;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif

                @yield('content')
            </div>

<x-system-footer />
        </main>
    </div>

    @include('layouts.partials.sidebar-control')
    <script>
        (() => {
            const renewSession = async () => {
                try {
                    const response = await fetch(@js(route('admin.session.heartbeat')), {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    });
                    if (response.redirected || [401, 419].includes(response.status)) {
                        window.location.replace(@js(route('login')));
                    }
                } catch {
                    // Retry after a temporary network interruption.
                }
            };

            window.setInterval(renewSession, 15000);
            window.addEventListener('online', renewSession);
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) renewSession();
            });
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) renewSession();
            });
        })();
    </script>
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

        function closeFloatingActionMenu(menu) {
            const panel = menu.querySelector('.action-menu-panel[popover]');
            if (panel?.matches(':popover-open')) {
                panel.hidePopover();
            }
        }

        function openFloatingActionMenu(menu) {
            const summary = menu.querySelector('summary');
            const panel = menu.querySelector('.action-menu-panel[popover]');
            if (!summary || !panel || typeof panel.showPopover !== 'function') {
                return;
            }

            panel.style.visibility = 'hidden';
            if (!panel.matches(':popover-open')) {
                panel.showPopover();
            }

            const triggerRect = summary.getBoundingClientRect();
            const panelRect = panel.getBoundingClientRect();
            const left = Math.min(window.innerWidth - panelRect.width - 12, Math.max(12, triggerRect.right - panelRect.width));
            const top = Math.max(12, triggerRect.top - panelRect.height - 8);
            panel.style.setProperty('right', 'auto', 'important');
            panel.style.setProperty('bottom', 'auto', 'important');
            panel.style.setProperty('left', `${left}px`, 'important');
            panel.style.setProperty('top', `${top}px`, 'important');
            panel.style.visibility = 'visible';
        }

        let pendingAdminConfirmation = null;
        let adminConfirmationReturnFocus = null;

        function closeAdminConfirmation() {
            const modal = document.getElementById('adminConfirmModal');
            modal.style.display = 'none';
            document.body.classList.remove('dialog-open');
            pendingAdminConfirmation = null;
            adminConfirmationReturnFocus?.focus();
            adminConfirmationReturnFocus = null;
        }

        function openAdminConfirmation(trigger) {
            const modal = document.getElementById('adminConfirmModal');
            const dialog = modal.querySelector('.admin-confirm-dialog');
            const icon = document.getElementById('adminConfirmIcon');
            const confirmButton = document.getElementById('adminConfirmAccept');
            const cancelButton = document.getElementById('adminConfirmCancel');
            const isNotice = trigger.hasAttribute('data-app-notice');

            pendingAdminConfirmation = isNotice ? null : (trigger.closest('form') ?? trigger.getAttribute('href'));
            adminConfirmationReturnFocus = trigger;
            dialog.dataset.tone = trigger.dataset.confirmTone || 'warning';
            document.getElementById('adminConfirmKicker').textContent = trigger.dataset.confirmKicker || 'Confirm action';
            document.getElementById('adminConfirmTitle').textContent = trigger.dataset.confirmTitle || 'Continue?';
            document.getElementById('adminConfirmMessage').textContent = trigger.dataset.confirmMessage || 'Please confirm that you want to continue.';
            cancelButton.textContent = trigger.dataset.confirmCancel || 'Cancel';
            cancelButton.hidden = isNotice;
            modal.querySelector('.admin-confirm-actions').classList.toggle('notice-only', isNotice);
            confirmButton.innerHTML = `<i class="${trigger.dataset.confirmIcon || 'ri-check-line'}"></i> ${trigger.dataset.confirmLabel || 'Confirm'}`;
            icon.className = trigger.dataset.confirmIcon || 'ri-check-line';
            modal.style.display = 'flex';
            document.body.classList.add('dialog-open');
            confirmButton.focus();
        }

        document.addEventListener('click', function (event) {
            const trigger = event.target.closest('[data-app-confirm], [data-app-notice]');
            if (trigger) {
                event.preventDefault();
                openAdminConfirmation(trigger);
                return;
            }


        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                document.querySelectorAll('details.action-menu[open]').forEach(function (menu) {
                    menu.removeAttribute('open');
                });
            }
            if (event.key === 'Escape' && document.getElementById('adminConfirmModal').style.display === 'flex') {
                closeAdminConfirmation();
            }
        });

        document.addEventListener('click', function (event) {
            const panel = event.target.closest('.action-menu-panel[popover]');
            if (panel) {
                window.setTimeout(function () {
                    panel.closest('details.action-menu')?.removeAttribute('open');
                }, 0);
            }
        });

        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('details.action-menu').forEach(function (menu) {
                menu.addEventListener('toggle', function () {
                    if (menu.open) {
                        document.querySelectorAll('details.action-menu[open]').forEach(function (other) {
                            if (other !== menu) {
                                other.removeAttribute('open');
                            }
                        });
                        openFloatingActionMenu(menu);
                    } else {
                        closeFloatingActionMenu(menu);
                    }
                });
            });

            document.getElementById('adminConfirmCancel').addEventListener('click', closeAdminConfirmation);
            document.getElementById('adminConfirmAccept').addEventListener('click', function () {
                const action = pendingAdminConfirmation;
                closeAdminConfirmation();

                if (action instanceof HTMLFormElement) {
                    action.requestSubmit();
                } else if (typeof action === 'string') {
                    window.location.assign(action);
                }
            });
        });

        window.addEventListener('resize', function () {
            document.querySelectorAll('details.action-menu[open]').forEach(function (menu) {
                openFloatingActionMenu(menu);
            });
        });

        window.addEventListener('scroll', function () {
            document.querySelectorAll('details.action-menu[open]').forEach(function (menu) {
                menu.removeAttribute('open');
            });
        }, true);

    </script>

     @yield('extra-scripts')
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
     @include('layouts.partials.portal-logout')

    <div id="adminConfirmModal" class="modal-overlay admin-confirm-overlay" style="display: none;" role="alertdialog" aria-modal="true" aria-labelledby="adminConfirmTitle" aria-describedby="adminConfirmMessage">
        <div class="admin-confirm-dialog" data-tone="warning">
            <div class="admin-confirm-icon" aria-hidden="true"><i id="adminConfirmIcon" class="ri-check-line"></i></div>
            <span id="adminConfirmKicker" class="admin-confirm-kicker">Confirm action</span>
            <h3 id="adminConfirmTitle">Continue?</h3>
            <p id="adminConfirmMessage">Please confirm that you want to continue.</p>
            <div class="admin-confirm-actions">
                <button id="adminConfirmCancel" class="btn btn-secondary" type="button">Cancel</button>
                <button id="adminConfirmAccept" class="btn admin-confirm-accept" type="button"><i class="ri-check-line"></i> Confirm</button>
            </div>
        </div>
    </div>

    <style>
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
        .modal-header h3 { margin: 0; color: #1e293b; font-size: 1.25rem; font-weight: 600; }
        .modal-body { padding: 10px 0; color: #64748b; }
        .modal-body p { margin: 0; font-size: 0.95rem; }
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
        body.dialog-open { overflow: hidden; }
        .admin-confirm-overlay { padding: 20px; backdrop-filter: blur(5px); background: rgba(8, 30, 23, 0.58); }
        .admin-confirm-dialog { background: #fff; border: 1px solid #dbe7e1; border-radius: 20px; box-shadow: 0 24px 70px rgba(5, 35, 26, .24); max-width: 460px; padding: 30px; text-align: center; width: 100%; }
        .admin-confirm-icon { align-items: center; background: #fff4e5; border: 1px solid #fed7aa; border-radius: 50%; color: #c2410c; display: flex; font-size: 1.5rem; height: 58px; justify-content: center; margin: 0 auto 14px; width: 58px; }
        .admin-confirm-kicker { color: #087857; display: block; font-size: .72rem; font-weight: 800; letter-spacing: .12em; margin-bottom: 6px; text-transform: uppercase; }
        .admin-confirm-dialog h3 { color: #17251f; font-size: 1.35rem; margin: 0 0 8px; }
        .admin-confirm-dialog p { color: #64748b; line-height: 1.6; margin: 0 auto; max-width: 390px; }
        .admin-confirm-actions { display: grid; gap: 10px; grid-template-columns: 1fr 1fr; margin-top: 24px; }
        .admin-confirm-actions.notice-only { grid-template-columns: 1fr; }
        .admin-confirm-actions .btn { align-items: center; display: inline-flex; justify-content: center; min-height: 44px; }
        .admin-confirm-accept { background: #d97706; color: #fff; }
        .admin-confirm-accept:hover { background: #b45309; }
        .admin-confirm-dialog[data-tone="danger"] .admin-confirm-icon { background: #fee4e2; border-color: #fecdca; color: #d92d20; }
        .admin-confirm-dialog[data-tone="danger"] .admin-confirm-accept { background: #d92d20; }
        .admin-confirm-dialog[data-tone="danger"] .admin-confirm-accept:hover { background: #b42318; }
        .admin-confirm-dialog[data-tone="success"] .admin-confirm-icon { background: #e8f7f0; border-color: #b9e5d1; color: #087857; }
        .admin-confirm-dialog[data-tone="success"] .admin-confirm-accept { background: #087857; }
        .admin-confirm-dialog[data-tone="success"] .admin-confirm-accept:hover { background: #066548; }
        @media (max-width: 520px) { .admin-confirm-dialog { padding: 24px 20px; } .admin-confirm-actions { grid-template-columns: 1fr; } }
         }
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
 @include('layouts.partials.chart-type-controls')
@include('student.partials.notifications')
@include('layouts.partials.destructive-action-dialog')
@include('layouts.partials.session-history-guard')
</body>
</html>
