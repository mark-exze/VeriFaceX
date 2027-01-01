@if(auth()->user()->isAdministrator() && request()->routeIs('admin.teaching.courses*','admin.teaching.class-roster*','admin.teaching.enrollment*'))
@include('admin.partials.section-tabs')
@else
@if(auth()->user()->isAdministrator())
<nav class="academic-toolbar" aria-label="Teaching management" style="margin-bottom:16px;flex-wrap:wrap;gap:8px;justify-content:flex-start;padding:12px 0">
<a class="btn btn-secondary" href="{{ route('admin.course-offerings') }}">Sections & courses</a>
<a class="btn btn-secondary" href="{{ route('admin.teaching.courses') }}">Manage offerings & schedules</a>
<a class="btn btn-secondary" href="{{ route('admin.teaching.attendance-sessions.index') }}">Attendance</a>
<a class="btn btn-secondary" href="{{ route('admin.teaching.live-monitoring.index') }}">Monitoring station</a>
<a class="btn btn-secondary" href="{{ route('admin.teaching.reports') }}">Activity reports</a>
</nav>
@endif

@endif
