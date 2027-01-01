    @php
        [$backRoute, $backLabel] = match (true) {
            request()->routeIs('student.face-enrollment.*') => ['student.profile', 'My Profile'],
            default => ['student.dashboard', 'Dashboard'],
        };
    @endphp
<div class="admin-navigation-row">
    <nav class="admin-breadcrumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="{{ route('student.dashboard') }}">Home</a></li>
            @if($backRoute !== 'student.dashboard')
                <li><span aria-hidden="true">&gt;</span><a href="{{ route($backRoute) }}">{{ $backLabel }}</a></li>
            @endif
            <li><span aria-hidden="true">&gt;</span><span aria-current="page">@yield('header-page', 'Dashboard')</span></li>
        </ol>
    </nav>
    @unless(request()->routeIs('student.dashboard'))
    <nav class="admin-back-navigation {{ str_ends_with($backRoute, '.dashboard') ? 'dashboard-return' : '' }}" aria-label="Back navigation">
        <a class="btn btn-secondary admin-back-link" href="{{ route($backRoute) }}">
            <i class="ri-arrow-left-line" aria-hidden="true"></i>
            <span>Back to {{ $backLabel }}</span>
        </a>
    </nav>
    @endunless
</div>