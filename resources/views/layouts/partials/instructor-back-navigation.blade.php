@php
$sectionPage = request()->routeIs('instructor.courses.section');
$contextPage = request()->routeIs('instructor.class-roster', 'instructor.enrollment');
$contextOffering = $offering ?? $selectedOffering ?? null;
@endphp
<div class="admin-navigation-row">
<nav class="admin-breadcrumbs" aria-label="Breadcrumb"><ol>
<li><a href="{{ route('instructor.dashboard') }}">Home</a></li>
@if($contextPage || $sectionPage)
<li><span aria-hidden="true">&gt;</span><a href="{{ route('instructor.courses') }}">Year &amp; Sections</a></li>
@if($contextPage && $contextOffering)
<li><span aria-hidden="true">&gt;</span><a href="{{ route('instructor.courses.section', $contextOffering->section_id ?? 'unassigned') }}">{{ $contextOffering->section?->display_name ?? 'Unassigned section' }}</a></li>
@endif
@endif
<li><span aria-hidden="true">&gt;</span><span aria-current="page">@if($sectionPage){{ $section?->display_name ?? 'Unassigned section' }}@elseif(request()->routeIs('instructor.schedule'))My Schedule @else @yield('header-page', 'Dashboard') @endif</span></li>
</ol></nav>
@if($contextPage && $contextOffering)
<a class="btn btn-secondary" href="{{ route('instructor.courses.section', $contextOffering->section_id ?? 'unassigned') }}">Back to Section</a>
@endif
@if(!$sectionPage && !$contextPage && !request()->routeIs('instructor.dashboard'))
<nav class="admin-back-navigation dashboard-return" aria-label="Back navigation"><a class="btn btn-secondary admin-back-link" href="{{ route('instructor.dashboard') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i><span>Back to Dashboard</span></a></nav>
@endif
</div>
