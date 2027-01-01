@php
    $tabs = [];
    $tabLabel = 'Related pages';
    if (request()->routeIs('admin.students*', 'admin.faculty*')) {
        $tabLabel = 'User categories';
        $tabs = [['Student', 'admin.students'], ['Instructor', 'admin.faculty']];
    } elseif (request()->routeIs('admin.courses*', 'admin.rooms*', 'admin.course-offerings*', 'admin.enrollments*', 'admin.schedules*', 'admin.teaching.enrollment*', 'admin.teaching.courses*', 'admin.teaching.class-roster*')) {
        $tabLabel = 'Academic sections';
        $tabs = [['Course Catalog', 'admin.courses'], ['Year & Sections', 'admin.course-offerings'], ['Rooms', 'admin.rooms'], ['Schedules', 'admin.schedules']];
    }
@endphp
@if($tabs)
<style>
.section-tabs { display:flex; align-items:flex-end; gap:3px; overflow-x:auto; padding:6px 4px 0; margin:0 0 -1px; position:relative; z-index:1; scrollbar-width:thin; }
.section-tabs a { display:flex; flex:1 0 auto; align-items:center; justify-content:center; min-height:40px; padding:10px 16px; border:1px solid var(--vx-border-strong); border-radius:10px 10px 0 0; background:var(--vx-surface-muted); color:var(--vx-text-muted); font-size:.8rem; font-weight:600; text-decoration:none; white-space:nowrap; }
.section-tabs a:hover { background:var(--vx-brand-faint); color:var(--vx-text); }
.section-tabs a[aria-current="page"] { min-height:50px; padding-top:15px; padding-bottom:15px; background:var(--vx-surface); border-bottom-color:var(--vx-surface); color:var(--vx-brand); }
.section-tabs a:focus-visible { outline:2px solid var(--vx-brand); outline-offset:-4px; }
.section-tabs + :is(.card,.academic-directory) { border-color:var(--vx-border-strong); border-top-left-radius:8px !important; border-top-right-radius:8px !important; }
@media (max-width:768px) { .section-tabs a { min-height:44px; padding:10px 14px; } .section-tabs a[aria-current="page"] { min-height:54px; } }
@media print { .section-tabs { display:none; } }
</style>
<nav class="section-tabs" aria-label="{{ $tabLabel }}">
    @foreach($tabs as [$label, $destination])
        @php
            $parameters = $tabs[$loop->index][2] ?? [];
            $pattern = str_ends_with($destination, '.index') ? substr($destination, 0, -6).'*' : $destination.'*';
            $selected = request()->routeIs($pattern);
            if ($destination === 'admin.course-offerings' && request()->routeIs('admin.teaching.courses*', 'admin.teaching.class-roster*')) $selected = true;
            foreach ($parameters as $key => $value) {
                $selected = $selected && request($key) === $value;
            }
        @endphp
        <a href="{{ route($destination, $parameters) }}" @if($selected) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>

@endif
