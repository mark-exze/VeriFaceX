@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Reports - VeriFaceX')
@section('header-icon', 'ri-bar-chart-box-line')
@section('header-section', 'Insights')
@section('header-page', 'Reports')
@section('content')
@include('admin.partials.teaching-navigation')
<div class="report-page">
    <x-page-hero kicker="Schedule audit trail" title="Schedule Activity Reports" summary="Review barcode scans, face verification, attendance, room entries and exits, and alerts recorded during your assigned classes." icon="ri-bar-chart-box-line" id="reportsPageTitle" class="schedule-report-hero">
        <div class="report-actions no-print" role="group" aria-label="Report actions">
            <a class="btn btn-primary" href="{{ route(auth()->user()->teachingRoutePrefix().'reports.semester', $filters) }}" data-full-navigation><i class="ri-file-excel-line" aria-hidden="true"></i> View Semester Attendance Summary</a>
            <a class="btn btn-primary" href="{{ route(auth()->user()->teachingRoutePrefix().'reports.csv', $filters + ['format' => 'summary']) }}" data-full-navigation title="Export all matching student summary records"><i class="ri-file-excel-line"></i> Download Student Summary</a>
            <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'reports.csv', $filters) }}" data-full-navigation title="Export all matching activity records"><i class="ri-file-excel-line"></i> Download Activity Log</a>
            <button type="button" class="btn btn-primary" onclick="window.print()" title="Print the current timeline page"><i class="ri-printer-line"></i> Print This Page</button>
        </div>
    </x-page-hero>


    @include('instructor.partials.report-filters', ['reportRoute' => auth()->user()->teachingRoutePrefix().'reports', 'summaryMode' => false])

    <p class="report-retention">Recent reports cover the last {{ $retentionMonths }} months. Older attendance records remain accessible through the Report Archive. No records are automatically deleted.</p>
    <div class="report-overview">
        <section class="activity-metrics" aria-label="Attendance workflow summary">
            <article class="activity-metric metric-attendance">
                <h2>Attendance outcomes</h2>
                <strong>{{ $summary['Attendance'] }}</strong>
                <small>{{ $attendanceOutcomes->get('Present', 0) }} present &middot; {{ $attendanceOutcomes->get('Late', 0) }} late &middot; {{ $attendanceOutcomes->get('Absent', 0) }} absent</small>
            </article>
            <article class="activity-metric metric-face">
                <h2>Identity checks</h2>
                <strong>{{ $summary['Barcode Scans'] + $summary['Face Checks'] }}</strong>
                <small>{{ $summary['Barcode Scans'] }} barcode scans &middot; {{ $summary['Face Checks'] }} face checks</small>
            </article>
            <article class="activity-metric metric-entry">
                <h2>Room crossings</h2>
                <strong>{{ $summary['Entries / Exits'] }}</strong>
                <small>Entries / exits</small>
            </article>
            <article class="activity-metric metric-alert">
                <h2>Alerts</h2>
                <strong>{{ $summary['Alerts'] }}</strong>
                <small>Rejected or review-needed events</small>
            </article>
        </section>
        <section class="card activity-chart no-print">
            <div class="section-heading"><div><span>Activity volume</span><h2>Events by Day</h2></div><strong>{{ $matchingEventCount }} matching {{ \Illuminate\Support\Str::plural('event', $matchingEventCount) }}</strong></div>
            @if($matchingEventCount === 0)
                <div class="report-empty"><i class="ri-bar-chart-line"></i><strong>No events match these filters</strong><span>Try a wider date range, more offerings, or All results.</span></div>
            @else
                @php
                    $dailyTotals = $chartData['labels']->map(fn ($date, $index) => $chartData['datasets']->sum(fn ($series) => $series['data'][$index]));
                    $step = max(1, (int) ceil($dailyTotals->max() / 4));
                    $series = $chartData['datasets']->filter(fn ($item) => $item['data']->sum() > 0);
                    $colors = ['#087a55', '#4f77d4', '#8752ae', '#087f89', '#a96512', '#cf424b'];
                @endphp
                <figure class="report-activity-plot">
                    <figcaption>Recorded events per day, by activity type</figcaption>
                    <div class="report-plot">
                        <div class="report-plot-scale" aria-hidden="true">
                            @for($tick = 4; $tick >= 0; $tick--)
                                <span>{{ number_format($tick * $step) }}</span>
                            @endfor
                        </div>
                        <div class="report-plot-scroll">
                            <div class="report-plot-days">
                                @foreach($chartData['labels'] as $index => $date)
                                    <div class="report-plot-day">
                                        <div class="report-plot-stack" tabindex="0" role="img"
                                            aria-label="{{ $date }}: {{ $dailyTotals[$index] }} events. {{ $series->map(fn ($item) => $item['label'].': '.$item['data'][$index])->implode(', ') }}"
                                            title="{{ $series->map(fn ($item) => $item['label'].': '.$item['data'][$index])->implode(', ') }}">
                                            @foreach($series as $key => $item)
                                                @if($item['data'][$index] > 0)
                                                    <span style="height:{{ 100 * $item['data'][$index] / (4 * $step) }}%;background:{{ $colors[$key] }}"></span>
                                                @endif
                                            @endforeach
                                        </div>
                                        <time datetime="{{ $date }}">{{ \Illuminate\Support\Carbon::parse($date)->format('M j') }}</time>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <ul class="report-plot-legend">
                        @foreach($series as $key => $item)
                            <li><span style="background:{{ $colors[$key] }}" aria-hidden="true"></span>{{ $item['label'] }}</li>
                        @endforeach
                    </ul>
                </figure>
            @endif
        </section>
    </div>

    <section class="card activity-log">
        <div class="section-heading"><div><span>Unified audit trail</span><h2>Schedule Activity Timeline</h2></div><strong>{{ $timeline->firstItem() ?? 0 }}&ndash;{{ $timeline->lastItem() ?? 0 }} of {{ number_format($matchingEventCount) }}</strong></div>
        <div class="table-container" role="region" tabindex="0" aria-label="Schedule activity timeline table">
            <table class="activity-table" aria-label="Schedule activity timeline">
                <thead><tr><th scope="col">Date &amp; Time</th><th scope="col">Student</th><th scope="col">Course / Room</th><th scope="col">Activity</th><th scope="col">Result</th></tr></thead>
                <tbody>
                @forelse($events as $event)
                    <tr class="{{ $event['level'] === 'alert' ? 'event-alert-row' : '' }}">
                        <td><strong>{{ $event['occurred_at']->timezone(config('attendance.schedule_timezone'))->format('M j, Y') }}</strong><small>{{ $event['occurred_at']->timezone(config('attendance.schedule_timezone'))->format('g:i:s A') }}</small></td>
                        <td>@if($event['student_id'])<strong class="table-primary">{{ $event['student_name'] }}</strong><small class="table-secondary">{{ $event['student_id'] }}</small>@else<span class="system-subject">No student linked</span>@endif</td>
                        <td><strong class="table-primary">{{ $event['course_code'] }} &middot; {{ $event['section'] }}</strong><small class="table-secondary">{{ $event['room'] }}</small></td>
                        <td><span class="activity-kind activity-kind-{{ $event['kind'] }}"><i class="{{ $event['icon'] }}"></i>{{ $event['kind_label'] }}</span><details class="table-row-details"><summary aria-haspopup="dialog">Details</summary><div class="report-event-detail">
                            <h3>{{ $event['title'] }}</h3>
                            <p>{{ $event['detail'] }}</p>
                            <dl>
                                <div><dt>Result</dt><dd><span class="event-result event-result-{{ $event['level'] }}">{{ $event['result'] }}</span></dd></div>
                                <div><dt>Time ({{ config('attendance.schedule_timezone') }})</dt><dd>{{ $event['occurred_at']->timezone(config('attendance.schedule_timezone'))->format('M j, Y · g:i:s A') }}</dd></div>
                                <div><dt>Course and section</dt><dd>{{ $event['course_code'] }} · {{ $event['section'] }}</dd></div>
                                <div><dt>Room</dt><dd>{{ $event['room'] }}</dd></div>
                                <div class="report-detail-student"><dt>Student</dt><dd>{{ $event['student_id'] ? $event['student_name'].' ('.$event['student_id'].')' : 'No student linked' }}</dd></div>
                            </dl>
                        </div></details></td>
                        <td><span class="event-result event-result-{{ $event['level'] }}"><i class="{{ $event['level'] === 'alert' ? 'ri-alarm-warning-fill' : 'ri-checkbox-blank-circle-fill' }}"></i>{{ $event['result'] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="report-empty"><i class="ri-file-search-line"></i><strong>No matching timeline events</strong><span>Try changing the date, course, activity, result, or search filters.</span></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="no-print">{{ $timeline->withQueryString()->links() }}</div>
    </section>

</div>
@endsection
@section('extra-scripts')

<script>
    (() => {
        document.querySelectorAll('[data-report-picker]').forEach(picker => {
            const options = [...picker.querySelectorAll('input[name]')];
            const summary = picker.querySelector('[data-offering-count]');
            const groups = [...picker.querySelectorAll('[data-offering-group]')].map(group => ({
                parent: group.querySelector('[data-select-group]'),
                children: [...group.querySelectorAll('input[name="offering_ids[]"]')],
            }));
            const sync = () => {
                const selected = options.filter(option => option.checked).length;
                summary.textContent = selected ? selected + ' selected' : picker.dataset.empty;
                groups.forEach(({ parent, children }) => {
                    const checked = children.filter(child => child.checked).length;
                    parent.checked = checked === children.length;
                    parent.indeterminate = checked > 0 && checked < children.length;
                });
            };
            groups.forEach(({ parent, children }) => {
                parent.closest('label').hidden = false;
                parent.addEventListener('change', () => children.forEach(child => { child.checked = parent.checked; }));
            });
            picker.addEventListener('change', sync);
            sync();
        });
    })();
</script>
@endsection
@section('extra-styles')
@include('instructor.partials.report-styles')

@endsection
