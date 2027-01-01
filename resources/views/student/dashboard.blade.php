@extends('layouts.student')

@section('page-title', 'Student Dashboard - VeriFaceX')
@section('header-icon', 'ri-dashboard-line')
@section('header-section', 'Overview')
@section('header-page', 'Dashboard')

@section('content')
@php
     $statusColors = ['Present' => '#0a6b4a', 'Late' => '#8a5a08', 'Absent' => '#a91e18', 'Excused' => '#17538f'];
@endphp

<div class="student-dashboard">
<x-page-hero kicker="Student Dashboard" title="Welcome back, {{ Auth::user()->full_name }}" summary="Here's your attendance overview and schedule." id="studentDashboardPageTitle" compact >
    <time datetime="{{ now()->toDateString() }}"><i class="ri-calendar-line" aria-hidden="true"></i>{{ now()->format('l, F j, Y') }}</time>
</x-page-hero>



<div class="dashboard-body">
    <section id="studentOverview" class="student-kpi-grid dashboard-section-anchor" aria-label="Attendance statistics">
        @foreach($attendanceSummary as $label => $count)
            <article class="student-kpi-card kpi-{{ strtolower($label) }}">
                <span class="kpi-label">{{ $label }}</span>
                <strong class="kpi-value">{{ $count }}</strong>
                <span class="kpi-caption">record{{ $count === 1 ? '' : 's' }}</span>
            </article>
        @endforeach
        <article class="student-kpi-card kpi-rate">
            <span class="kpi-label">Attendance Rate</span>
            <strong class="kpi-value">{{ $attendanceRate === null ? 'N/A' : number_format($attendanceRate, $attendanceRate == floor($attendanceRate) ? 0 : 1).'%' }}</strong>
            <span class="kpi-caption">Present and Late records</span>
        </article>
    </section>

    <div class="dashboard-main-grid">
        <section id="studentSchedule" class="card schedule-panel dashboard-section-anchor">
            <div class="card-header">
                <div><p class="section-kicker">Today</p><h2 class="card-title">Today's Schedule</h2></div>
                <a href="{{ route('student.schedule') }}" class="text-link">View Full Schedule <i class="ri-arrow-right-line" aria-hidden="true"></i></a>
            </div>
            <div class="desktop-only table-container" role="region" tabindex="0" aria-label="Today's class schedule table">
                <table class="table" aria-label="Today's class schedule">
                    <thead><tr><th scope="col">Time / Room</th><th scope="col">Course / Section</th><th scope="col">Instructor</th><th scope="col">Attendance Status</th></tr></thead>
                    <tbody>
                    @forelse($todaySchedules->take(3) as $schedule)
                        @php($todayRecord = $todayAttendanceBySchedule->get($schedule->schedule_id) ?? $todayAttendanceByOffering->get($schedule->offering_id))
                        <tr>
                            <td><strong class="table-primary">{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</strong><span class="table-secondary">{{ $schedule->room->room_name }}</span></td>
                            <td><strong class="table-primary">{{ $schedule->offering->course->course_code }} · {{ $schedule->offering->section?->display_name ?? 'No section' }}</strong><span class="table-secondary">{{ $schedule->offering->course->course_title }}</span></td>
                            <td>{{ $schedule->offering->instructor->full_name }}</td>
                            <td><span class="status-badge status-{{ strtolower($todayRecord?->status?->status_name ?? 'not-recorded') }}">{{ $todayRecord?->status?->status_name ?? 'Not Recorded' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty-state">No classes scheduled for today.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mobile-only mobile-card-list">
                @forelse($todaySchedules->take(3) as $schedule)
                    @php($todayRecord = $todayAttendanceBySchedule->get($schedule->schedule_id) ?? $todayAttendanceByOffering->get($schedule->offering_id))
                    <article class="schedule-mobile-card">
                        <time>{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</time>
                        <div class="mobile-card-heading"><div><strong>{{ $schedule->offering->course->course_code }} · {{ $schedule->offering->section?->display_name ?? 'No section' }}</strong><span>{{ $schedule->offering->course->course_title }}</span></div><span class="status-badge status-{{ strtolower($todayRecord?->status?->status_name ?? 'not-recorded') }}">{{ $todayRecord?->status?->status_name ?? 'Not Recorded' }}</span></div>
                        <dl><div><dt>Room</dt><dd>{{ $schedule->room->room_name }}</dd></div><div><dt>Instructor</dt><dd>{{ $schedule->offering->instructor->full_name }}</dd></div></dl>
                    </article>
                @empty
                    <div class="empty-state">No classes scheduled for today.</div>
                @endforelse
            </div>
            @if($todaySchedules->count() > 3)<p class="schedule-more">Showing 3 of {{ $todaySchedules->count() }} classes today. <a href="{{ route('student.schedule') }}">View all classes</a></p>@endif
        </section>

        <section id="studentAnalytics" class="card overview-panel dashboard-section-anchor">
            <div class="card-header"><div><p class="section-kicker">Recorded sessions</p><h2 class="card-title">Attendance Overview</h2></div></div>
            @if($recordedSessionCount === 0)<p class="schedule-more">No attendance records yet.</p>@endif
            <div class="weekly-trend-chart">
                <div class="student-chart-toolbar"><h3 class="section-kicker">Weekly Trend</h3>
                    <label for="studentChartType">Graph <select id="studentChartType"><option value="bar">Bar</option><option value="line">Line</option><option value="doughnut">Donut</option><option value="pie">Pie</option></select></label>
                </div>
                <p class="table-secondary">Recorded sessions &middot; {{ $weeklyTrend->first()['date'] }} &ndash; {{ $weeklyTrend->last()['date'] }}</p>
                <div class="student-trend-surface"><canvas id="studentAttendanceTrend" role="img" aria-label="Recorded attendance by status over the last seven days"></canvas></div>
                <p id="studentChartEmpty" class="table-secondary" hidden>No attendance recorded in these seven days.</p>
                <p id="studentChartFallback" class="table-secondary" hidden>Charts could not load. Attendance totals are shown above.</p>
                <a class="text-link" href="{{ route('student.attendance.history') }}">View Attendance History <i class="ri-arrow-right-line" aria-hidden="true"></i></a>
            </div>
        </section>
    </div>

</div>
</div>
@if(!empty($consentRequired))
<div class="consent-modal-overlay" id="consentModalOverlay">
    <div class="consent-modal" role="dialog" aria-modal="true" aria-labelledby="privacyConsentTitle" aria-describedby="privacyConsentDescription" tabindex="-1">
        @include('student.partials.privacy-consent')
    </div>
</div>
@endif

@endsection

@section('extra-styles')
<style>
#studentChartEmpty[hidden],#studentChartFallback[hidden]{display:none!important}

.student-chart-toolbar{display:flex;align-items:center;justify-content:space-between;gap:8px}.student-chart-toolbar label{display:flex;align-items:center;gap:6px;font-size:.75rem;color:var(--vx-text-muted)}.student-chart-toolbar select{padding:4px 8px;border:1px solid var(--vx-border);border-radius:6px;background:var(--vx-surface);color:var(--vx-text)}
.student-dashboard .student-kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-bottom:12px}.student-dashboard .student-kpi-card{min-width:0;padding:10px 14px!important;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface);box-shadow:var(--vx-shadow-sm)}.student-dashboard .kpi-label,.student-dashboard .kpi-caption{display:block;color:var(--vx-text-muted);font-size:.72rem}.student-dashboard .kpi-value{display:block;font-size:1.4rem!important;line-height:1.3;color:var(--vx-text)}
.student-dashboard .dashboard-main-grid{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(300px,1fr);gap:12px;align-items:start}.student-dashboard .card{padding:0!important;margin:0!important;min-width:0;border:1px solid var(--vx-border);box-shadow:var(--vx-shadow-sm)}.student-dashboard .card-header{padding:12px 14px!important;gap:8px;flex-wrap:wrap}.student-dashboard .section-kicker{font-size:.66rem;text-transform:uppercase;letter-spacing:.06em;color:var(--vx-text-muted)}.student-dashboard .card-title{font-size:.95rem!important}.student-dashboard .text-link{display:inline-flex;align-items:center;gap:5px;font-size:.75rem;color:var(--vx-brand);text-decoration:none}.student-dashboard .text-link:hover{text-decoration:underline}.student-dashboard .table-container{overflow-x:auto}.student-dashboard .table th,.student-dashboard .table td{padding:9px 10px!important}.student-dashboard .weekly-trend-chart{padding:10px 14px;margin:0}.student-dashboard .student-trend-surface{position:relative;height:160px;margin:8px 0}.student-dashboard .schedule-more{margin:0;padding:6px 14px;color:var(--vx-text-muted);font-size:.75rem}.student-dashboard .mobile-only{display:none}.student-dashboard .mobile-card-list{padding:0 14px}.student-dashboard .schedule-mobile-card{padding:12px 0;border-bottom:1px solid var(--vx-border)}.student-dashboard .schedule-mobile-card>time{color:var(--vx-brand);font-size:.8rem;font-weight:600}.student-dashboard .mobile-card-heading{display:flex;justify-content:space-between;gap:10px;margin:6px 0}.student-dashboard .mobile-card-heading strong,.student-dashboard .mobile-card-heading span{display:block}.student-dashboard .mobile-card-heading>div>span{font-size:.8rem;color:var(--vx-text-muted)}.student-dashboard dl div{display:flex;gap:8px;font-size:.75rem}.student-dashboard dt{color:var(--vx-text-muted)}
@media(max-width:1000px){.student-dashboard .dashboard-main-grid{grid-template-columns:1fr}.student-dashboard .student-trend-surface{height:160px}}
@media(max-width:768px){.student-dashboard .student-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.student-dashboard .desktop-only{display:none}.student-dashboard .mobile-only{display:block}}
</style>
@endsection

@section('extra-scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
(() => {
    if (typeof Chart === 'undefined') {
        document.getElementById('studentChartFallback').hidden = false;
        return;
    }
    const summary = @json($attendanceSummary);
    const trend = @json($weeklyTrend);
    const colors = @json($statusColors);
    const ink = () => getComputedStyle(document.documentElement).getPropertyValue('--vx-text-muted').trim();
    const selector = document.getElementById('studentChartType');
    const labels = Object.keys(summary);
    const totals = labels.map(label => trend.reduce((total, day) => total + Number(day[label] || 0), 0));
    document.getElementById('studentChartEmpty').hidden = totals.some(total => total > 0);
    let chart;
    function render(type) {
        const circular = type === 'doughnut' || type === 'pie';
        chart?.destroy();
        chart = new Chart(document.getElementById('studentAttendanceTrend'), {
            type,
            data: circular ? {
                labels,
                datasets: [{ data: totals, backgroundColor: labels.map(label => colors[label]), borderWidth: 0 }]
            } : {
                labels: trend.map(day => day.label),
                datasets: labels.map(label => ({ label, data: trend.map(day => day[label]), backgroundColor: colors[label], borderColor: colors[label], borderWidth: type === 'line' ? 2 : 0, pointRadius: 3, tension: 0.2 }))
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { labels: { color: ink(), boxWidth: 10 } } },
                ...(circular ? {} : { scales: {
                    x: { stacked: type === 'bar', ticks: { color: ink() }, grid: { display: false } },
                    y: { stacked: type === 'bar', beginAtZero: true, ticks: { precision: 0, color: ink() }, grid: { color: getComputedStyle(document.documentElement).getPropertyValue('--vx-border').trim() } }
                } })
            }
        });
    }
    render(selector.value);
    selector.addEventListener('change', () => render(selector.value));

})();
</script>
@endsection
