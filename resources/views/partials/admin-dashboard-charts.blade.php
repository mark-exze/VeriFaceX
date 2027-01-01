@php
    // Series are prepared server-side so each canvas and its text fallback
    // always describe exactly the same figures.
    $attendanceLabels = $summary['attendance']['trend']->pluck('label')->all();
    $presentSeries = $summary['attendance']['trend']->pluck('present')->all();
    $lateSeries = $summary['attendance']['trend']->pluck('late')->all();
    $absentSeries = $summary['attendance']['trend']->pluck('absent')->all();
    $verifyLabels = $summary['verification']['trend']->pluck('label')->all();
    $acceptedSeries = $summary['verification']['trend']->pluck('accepted')->all();
    $rejectedSeries = $summary['verification']['trend']->pluck('rejected')->all();
    $errorSeries = $summary['verification']['trend']->pluck('error')->all();
    $hasAttendance = $summary['attendance']['records'] > 0;
    $hasVerification = $summary['verification']['total'] > 0;
    $hasOccupancy = $summary['occupancy']['events'] > 0;
    $selected = $summary['range']['days'];

    $busiestHour = $summary['attendance']['peakHours']->sortByDesc('count')->first();

    $signals = collect([
        ['Acceptance rate', $summary['verification']['total'] > 0 ? $summary['verification']['acceptanceRate'].'%' : 'n/a', 'ri-check-double-line'],
        ['Attendance records', number_format($summary['attendance']['records']), 'ri-calendar-check-line'],
        ['Busiest class hour', $busiestHour['label'] ?? 'n/a', 'ri-time-line'],
        ['Room crossings', $hasOccupancy
            ? number_format($summary['occupancy']['flow']['Entries']).' in / '.number_format($summary['occupancy']['flow']['Exits']).' out'
            : 'n/a', 'ri-door-open-line'],
        ['Highest occupancy', number_format($summary['occupancy']['peak']), 'ri-building-line'],
        ['Net room count', number_format(max(0, $summary['occupancy']['net'])), 'ri-arrow-right-up-line'],
        ['Off-schedule checks', number_format($summary['verification']['offSchedule']), 'ri-calendar-event'],
        ['Face mismatches', number_format($summary['verification']['faceMismatches']), 'ri-emotion-sad-line'],
        ['Inactive accounts', number_format($summary['operations']['signals']['Inactive accounts']), 'ri-user-off-line'],
    ]);
@endphp

<section class="analytics-band" aria-labelledby="analyticsHeading">
    <div class="analytics-band__head">
        <div>
            <span class="dashboard-eyebrow">Trends</span>
            <h2 id="analyticsHeading" class="card-title">System analytics</h2>
        </div>
        <nav class="range-tabs" aria-label="Reporting window">
            @foreach(\App\Services\Reporting\AdminDashboardAnalyticsService::RANGES as $option)
                <a
                    href="{{ route('admin.dashboard', array_merge(request()->except('range'), ['range' => $option])) }}"
                    class="range-tabs__link {{ $selected === $option ? 'is-active' : '' }}"
                    @if($selected === $option) aria-current="page" @endif
                >{{ $option }}d</a>
            @endforeach
        </nav>
    </div>

    <p class="analytics-band__note">
        <strong>{{ $summary['range']['label'] }}</strong>
        · {{ \Illuminate\Support\Carbon::parse($summary['range']['start'])->format('M j') }}–{{ \Illuminate\Support\Carbon::parse($summary['range']['end'])->format('M j, Y') }}
        · recorded activity only, not a claim about people present
    </p>

    <div class="chart-grid chart-grid--compact">
        <article class="card chart-card">
            <div class="chart-card__head">
                <h3>Attendance per day</h3>
                <span class="chart-card__total">{{ number_format($summary['attendance']['records']) }}</span>
            </div>
            @if($hasAttendance)
                <div class="chart-surface"><canvas id="attendanceTrendChart" role="img" aria-label="Attendance outcomes per day for the {{ strtolower($summary['range']['label']) }}."></canvas></div>
                <dl class="chart-data-fallback">
                    <div><dt>Present</dt><dd>{{ number_format($summary['attendance']['breakdown']['Present']) }}</dd></div>
                    <div><dt>Late</dt><dd>{{ number_format($summary['attendance']['breakdown']['Late']) }}</dd></div>
                    <div><dt>Absent</dt><dd>{{ number_format($summary['attendance']['breakdown']['Absent']) }}</dd></div>
                </dl>
            @else
                <div class="chart-blank">No attendance recorded in this period</div>
            @endif
        </article>

        <article class="card chart-card">
            <div class="chart-card__head">
                <h3>Verification per day</h3>
                <span class="chart-card__total">{{ number_format($summary['verification']['total']) }}</span>
            </div>
            @if($hasVerification)
                <div class="chart-surface"><canvas id="verificationTrendChart" role="img" aria-label="Verification outcomes per day for the {{ strtolower($summary['range']['label']) }}."></canvas></div>
                <dl class="chart-data-fallback">
                    <div><dt>Accepted</dt><dd>{{ number_format($summary['verification']['outcomes']['Accepted']) }}</dd></div>
                    <div><dt>Rejected</dt><dd>{{ number_format($summary['verification']['outcomes']['Rejected']) }}</dd></div>
                    <div><dt>Error</dt><dd>{{ number_format($summary['verification']['outcomes']['Error']) }}</dd></div>
                </dl>
            @else
                <div class="chart-blank">No verification activity in this period</div>
            @endif
        </article>

        <article class="card chart-card">
            <div class="chart-card__head">
                <h3>Entry evidence</h3>
                <span class="chart-card__total">{{ number_format($entryEvidenceOutcomes->sum()) }} logged</span>
            </div>
            @if($entryEvidenceOutcomes->sum() > 0)
                <div class="chart-surface"><canvas id="evidenceDoughnutChart" role="img" aria-label="Camera B entry evidence outcomes for the {{ strtolower($summary['range']['label']) }}."></canvas></div>
                <dl class="chart-data-fallback">
                    @foreach($entryEvidenceOutcomes as $label => $count)
                        <div><dt>{{ $label }}</dt><dd>{{ number_format($count) }}</dd></div>
                    @endforeach
                </dl>
            @else
                <div class="chart-blank">No entry evidence recorded in this period</div>
            @endif
        </article>
    </div>

    <ul class="signal-strip">
        @foreach($signals as [$label, $value, $icon])
            <li><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span><strong>{{ $value }}</strong></li>
        @endforeach
    </ul>
