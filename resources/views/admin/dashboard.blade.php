@extends('layouts.admin')
@section('page-title', 'Super Administrator Dashboard')
@section('header-section', 'System Oversight')
@section('header-page', 'Dashboard')
@section('header-icon', 'ri-dashboard-line')
@section('content')
<x-page-hero kicker="System Oversight" title="Super Administrator Dashboard" summary="Institution-wide oversight of accounts, academic setup, attendance, and monitoring." icon="ri-dashboard-line" id="dashboardPageTitle" compact />
<div class="kpi-grid">@foreach([
    ['Students',$totalStudents,'ri-user-line'],
    ['Instructors',$totalFaculty,'ri-group-line'],
    ['Courses',$totalCourses,'ri-book-open-line'],
    ['Rooms',$totalRooms,'ri-building-line'],
    ["Today's Attendance",$todayAttendanceLogs,'ri-checkbox-circle-line'],
    ['Active Monitoring',$activeMonitoring,'ri-live-line'],
] as [$label,$value,$icon])<article class="kpi-card"><div class="kpi-icon"><i class="{{ $icon }}"></i></div><div><strong class="kpi-value">{{ number_format($value) }}</strong><span class="kpi-label">{{ $label }}</span></div></article>@endforeach</div>
<section class="dashboard-trends" aria-labelledby="dashboardTrendsTitle"><h2 id="dashboardTrendsTitle">Attendance and verification trends</h2>
@include('partials.admin-dashboard-charts')
</section>
<div class="dashboard-grid">
<section class="card audit-dashboard-card">
    <div class="card-header"><div><span class="dashboard-eyebrow">Audit trail</span><h2 class="card-title">Recent System Activity</h2><p>Latest confirmed activity across all functional areas.</p></div><a href="{{ route('admin.reports', ['report' => 'audit']) }}" class="btn btn-sm btn-secondary">Full Report</a></div>
    <div class="audit-dashboard-list" role="region" tabindex="0" aria-label="Recent system activity, scrollable">@forelse($recentAudit as $event)<article class="audit-dashboard-item"><span class="audit-dashboard-icon"><i class="{{ $event['icon'] }}"></i></span><div><strong>{{ $event['action'] }}</strong><p>{{ $event['subject'] }} - {{ $event['context'] }}</p><small>{{ $event['category_label'] }} | {{ $event['occurred_at']->format('M j, g:i A') }}</small></div><span class="audit-result status-badge {{ match(strtolower($event['result'])) { 'accepted', 'completed' => 'status-active', 'rejected', 'error' => 'status-inactive', 'review' => 'status-warning', default => 'status-info' } }}">{{ $event['result'] }}</span></article>@empty<div class="empty-state empty-state--stacked"><i class="ri-shield-check-line"></i><p>No system activity has been recorded.</p></div>@endforelse</div>
</section>
<section class="card attendance-dashboard-card">
    <div class="card-header"><div><span class="dashboard-eyebrow">Attendance</span><h2 class="card-title">Recent Outcomes</h2><p>Most recent student attendance records.</p></div><a href="{{ route('admin.attendance-logs') }}" class="btn btn-sm btn-secondary">View Logs</a></div>
    <div class="table-container recent-outcome-scroll" role="region" tabindex="0" aria-label="Recent attendance outcomes table"><table aria-label="Recent attendance outcomes"><thead><tr><th scope="col">Student</th><th scope="col">Course</th><th scope="col">Outcome</th><th scope="col">Check-in</th></tr></thead><tbody>@forelse($recentAttendance as $record)<tr><td data-label="Student"><strong class="table-primary">{{ $record->user?->name_with_middle_initial ?? 'Unknown' }}</strong><span class="table-secondary">{{ $record->user?->university_id }}</span></td><td data-label="Course"><strong class="table-primary">{{ $record->session?->offering?->course?->course_code ?? '-' }}</strong></td><td data-label="Outcome"><span class="status-badge {{ match(strtolower($record->status?->status_name ?? '')) { 'present' => 'status-present', 'late' => 'status-late', 'absent' => 'status-absent', 'excused' => 'status-excused', default => 'status-info' } }}">{{ $record->status?->status_name ?? '-' }}</span></td><td data-label="Check-in"><strong class="table-primary">{{ $record->check_in_at?->format('M j') ?? '-' }}</strong><span class="table-secondary">{{ $record->check_in_at?->format('g:i A') ?? '-' }}</span></td></tr>@empty<tr><td colspan="4" class="empty-state">No attendance has been recorded.</td></tr>@endforelse</tbody></table></div>
</section>
</div>
<section class="card academic-snapshot-card">
    <div class="card-header"><div><span class="dashboard-eyebrow">Academic setup</span><h2 class="card-title">Course Catalog Snapshot</h2><p>Approved courses currently available for academic scheduling.</p></div><a href="{{ route('admin.academics') }}" class="btn btn-sm btn-secondary">View Academics</a></div>
    <div class="course-snapshot">@forelse($recentCourses as $course)<span><strong>{{ $course->course_code }}</strong>{{ $course->course_title }}</span>@empty<div class="empty-state">No courses have been configured.</div>@endforelse</div>
