@php
    $trendLabels = $attendanceTrend->pluck('label')->all();
    $trendCounts = $attendanceTrend->pluck('count')->all();
    $breakdownLabels = array_keys($attendanceBreakdown->toArray());
    $breakdownValues = array_values($attendanceBreakdown->toArray());
    $offeringLabels = $offeringActivity->pluck('label')->all();
    $offeringCounts = $offeringActivity->pluck('count')->all();
    $trendMaximum = max(1, (int) $attendanceTrend->max('count'));
    $breakdownTotal = max(1, (int) $attendanceBreakdown->sum());
    $breakdownColors = ['Present' => '#059669', 'Late' => '#f59e0b', 'Absent' => '#ef4444'];
@endphp
<section id="dashboardAnalytics" class="analytics-section dashboard-section-anchor" aria-labelledby="attendanceAnalyticsTitle">
    <div class="analytics-heading">
        <div><span>Last 7 days</span><h2 id="attendanceAnalyticsTitle">{{ $analyticsTitle }}</h2><p>{{ $analyticsSubtitle }}</p></div>
        <div class="analytics-total"><strong>{{ $attendanceTrend->sum('count') }}</strong><span>Total records</span></div>
    </div>
    <div class="analytics-grid">
        <article class="card analytics-card">
            <div class="analytics-card-title"><div><h3>Attendance Trend</h3><p>Daily recorded check-ins</p></div><i class="ri-line-chart-line" aria-hidden="true"></i></div>
            @if($attendanceTrend->sum('count') > 0)
                <div class="chart-surface"><canvas id="instructorAttendanceTrendChart" role="img" aria-label="Seven-day attendance trend."></canvas></div>
            @else
                <div class="analytics-empty"><i class="ri-line-chart-line" aria-hidden="true"></i><strong>No attendance trend yet</strong><span>Charts will populate when attendance is recorded.</span></div>
            @endif
        </article>
        <article class="card analytics-card">
            <div class="analytics-card-title"><div><h3>Status Distribution</h3><p>Share of recorded outcomes</p></div><i class="ri-pie-chart-2-line" aria-hidden="true"></i></div>
            @if($attendanceBreakdown->sum() > 0)
                <div class="chart-surface"><canvas id="instructorAttendanceStatusChart" role="img" aria-label="Attendance status distribution."></canvas></div>
            @else
                <div class="analytics-empty"><i class="ri-pie-chart-line" aria-hidden="true"></i><strong>No status distribution yet</strong><span>There are no attendance outcomes in this period.</span></div>
            @endif
        </article>
        <article class="card analytics-card">
            <div class="analytics-card-title"><div><h3>Attendance by Course</h3><p>Recorded attendance across your assigned courses</p></div><i class="ri-bar-chart-box-line" aria-hidden="true"></i></div>
            @if($offeringActivity->sum('count') > 0)
                <div class="chart-surface"><canvas id="instructorOfferingActivityChart" role="img" aria-label="Attendance by course."></canvas></div>
            @else
                <div class="analytics-empty"><i class="ri-bar-chart-box-line" aria-hidden="true"></i><strong>No course activity yet</strong><span>This chart will populate when attendance is recorded.</span></div>
            @endif
        </article>
    </div>
</section>
@once
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
@endonce
<script>
(function(){
    var trendLabels = {!! json_encode($trendLabels) !!};
    var trendCounts = {!! json_encode($trendCounts) !!};
    var breakdownLabels = {!! json_encode($breakdownLabels) !!};
    var breakdownValues = {!! json_encode($breakdownValues) !!};
    var offeringLabels = {!! json_encode($offeringLabels) !!};
    var offeringCounts = {!! json_encode($offeringCounts) !!};
    if (typeof Chart === 'undefined') { return; }
    var ink = '#4a5a53';
    var grid = 'rgba(15,38,31,.08)';
    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.font.size = 10;
    Chart.defaults.color = ink;
    var legend = { display: true, position: 'bottom', labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, padding: 8, font: { size: 9 } } };
    var tooltip = { mode: 'index', intersect: false };
    var c1 = document.getElementById('instructorAttendanceTrendChart');
    if (c1) {
        new Chart(c1, {
            type: 'line',
            data: { labels: trendLabels, datasets: [{ label: 'Attendance', data: trendCounts, borderColor: '#0a8a62', backgroundColor: 'rgba(10,138,98,.15)', tension: .35, fill: true, borderWidth: 2, pointRadius: 3, pointBackgroundColor: '#0a8a62' }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: false }, tooltip: tooltip }, scales: { x: { grid: { display: false }, ticks: { color: ink, maxRotation: 0 } }, y: { beginAtZero: true, grid: { color: grid }, ticks: { color: ink, precision: 0, maxTicksLimit: 4 } } } }
        });
    }
    var c2 = document.getElementById('instructorAttendanceStatusChart');
    if (c2) {
        new Chart(c2, {
            type: 'doughnut',
            data: { labels: breakdownLabels, datasets: [{ data: breakdownValues, backgroundColor: ['#059669', '#f59e0b', '#ef4444'], borderWidth: 0 }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, cutout: '60%', plugins: { legend: legend, tooltip: tooltip } }
        });
    }
    var c3 = document.getElementById('instructorOfferingActivityChart');
    if (c3) {
        new Chart(c3, {
            type: 'bar',
            data: { labels: offeringLabels, datasets: [{ label: 'Attendance', data: offeringCounts, backgroundColor: '#0a8a62', borderRadius: 4 }] },
            options: { responsive: true, maintainAspectRatio: false, animation: false, plugins: { legend: { display: false }, tooltip: tooltip }, scales: { x: { grid: { display: false }, ticks: { color: ink, maxRotation: 45, autoSkipPadding: 4 } }, y: { beginAtZero: true, grid: { color: grid }, ticks: { color: ink, precision: 0, maxTicksLimit: 4 } } } }
        });
    }
})();
</script>
<style>
.analytics-section{margin:4px 0 24px}.analytics-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:14px}.analytics-heading>div:first-child>span{color:#047857;font-size:.7rem;font-weight:800;letter-spacing:.1em;text-transform:uppercase}.analytics-heading h2{margin:4px 0;color:#17231d;font-size:1.15rem}.analytics-heading p,.analytics-card-title p{margin:0;color:#64748b;font-size:.82rem}.analytics-total{display:flex;align-items:baseline;gap:7px;padding:8px 12px;border:1px solid #d1fae5;border-radius:10px;background:#ecfdf5;color:#047857}.analytics-total strong{font-size:1.25rem}.analytics-total span{font-size:.72rem;font-weight:700}.analytics-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}.analytics-card{margin:0;padding:20px}.analytics-card-title{display:flex;align-items:flex-start;justify-content:space-between}.analytics-card-title h3{margin:0 0 4px;color:#1e293b;font-size:.95rem}.analytics-card-title>i{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:#ecfdf5;color:#047857;font-size:1.15rem}.chart-surface{position:relative;height:200px}.analytics-empty{display:flex;align-items:center;justify-content:center;flex-direction:column;min-height:200px;color:#94a3b8;text-align:center}.analytics-empty i{margin-bottom:8px;font-size:2rem}.analytics-empty strong{color:#475569;font-size:.85rem}.analytics-empty span{margin-top:4px;font-size:.75rem}@media(max-width:900px){.analytics-grid{grid-template-columns:1fr}}@media(max-width:600px){.analytics-heading{align-items:flex-start;flex-direction:column}.analytics-total{align-self:stretch;justify-content:center}.analytics-card{padding:16px}}
</style>