</section>

@once
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
    (function () {
        var data = {!! json_encode([
            'attendance' => ['labels' => $attendanceLabels, 'present' => $presentSeries, 'late' => $lateSeries, 'absent' => $absentSeries],
            'verification' => ['labels' => $verifyLabels, 'accepted' => $acceptedSeries, 'rejected' => $rejectedSeries, 'error' => $errorSeries],
            'evidence' => [
                'labels' => $entryEvidenceOutcomes->keys()->all(),
                'values' => $entryEvidenceOutcomes->values()->all(),
            ],
        ], JSON_THROW_ON_ERROR) !!};

        if (typeof Chart === 'undefined') {
            return;
        }

        var ink = '#4a5a53';
        var grid = 'rgba(15, 38, 31, .08)';
        Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
        Chart.defaults.font.size = 10;
        Chart.defaults.color = ink;

        var legend = {
            display: true,
            position: 'bottom',
            labels: { boxWidth: 8, boxHeight: 8, usePointStyle: true, padding: 9, font: { size: 10 } },
        };

        /**
         * `id` is the canvas element and `key` is the slice of the payload it
         * reads. They are passed separately because the two names differ, and
         * looking the payload up by canvas id silently yields undefined.
         */
        function chart(id, key, type, datasets, options) {
            var canvas = document.getElementById(id);
            if (!canvas || !data[key]) {
                return;
            }
            new Chart(canvas, {
                type: type,
                data: { labels: data[key].labels, datasets: datasets },
                options: Object.assign({
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'index', intersect: false },
                }, options),
            });
        }

        /** Stacked columns: discrete counts per day, height reads as volume. */
        chart('attendanceTrendChart', 'attendance', 'bar', [
            { label: 'Present', data: data.attendance.present, backgroundColor: '#0a8a62', stack: 'a', borderRadius: 2 },
            { label: 'Late', data: data.attendance.late, backgroundColor: '#e0a53f', stack: 'a' },
            { label: 'Absent', data: data.attendance.absent, backgroundColor: '#c3cfca', stack: 'a' },
        ], {
            legend: legend,
            scales: {
                x: { stacked: true, grid: { display: false }, ticks: { color: ink, maxRotation: 0, autoSkipPadding: 14 } },
                y: { stacked: true, beginAtZero: true, grid: { color: grid }, ticks: { color: ink, precision: 0, maxTicksLimit: 3 } },
            },
        });

        /** Unfilled lines: the shape of each outcome matters more than its share. */
        chart('verificationTrendChart', 'verification', 'line', [
            { label: 'Accepted', data: data.verification.accepted, borderColor: '#0a8a62', backgroundColor: '#0a8a62', tension: .32, borderWidth: 1.8, pointRadius: 0, pointHoverRadius: 3 },
            { label: 'Rejected', data: data.verification.rejected, borderColor: '#c0392b', backgroundColor: '#c0392b', tension: .32, borderWidth: 1.8, pointRadius: 0, pointHoverRadius: 3 },
            { label: 'Error', data: data.verification.error, borderColor: '#d58b20', backgroundColor: '#d58b20', tension: .32, borderWidth: 1.8, borderDash: [3, 2], pointRadius: 0, pointHoverRadius: 3 },
        ], {
            legend: legend,
            scales: {
                x: { grid: { display: false }, ticks: { color: ink, maxRotation: 0, autoSkipPadding: 14 } },
                y: { beginAtZero: true, grid: { color: grid }, ticks: { color: ink, precision: 0, maxTicksLimit: 3 } },
            },
        });

        /**
         * Doughnut: one part-to-whole total, so no axes are drawn. Occupancy is
         * reported as text in the signal strip rather than as a fourth chart,
         * which keeps this row to one bar, one line, and one ring.
         */
        chart('evidenceDoughnutChart', 'evidence', 'doughnut', [
            {
                label: 'Entry evidence',
                data: data.evidence.values,
                backgroundColor: ['#0a8a62', '#c0392b', '#3a7fc1', '#c3cfca'],
                borderWidth: 0,
            },
        ], {
            cutout: '62%',
            legend: legend,
            scales: {},
        });
    })();
    </script>
@endonce