</section>
<style>.academic-snapshot-card{margin-top:16px}.course-snapshot{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;padding:0 18px 18px}.course-snapshot>span{display:grid;gap:3px;min-width:0;padding:12px;border:1px solid #dfe9e4;border-radius:10px;color:#64748b;font-size:.75rem}.course-snapshot strong{color:#17231d;font-size:.85rem}@media(max-width:1050px){.course-snapshot{grid-template-columns:repeat(2,1fr)}}@media(max-width:500px){.course-snapshot{grid-template-columns:1fr}}</style>
@endsection
@section('extra-styles')<style>.dashboard-eyebrow{color:var(--vx-brand-strong);font-size:.7rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase}.card-header p{color:var(--vx-text-muted)}.kpi-grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px;margin-bottom:14px}.kpi-card{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid var(--vx-border);border-radius:14px;background:var(--vx-surface)}.kpi-icon{display:grid;width:34px;height:34px;place-items:center;border-radius:11px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:1.2rem}.kpi-value,.kpi-label{display:block}.kpi-value{font-size:1.2rem;color:var(--vx-text);line-height:1.15}.kpi-label{color:var(--vx-text-muted);font-size:.68rem}.dashboard-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(390px,.75fr);gap:16px}.card-header{align-items:flex-start}.card-header p{margin-top:3px;font-size:.78rem}.audit-dashboard-list{display:grid}.audit-dashboard-item{display:grid;grid-template-columns:38px 1fr auto;gap:11px;align-items:center;padding:13px 18px;border-top:1px solid var(--vx-border)}.audit-dashboard-icon{display:grid;width:36px;height:36px;place-items:center;border-radius:10px;background:var(--vx-brand-soft);color:var(--vx-brand)}.audit-dashboard-item p,.audit-dashboard-item small{color:var(--vx-text-muted)}.audit-dashboard-item p{margin:3px 0;font-size:.8rem}.audit-dashboard-item small{font-size:.7rem}.audit-result{font-size:.72rem;font-weight:700;color:var(--vx-text-secondary)}.attendance-dashboard-card td strong,.attendance-dashboard-card td small{display:block}.attendance-dashboard-card td small{margin-top:2px;color:var(--vx-text-muted)}
/* Both recent panels show five rows and scroll the remainder. The row height
   lives in one variable per panel so the cap stays an exact five rows instead
   of a pixel guess that drifts the next time the type sizes change. Rows are a
   minimum rather than a fixed height, so a long description wraps and pushes
   the panel taller instead of being clipped. */
.audit-dashboard-card{--vx-dash-row:64px}
.attendance-dashboard-card{--vx-dash-row:68px;--vx-dash-head:46px}
.audit-dashboard-list{display:grid;grid-auto-rows:minmax(var(--vx-dash-row),auto);max-height:calc(5*var(--vx-dash-row));overflow-y:auto;overscroll-behavior:contain;scrollbar-width:thin;scrollbar-color:var(--vx-border-strong) transparent}
.audit-dashboard-item{padding:11px 18px}
.audit-dashboard-item p{display:inline;margin:0 0 0 6px}
.audit-dashboard-item small{display:block;margin-top:1px}
.recent-outcome-scroll{max-height:calc(var(--vx-dash-head) + 5*var(--vx-dash-row) + 8px);overflow-y:auto;scrollbar-width:thin;scrollbar-color:var(--vx-border-strong) transparent}
.recent-outcome-scroll thead th{position:sticky;top:0;z-index:2;background:var(--vx-surface)}
.recent-outcome-scroll tbody tr{height:var(--vx-dash-row)}
.audit-dashboard-list:focus-visible,.recent-outcome-scroll:focus-visible{outline:3px solid var(--vx-brand);outline-offset:-3px}
.audit-dashboard-list::-webkit-scrollbar,.recent-outcome-scroll::-webkit-scrollbar{width:9px}
.audit-dashboard-list::-webkit-scrollbar-thumb,.recent-outcome-scroll::-webkit-scrollbar-thumb{border:2px solid transparent;border-radius:999px;background:var(--vx-border-strong);background-clip:content-box}
.audit-dashboard-list::-webkit-scrollbar-thumb:hover,.recent-outcome-scroll::-webkit-scrollbar-thumb:hover{background:var(--vx-border-on-dark);background-clip:content-box}
@media print{.audit-dashboard-list,.recent-outcome-scroll{max-height:none!important;overflow:visible!important}.recent-outcome-scroll thead th{position:static}}@media(max-width:1050px){.dashboard-grid{grid-template-columns:1fr}}@media(max-width:1240px){.kpi-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}@media(max-width:640px){.kpi-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:500px){.kpi-grid{grid-template-columns:1fr}.audit-dashboard-item{grid-template-columns:38px 1fr}.audit-result{grid-column:2}}</style>@endsection
