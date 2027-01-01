@if(request()->routeIs('admin.academics','admin.courses*','admin.rooms*','admin.course-offerings*','admin.schedules*','admin.enrollments*','admin.teaching.courses*','admin.teaching.class-roster*','admin.teaching.enrollment*'))
@include('admin.partials.academic-breadcrumbs')
@elseif($monitoringWorkspace ?? false)
<div class="admin-navigation-row"><nav class="admin-breadcrumbs" aria-label="Breadcrumb"><ol>
<li><a href="{{ route('admin.dashboard') }}">Home</a></li>
<li><span aria-hidden="true">&gt;</span>@if(request()->routeIs('admin.operations'))<span aria-current="page">Monitoring &amp; Records</span>@else<a href="{{ route('admin.operations') }}">Monitoring &amp; Records</a>@endif</li>
@unless(request()->routeIs('admin.operations'))<li><span aria-hidden="true">&gt;</span><span aria-current="page">@yield('header-page')</span></li>@endunless
</ol></nav></div>
@else
    @php
        [$backRoute, $backLabel] = match (true) {
            request()->routeIs('admin.students.barcode') => ['admin.students', 'Students'],
            request()->routeIs('admin.live-monitoring.show') => ['admin.live-monitoring.index', 'Live Monitoring'],
            request()->routeIs('admin.students*', 'admin.faculty*') => ['admin.users', 'Users'],
            request()->routeIs('admin.courses*', 'admin.rooms*', 'admin.course-offerings*', 'admin.enrollments*', 'admin.schedules*') => ['admin.academics', 'Academics'],
            request()->routeIs('admin.face-enrollment*', 'admin.face-reenrollment-requests*', 'admin.live-monitoring*', 'admin.attendance-logs*', 'admin.verification-activity*', 'admin.occupancy-logs*', 'admin.operational-attention*') => ['admin.operations', 'Monitoring & Records'],
            default => ['admin.dashboard', 'Dashboard'],
        };
    @endphp
<div class="admin-navigation-row">
    <nav class="admin-breadcrumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="{{ route('admin.dashboard') }}">Home</a></li>
            @if($backRoute !== 'admin.dashboard')
                <li><span aria-hidden="true">&gt;</span><a href="{{ route($backRoute) }}">{{ $backLabel }}</a></li>
            @endif
            <li><span aria-hidden="true">&gt;</span><span aria-current="page">@yield('header-page', 'Dashboard')</span></li>
        </ol>
    </nav>
    @unless(request()->routeIs('admin.dashboard', 'admin.students', 'admin.faculty'))
    <nav class="admin-back-navigation {{ str_ends_with($backRoute, '.dashboard') ? 'dashboard-return' : '' }}" aria-label="Back navigation">
        <a class="btn btn-secondary admin-back-link" href="{{ route($backRoute) }}">
            <i class="ri-arrow-left-line" aria-hidden="true"></i>
            <span>Back to {{ $backLabel }}</span>
        </a>
    </nav>
    @endunless
</div>

@endif
