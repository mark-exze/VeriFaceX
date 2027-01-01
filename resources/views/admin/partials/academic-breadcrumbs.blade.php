@php
    $context = request()->routeIs('admin.teaching.courses.edit', 'admin.teaching.enrollment', 'admin.teaching.class-roster') ? ($offering ?? $selectedOffering ?? null) : ($selectedOffering ?? null);
    $isOffering = request()->routeIs('admin.course-offerings*', 'admin.teaching.courses*', 'admin.teaching.class-roster*', 'admin.teaching.enrollment*');
    $sectionContext = $context?->section_id ?? ($sectionKey ?? null);
    $sectionLabel = $context?->section?->display_name ?? (($selectedSection ?? null)?->display_name ?? 'Unassigned section');
    $crumbs = [['Home', route('admin.dashboard')], ['Academics', route('admin.academics')]];
    if ($isOffering) {
        $crumbs[] = ['Year & Sections', route('admin.course-offerings')];
        if ($context || $sectionContext !== null) {
            $crumbs[] = [$sectionLabel, route('admin.course-offerings', ['section' => $sectionContext ?? 'unassigned'])];
        }
        if ($context) {
            $crumbs[] = [$context->course->course_code, route('admin.course-offerings', ['section' => $context->section_id ?? 'unassigned', 'offering' => $context->offering_id])];
        }
        if (request()->routeIs('admin.teaching.courses.edit')) $crumbs[] = ['Edit', null];
        elseif (request()->routeIs('admin.teaching.enrollment')) $crumbs[] = ['Enrollment', null];
        elseif (request()->routeIs('admin.teaching.courses')) $crumbs[] = ['Create Offering', null];
    } elseif (!request()->routeIs('admin.academics')) {
        $crumbs[] = [request()->routeIs('admin.courses*') ? 'Course Catalog' : trim($__env->yieldContent('header-page')), null];
    }
@endphp
<div class="admin-navigation-row"><nav class="admin-breadcrumbs" aria-label="Breadcrumb"><ol>
@foreach($crumbs as [$label, $url])
<li>@unless($loop->first)<span aria-hidden="true">&gt;</span>@endunless
@if($loop->last)<span aria-current="page">{{ $label }}</span>@else<a href="{{ $url }}">{{ $label }}</a>@endif
</li>
@endforeach
</ol></nav></div>
