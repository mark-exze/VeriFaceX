<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.brand-icons')
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'VeriFaceX') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    @stack('styles')
    <style>
        body { margin: 0; padding: 0; display: flex; flex-direction: column; min-height: 100vh; background: var(--bg-color); font-family: 'Poppins', sans-serif; letter-spacing: 0.3px; }

        /* Guest Layout / Landing Navbar */
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem 3rem;
            background: transparent;
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            z-index: 100;
            transition: all 0.3s ease;
        }
        .navbar.scrolled {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            padding: 1rem 3rem;
            box-shadow: 0 4px 20px rgba(0,0,0,0.05);
        }

        /* App Layout Container */
        .app-container { display: flex; height: 100vh; overflow: hidden; }

        /* Dark Sidebar */
        .sidebar-dark { width: 260px; background: #111827; display: flex; flex-direction: column; color: #9ca3af; flex-shrink: 0; border-right: 1px solid rgba(255,255,255,0.05); }
        .sidebar-brand { padding: 1.5rem; border-bottom: 1px solid rgba(255,255,255,0.05); display: flex; align-items: center; gap: 0.75rem; }
        .sidebar-brand img { height: 35px; width: auto; }
        .sidebar-brand span { color: white; font-weight: 800; font-size: 1.25rem; letter-spacing: -0.5px;}

        .sidebar-user { padding: 1.5rem; border-bottom: 1px solid rgba(255,255,255,0.05); }
        .user-name { color: white; font-weight: 600; font-size: 0.95rem; margin-bottom: 0.25rem; }
        .user-role { font-size: 0.8rem; color: #6b7280; }

        .sidebar-nav { flex: 1; overflow-y: auto; padding: 1.5rem 1rem; display: flex; flex-direction: column; gap: 0.25rem; }
        .nav-item { display: flex; align-items: center; padding: 0.8rem 1rem; color: #9ca3af; text-decoration: none; border-radius: 8px; font-weight: 500; font-size: 0.95rem; transition: background 0.2s, color 0.2s; border: 1px solid transparent; }
        .nav-item:hover { color: white; background: rgba(255,255,255,0.05); }
        .nav-item.active { background: rgba(0, 99, 65, 0.2); color: white; border: 1px solid var(--primary-color); }
        .nav-item svg { margin-right: 0.75rem; width: 18px; height: 18px; opacity: 0.7; }
        .nav-item.active svg { opacity: 1; color: var(--primary-color); }

        .sidebar-footer { padding: 1.5rem; border-top: 1px solid rgba(255,255,255,0.05); }
        .logout-btn { background: none; border: none; color: #f87171; font-weight: 500; font-size: 0.95rem; cursor: pointer; display: flex; align-items: center; padding: 0; transition: color 0.2s; width: 100%; text-align: left;}
        .logout-btn:hover { color: #fca5a5; }
        .logout-btn svg { margin-right: 0.75rem; width: 18px; height: 18px; }

        /* Main Area */
        .content-area { flex: 1; display: flex; flex-direction: column; height: 100vh; overflow-y: auto; background: var(--bg-color); }

        .top-header { background: #ffffff; padding: 1rem 2rem; border-bottom: 1px solid rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; position: sticky; top: 0; z-index: 10; }
        .header-title { font-weight: 700; font-size: 1.1rem; color: #111827; }
        .header-meta { display: flex; align-items: center; gap: 1rem; color: #6b7280; font-size: 0.9rem; }
        .user-avatar { width: 32px; height: 32px; background: var(--primary-color); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; }

        .main-content { padding: 2rem; max-width: 1200px; margin: 0 auto; width: 100%; }
        .landing-mode { min-height: calc(100vh - 80px); }
    </style>
</head>
<body>

    @if(request()->path() === '/')
        <!-- Landing Page Nav -->
        <nav class="navbar">
            <div class="nav-brand">
                <a href="/" style="display: flex; align-items: center; text-decoration: none;">
                    <img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo" width="36" height="36" style="margin-right:8px">
                    <span style="color: white; font-weight: 800; font-size: 1.35rem; letter-spacing: -0.5px;" id="nav-brand-text">VeriFaceX</span>
                </a>
            </div>
            <div class="nav-links" style="display:flex; align-items:center;">
                @auth
                    @php
                        $role = auth()->user()->role_id;
                        $route = match($role) {
                            1 => 'admin.dashboard',
                            2 => 'instructor.dashboard',
                            3 => 'student.dashboard',
                            default => '/'
                        };
                    @endphp
                    <a href="{{ route($route) }}" class="btn-primary" style="padding: 0.65rem 1.25rem; font-size: 0.95rem; border-radius: 8px;">Dashboard</a>
                @else
                    <a href="{{ route('login') }}" style="color: rgba(255,255,255,0.9); font-weight: 500; font-size: 0.95rem; text-decoration: none;" id="nav-signin-text">Sign In</a>
                    <a href="{{ route('login') }}" class="btn-primary" style="padding: 0.65rem 1.25rem; font-size: 0.95rem; margin-left: 1.5rem; border-radius: 8px;">Get Started</a>
                @endauth
            </div>
        </nav>
        <main class="main-content landing-mode">
            @yield('content')
        </main>
    @else
        <!-- Dashboard Layout -->
        <div class="app-container">
            @auth
            <aside class="sidebar-dark">
                <div class="sidebar-brand">
                    <img src="{{ asset('images/verifacex-official.png') }}" alt="VeriFaceX logo" width="36" height="36">
                    <span>VeriFaceX</span>
                </div>
                <div class="sidebar-user">
                    <div class="user-name">{{ auth()->user()->profile->full_name ?? 'User' }}</div>
                    <div class="user-role">{{ ucfirst(auth()->user()->role->role_name ?? 'Guest') }}</div>
                </div>
                <div class="sidebar-nav">
                    @if(auth()->user()->role->role_name === 'admin')
                        <a href="javascript:void(0)" onclick="switchAdminTab('dashboard', this)" id="nav-dashboard" class="nav-item active">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10-10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            Dashboard
                        </a>
                        <a href="javascript:void(0)" onclick="switchAdminTab('monitor', this)" id="nav-monitor" class="nav-item">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            Live Monitor
                        </a>
                        <a href="#" class="nav-item">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            Room Occupancy
                        </a>
                        <a href="#" class="nav-item">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                            Analytics
                        </a>
                        <a href="#" class="nav-item">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            Manage Users
                        </a>
                        <a href="#" class="nav-item">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            Courses
                        </a>
                    @elseif(auth()->user()->role->role_name === 'instructor')
                        <!-- Instructor links styled identically without icons for brevity -->
                        <a href="{{ route('instructor.dashboard') }}" class="nav-item {{ request()->routeIs('instructor.dashboard') ? 'active' : '' }}">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10-10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            Instructor Dash
                        </a>
                        <a href="#" class="nav-item">My Classes</a>
                        <a href="#" class="nav-item">Attendance Records</a>
                        <a href="#" class="nav-item">Occupancy Logs</a>
                        <a href="#" class="nav-item">Student Roster</a>
                    @else
                        <!-- Student links styled identically -->
                        <a href="{{ route('student.dashboard') }}" class="nav-item {{ request()->routeIs('student.dashboard') ? 'active' : '' }}">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zm10-10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zm0 10a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
                            My Profile
                        </a>
                        <a href="#" class="nav-item">My Schedule</a>
                        <a href="#" class="nav-item">My Attendance</a>
                        <a href="#" class="nav-item">Account Settings</a>
                    @endif
                </div>
                <div class="sidebar-footer">
                    <form id="logout-form" method="POST" action="{{ route('logout') }}" style="display:none;">
                        @csrf
                    </form>
                    <button type="button" class="logout-btn" onclick="document.getElementById('logout-form').submit()">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        Sign Out
                    </button>
                </div>
            </aside>
            @endauth

            <div class="content-area">
                <header class="top-header">
                    <div class="header-title" id="global-header-title">System Dashboard</div>
                    @auth
                    <div class="header-meta">
                        <div>{{ now()->format('l, F j, Y') }}</div>
                        <div class="user-avatar">
                            {{ substr(auth()->user()->name ?? 'A', 0, 1) }}
                        </div>
                    </div>
                    @endauth
                </header>

                <main class="main-content">
                    @yield('content')
                </main>
            </div>
        </div>
    @endif

    <script>
        function switchAdminTab(tab, el) {
            document.querySelectorAll('.nav-item').forEach(e => e.classList.remove('active'));
            if(el) el.classList.add('active');

            if(tab === 'dashboard') {
                document.getElementById('view-monitor').style.display = 'none';
                document.getElementById('view-dashboard').style.display = 'block';
                document.getElementById('global-header-title').innerText = 'System Dashboard';
                window.dispatchEvent(new Event('resize'));
            } else {
                document.getElementById('view-dashboard').style.display = 'none';
                document.getElementById('view-monitor').style.display = 'block';
                document.getElementById('global-header-title').innerText = 'Unified Live Monitor';
            }
        }
    </script>
    @stack('scripts')
    <script>
        // Navbar Scroll Effect for Landing Page
        const navbar = document.querySelector('.navbar');
        const brandText = document.getElementById('nav-brand-text');
        const signInText = document.getElementById('nav-signin-text');

        if (navbar && (brandText || signInText)) {
            window.addEventListener('scroll', () => {
                if (window.scrollY > 50) {
                    navbar.classList.add('scrolled');
                    if(brandText) brandText.style.color = '#111827';
                    if(signInText) signInText.style.color = '#6b7280';
                } else {
                    navbar.classList.remove('scrolled');
                    if(brandText) brandText.style.color = 'white';
                    if(signInText) signInText.style.color = 'rgba(255,255,255,0.9)';
                }
            });
        }
    </script>
</body>
</html>
