@extends('layouts.admin')

@section('page-title', 'Reports - VeriFaceX')
@section('header-icon', 'ri-file-chart-line')
@section('header-section', 'Reporting')
@section('header-page', 'Reports')

@section('content')
@php
    $activeReportName = match($reportType) { 'audit' => 'System Audit Trail', 'sessions' => 'Session / Occupancy Report', default => 'Attendance Report' };
    $appliedFilterSummary = collect([
        'Period' => $periodLabel,
        'Course' => isset($filters['course_id']) ? $courses->firstWhere('course_id', $filters['course_id'])?->course_code : null,
        'Offering' => isset($filters['offering_id']) ? $offerings->firstWhere('offering_id', $filters['offering_id'])?->course?->course_code.' #'.$filters['offering_id'] : null,
        'Instructor' => isset($filters['instructor_id']) ? $instructors->firstWhere('user_id', $filters['instructor_id'])?->full_name : null,
        'Student' => isset($filters['student_id']) ? $students->firstWhere('user_id', $filters['student_id'])?->full_name : null,
        'Attendance Status' => $filters['attendance_status'] ?? null,
        'Attendance Method' => isset($filters['attendance_method']) ? str($filters['attendance_method'])->replace('_', ' ')->title() : null,
        'Session Status' => isset($filters['session_status']) ? ucfirst($filters['session_status']) : null,
        'Category' => isset($filters['audit_category']) ? ($auditCategories[$filters['audit_category']] ?? null) : null,
        'User' => isset($filters['audit_user_id']) ? $auditUsers->firstWhere('user_id', $filters['audit_user_id'])?->full_name : null,
        'Action' => $filters['audit_action'] ?? null,
        'Search' => $filters['audit_search'] ?? null,
    ])->filter(fn ($value) => filled($value));
    $metricTone = function (string $label): string {
        $label = strtolower($label);

        return match (true) {
            str_contains($label, 'absent'), str_contains($label, 'mismatch'), str_contains($label, 'anomal'), str_contains($label, 'reject'), str_contains($label, 'error') => 'attention',
            str_contains($label, 'present'), str_contains($label, 'matching'), str_contains($label, 'accepted') => 'positive',
            default => 'neutral',
        };
    };
    $reportIcon = match($reportType) { 'sessions' => 'ri-door-open-line', 'audit' => 'ri-shield-check-line', default => 'ri-calendar-check-line' };
@endphp
<div class="report-page">
    <x-page-hero kicker="Reporting" title="VeriFaceX Reports" summary="{{ $activeReportName }}" icon="{{ $reportIcon }}" id="reportPageTitle">
        <button type="button" class="btn btn-primary no-print" onclick="window.print()"><i class="ri-printer-line" aria-hidden="true"></i> Print This Page</button>
    </x-page-hero>
    <nav class="report-tabs no-print" aria-label="Report type">
        <a class="{{ $reportType === 'attendance' ? 'active' : '' }}" href="{{ route('admin.reports', ['report' => 'attendance']) }}" @if($reportType === 'attendance') aria-current="page" @endif><i class="ri-calendar-check-line" aria-hidden="true"></i> Attendance Report</a>
        <a class="{{ $reportType === 'sessions' ? 'active' : '' }}" href="{{ route('admin.reports', ['report' => 'sessions']) }}" @if($reportType === 'sessions') aria-current="page" @endif><i class="ri-door-open-line" aria-hidden="true"></i> Session / Occupancy Report</a>
        <a class="{{ $reportType === 'audit' ? 'active' : '' }}" href="{{ route('admin.reports', ['report' => 'audit']) }}" @if($reportType === 'audit') aria-current="page" @endif><i class="ri-shield-check-line" aria-hidden="true"></i> System Audit Trail</a>
    </nav>
<div class="report-content report-content--{{ $reportType }}">
<section class="report-metrics" aria-label="{{ $activeReportName }} summary">
@foreach($metrics as $label => $count)<article class="metric-card metric-card--{{ $metricTone($label) }}"><strong>{{ number_format($count) }}</strong><span>{{ $label }}</span></article>@endforeach
</section>


    <x-filter-panel :active="request()->anyFilled(['date_from', 'date_to', 'audit_category', 'audit_action', 'audit_user_id', 'course_id', 'offering_id', 'instructor_id', 'student_id', 'attendance_status', 'attendance_method', 'session_status'])" class="no-print">
    @if($reportType === 'audit')
        <x-slot:search>
            <label><span>Search activity</span><span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input class="form-input" type="search" name="audit_search" form="admin-report-filters" value="{{ $filters['audit_search'] ?? '' }}" maxlength="100" placeholder="Action, person, course, room, or result"></span></label>
        </x-slot:search>
    @endif
    <div class="card filter-card no-print">
        <form data-dependent-filters="{{ $reportType === 'attendance' ? 'report-attendance' : ($reportType === 'sessions' ? 'report-sessions' : 'audit') }}" data-filter-url="{{ route('filters.options') }}" id="admin-report-filters" method="GET" action="{{ route('admin.reports') }}" class="filter-grid">
            <input type="hidden" name="report" value="{{ $reportType }}">
            <label>Date From<input class="form-input" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label>
            <label>Date To<input class="form-input" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label>
            @if($reportType === 'audit')
                <label>Category<select class="form-input" name="audit_category"><option value="">All categories</option>@foreach($auditCategories as $value => $label)<option value="{{ $value }}" @selected(($filters['audit_category'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
                <label>Action<input class="form-input" name="audit_action" value="{{ $filters['audit_action'] ?? '' }}" maxlength="100" placeholder="e.g. login or verification"></label>
                <label>User<select class="form-input" name="audit_user_id"><option value="">All users and automated events</option>@foreach($auditUsers as $auditUser)<option value="{{ $auditUser->user_id }}" @selected((string) ($filters['audit_user_id'] ?? '') === (string) $auditUser->user_id)>{{ $auditUser->full_name }} · {{ $auditUser->role }}</option>@endforeach</select></label>
            @else
            <label>Course<select class="form-input" name="course_id"><option value="">All courses</option>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) ($filters['course_id'] ?? '') === (string) $course->course_id)>{{ $course->course_code }} — {{ $course->course_title }}</option>@endforeach</select></label>
            <label>Offering<select class="form-input" name="offering_id"><option value="">All offerings</option>@foreach($offerings as $offering)<option value="{{ $offering->offering_id }}" @selected((string) ($filters['offering_id'] ?? '') === (string) $offering->offering_id)>{{ $offering->course->course_code }} · {{ $offering->semester }} {{ $offering->academic_year }}{{ $offering->section ? ' · '.$offering->section->display_name : '' }}</option>@endforeach</select></label>
            <label>Instructor<select class="form-input" name="instructor_id"><option value="">All instructors</option>@foreach($instructors as $instructor)<option value="{{ $instructor->user_id }}" @selected((string) ($filters['instructor_id'] ?? '') === (string) $instructor->user_id)>{{ $instructor->university_id }} — {{ $instructor->full_name }}</option>@endforeach</select></label>
            <label>Student<select class="form-input" name="student_id"><option value="">All students</option>@foreach($students as $student)<option value="{{ $student->user_id }}" @selected((string) ($filters['student_id'] ?? '') === (string) $student->user_id)>{{ $student->university_id }} — {{ $student->full_name }}</option>@endforeach</select></label>
            @if($reportType === 'attendance')
                <label>Status<select class="form-input" name="attendance_status"><option value="">All statuses</option>@foreach($attendanceStatuses as $status)<option value="{{ $status->status_name }}" @selected(($filters['attendance_status'] ?? '') === $status->status_name)>{{ $status->status_name }}</option>@endforeach</select></label>
                <label>Method<select class="form-input" name="attendance_method"><option value="">All methods</option>@foreach($attendanceMethods as $method)<option value="{{ $method->value }}" @selected(($filters['attendance_method'] ?? '') === $method->value)>{{ str($method->value)->replace('_', ' ')->title() }}</option>@endforeach</select></label>
            @elseif($reportType === 'sessions')
                <label>Session Status<select class="form-input" name="session_status"><option value="">All statuses</option>@foreach(['scheduled','open','closed','cancelled'] as $status)<option value="{{ $status }}" @selected(($filters['session_status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
            @endif
            @endif
            <div class="filter-actions"><button class="btn btn-primary">Apply Filters</button><a class="btn btn-secondary" href="{{ route('admin.reports', ['report' => $reportType]) }}">Reset</a></div>
        </form>
    </div>
    </x-filter-panel>

    @if($appliedFilterSummary->isNotEmpty())
    <div class="report-applied no-print">
        <span class="report-applied-label"><i class="ri-filter-check-line" aria-hidden="true"></i> Applied</span>
        <span class="report-applied-chips">
            @foreach($appliedFilterSummary as $chipLabel => $chipValue)<span class="report-chip">{{ $chipLabel }}: <strong>{{ $chipValue }}</strong></span>@endforeach
        </span>
        <a class="report-applied-clear" href="{{ route('admin.reports', ['report' => $reportType]) }}">Clear All</a>
    </div>
    @endif
    <div class="print-filter-summary">Period: {{ $periodLabel }} · Generated: {{ $generatedAt->format('M j, Y g:i A') }} · Applied filters: {{ $appliedFilterSummary->map(fn ($value, $label) => $label.': '.$value)->implode(' · ') ?: 'None' }}</div>

    @php($reportRows = match($reportType) { 'audit' => $auditEvents, 'sessions' => $sessions, default => $attendanceRecords })
    <p class="report-scope">Showing {{ $reportRows->firstItem() ?? 0 }}&ndash;{{ $reportRows->lastItem() ?? 0 }} of {{ number_format($reportRows->total()) }} matching records. Page {{ $reportRows->currentPage() }} of {{ $reportRows->lastPage() }}. Print includes this page only. Timestamps: {{ config('app.timezone') }}. Summary totals cover all matching records unless labeled "on this page".</p>




    @if($reportType === 'attendance')
        <div class="card report-table-card">
            <div class="card-header">
                <div><span class="report-eyebrow">Attendance</span><h2 class="card-title">Attendance Records</h2><p>One row per recorded attendance outcome, newest first.</p></div>
                <span class="report-total">{{ number_format($attendanceRecords->total()) }} {{ Str::plural('record', $attendanceRecords->total()) }}</span>
            </div>

<div class="table-container" role="region" tabindex="0" aria-label="Attendance report table"><table class="report-table" aria-label="Attendance report">
                <thead><tr><th scope="col">Student</th><th scope="col">Course / Section</th><th scope="col">Session</th><th scope="col">Status / Method</th><th scope="col">Check-in</th></tr></thead>
                <tbody>@forelse($attendanceRecords as $record)<tr>
                    <td><strong class="table-primary">{{ $record->user->full_name }}</strong><span class="table-secondary">{{ $record->user->university_id }}</span></td>
                    <td><strong class="table-primary">{{ $record->session->offering->course->course_code }}</strong><span class="table-secondary">{{ $record->session->offering->section?->display_name ?? 'No section' }}</span><details class="table-row-details"><summary aria-haspopup="dialog" data-detail-title="Attendance report details">Details</summary><dl><dt>Course</dt><dd>{{ $record->session->offering->course->course_title }}</dd><dt>Instructor</dt><dd>{{ $record->session->offering->instructor->full_name }}</dd></dl></details></td>
                    <td><strong class="table-primary">{{ $record->session->session_date->format('M j, Y') }}</strong><span class="table-secondary">{{ $record->session->room->room_name }}</span></td>
                    <td><span class="status-badge {{ match(strtolower($record->status->status_name)) { 'present' => 'status-present', 'late' => 'status-late', 'absent' => 'status-absent', 'excused' => 'status-excused', default => 'status-info' } }}">{{ $record->status->status_name }}</span><span class="table-secondary">{{ str($record->attendance_method->value)->replace('_', ' ')->title() }}</span></td>
                    <td>@if($record->check_in_at)<strong class="table-primary">{{ $record->check_in_at->format('g:i A') }}</strong><span class="table-secondary">{{ $record->check_in_at->format('M j, Y') }}</span>@else<span class="table-secondary">Not recorded</span>@endif</td>
                </tr>@empty<tr><td colspan="5" class="empty-state empty-state--stacked"><i class="ri-calendar-check-line" aria-hidden="true"></i><strong>No attendance records match these filters.</strong><span>Widen the date range or clear the course, offering, and status filters.</span></td></tr>@endforelse</tbody>
            </table></div>
            <div class="no-print">{{ $attendanceRecords->withQueryString()->links() }}</div>
        </div>
    @elseif($reportType === 'sessions')
        <div class="report-note"><i class="ri-alert-line" aria-hidden="true"></i><span><strong>Possible Entry Anomaly</strong> indicates a count/time discrepancy requiring review. It does not identify a person or prove tailgating.</span></div>
        <p class="report-note">Missing occupancy evidence is not a confirmed mismatch. Possible anomalies are count-based indicators for review; they do not identify a person or prove misconduct.</p>
        <div class="card report-table-card">
            <div class="card-header">
                <div><span class="report-eyebrow">Entry / Exit</span><h2 class="card-title">Session and Occupancy Summary</h2><p>Attendance totals compared against recorded room occupancy for each session.</p></div>
                <span class="report-total">{{ number_format($sessions->total()) }} {{ Str::plural('session', $sessions->total()) }}</span>
            </div>
            <div class="table-container" role="region" tabindex="0" aria-label="Session and occupancy report table"><table class="report-table session-table" aria-label="Session and occupancy report">
                <thead><tr><th scope="col">Course / Section</th><th scope="col">Session / Schedule</th><th scope="col">Attendance</th><th scope="col">Occupancy</th><th scope="col">Review</th></tr></thead>
                <tbody>@forelse($sessions as $session)
                    @php($summary = $sessionSummaries[$session->session_id])
                    @php($comparison = $sessionComparisons[$session->session_id])
                    @php($indicator = $sessionEntryIndicators[$session->session_id])
                    @php($comparisonLabel = match($comparison['status']) {'match' => 'Match', 'mismatch' => 'Mismatch', default => 'No Occupancy Data'})
                    @php($entryLabel = match($indicator['status']) {'clear' => 'Clear', 'pending_correlation' => 'Pending Attendance Verification', 'possible_entry_anomaly' => 'Possible Entry Anomaly', default => 'No Occupancy Data'})
                    <tr>
                        <td><strong class="table-primary">{{ $session->offering->course->course_code }}</strong><span class="table-secondary">{{ $session->offering->section?->display_name ?? 'No section' }}</span><span class="table-secondary">{{ $session->room->room_name }}</span><details class="table-row-details"><summary aria-haspopup="dialog">Details</summary><dl><dt>Course</dt><dd>{{ $session->offering->course->course_title }}</dd><dt>Instructor</dt><dd>{{ $session->offering->instructor->full_name }}</dd></dl></details></td>
                        <td><strong class="table-primary">{{ $session->session_date->format('M j, Y') }}</strong><span class="status-badge {{ match($session->status) { 'open' => 'status-open', 'closed' => 'status-closed', 'cancelled' => 'status-cancelled', 'scheduled' => 'status-scheduled', default => 'status-info' } }}">{{ ucfirst($session->status) }}</span><span class="table-secondary">{{ $session->schedule ? $session->schedule->day_of_week.' '.$session->schedule->start_time.'–'.$session->schedule->end_time : 'Unscheduled' }}</span></td>
                        <td><strong class="table-primary">Total: {{ $session->attendance_records_count }}</strong><span class="table-secondary">Present: {{ $session->present_count }} · Late: {{ $session->late_count }}</span></td>
                        <td><span class="table-secondary">{{ $session->status === 'open' ? 'Current Occupancy' : 'Last Recorded Occupancy' }}</span><strong class="table-primary">{{ $summary['has_occupancy_data'] ? $summary['current_occupancy'] : 'No Occupancy Data' }}</strong><span class="table-secondary">IN {{ $summary['total_entries'] }} · OUT {{ $summary['total_exits'] }}</span></td>
                        <td><details class="table-row-details"><summary aria-haspopup="dialog" data-detail-title="Session / occupancy review">Review details</summary><div><h3>Session information</h3><dl><dt>Date</dt><dd>{{ $session->session_date->format('M j, Y') }}</dd><dt>Room</dt><dd>{{ $session->room->room_name }}</dd></dl><h3>Attendance summary</h3><dl><dt>Total</dt><dd>{{ $session->attendance_records_count }}</dd><dt>Present / Late</dt><dd>{{ $session->present_count }} / {{ $session->late_count }}</dd></dl>@if($summary['has_occupancy_data'])<h3>Occupancy summary</h3><dl><dt>Recorded occupancy</dt><dd>{{ $summary['current_occupancy'] }}</dd><dt>Entries / Exits</dt><dd>{{ $summary['total_entries'] }} / {{ $summary['total_exits'] }}</dd></dl>@else<p>Occupancy evidence unavailable.</p>@endif<h3>Review notes</h3><p>Count differences require review and do not prove misconduct.</p><p><span class="status-badge {{ match($comparison['status']) { 'match' => 'status-active', 'mismatch' => 'status-warning', default => 'status-info' } }}">{{ $comparisonLabel }}</span></p><p class="table-secondary">{{ $session->status === 'open' ? 'Current Difference' : 'Final Difference' }}: {{ $comparison['difference'] === null ? 'Unavailable' : ($comparison['difference'] > 0 ? '+'.$comparison['difference'] : $comparison['difference']) }}</p><div class="table-review-entry"><span class="table-review-entry-label">Entry Status</span><span class="status-badge {{ match($indicator['status']) { 'clear' => 'status-active', 'pending_correlation', 'possible_entry_anomaly' => 'status-warning', default => 'status-info' } }}">{{ $entryLabel }}</span></div></div></details></td>
                    </tr>
                @empty<tr><td colspan="5" class="empty-state empty-state--stacked"><i class="ri-shield-check-line" aria-hidden="true"></i><strong>No sessions match these filters.</strong><span>Widen the date range or clear the course, offering, and status filters.</span></td></tr>@endforelse</tbody>
            </table></div>
            <div class="no-print">{{ $sessions->withQueryString()->links() }}</div>
        </div>
    @else
        <div class="report-note audit-note"><i class="ri-information-line" aria-hidden="true"></i><span>This trail records security-relevant and operational activity. Passwords, barcode values, face descriptors, and raw biometric data are never displayed here.</span></div>

<div class="card report-table-card audit-card">


            <div class="card-header">
                <div><span class="report-eyebrow">Operational history</span><h2 class="card-title">System Activity</h2><p>Security-relevant and operational events, newest first.</p></div>
                <span class="report-total">{{ number_format($auditEvents->total()) }} {{ Str::plural('event', $auditEvents->total()) }}</span>
            </div>
                        <div class="table-container" role="region" tabindex="0" aria-label="System audit trail table"><table class="report-table audit-table" aria-label="System audit trail">
                <thead><tr><th scope="col">Date / Time</th><th scope="col">Activity</th><th scope="col">Actor</th><th scope="col">Subject / Context</th><th scope="col">Result</th></tr></thead>
                <tbody>@forelse($auditEvents as $event)<tr>
                    <td><span class="report-card-time"><strong>{{ $event['occurred_at']->format('M j, Y') }}</strong><span>{{ $event['occurred_at']->format('g:i:s A') }}</span></span></td>
                    <td><strong class="table-primary">{{ $event['action'] }}</strong><div class="table-meta"><span class="report-category report-category--{{ $event['category'] }}"><i class="{{ $event['icon'] }}" aria-hidden="true"></i>{{ $event['category_label'] }}</span></div></td>
                    <td><strong class="table-primary">{{ $event['actor_name'] }}</strong><span class="table-secondary">{{ $event['actor_role'] }}</span></td>
                    <td><span class="table-primary">{{ $event['subject'] }}</span><details class="table-row-details"><summary aria-haspopup="dialog" data-detail-title="System audit trail details">Details</summary><dl><dt>Date and time</dt><dd>{{ $event['occurred_at']->format('M j, Y g:i:s A') }}</dd><dt>Activity</dt><dd>{{ $event['action'] ?: 'Unavailable' }}</dd><dt>Performed by</dt><dd>{{ $event['actor_name'] ?: 'Unavailable' }}</dd><dt>Related record / context</dt><dd>{{ $event['subject'] ?: 'Unavailable' }} · {{ $event['context'] ?: 'Unavailable' }}</dd><dt>Result</dt><dd><span class="status-badge {{ match(strtolower($event['result'])) { 'accepted', 'completed' => 'status-active', 'rejected', 'error' => 'status-inactive', 'review' => 'status-warning', default => 'status-info' } }}">{{ $event['result'] ?: 'Unavailable' }}</span></dd></dl></details></td>
                    <td><span class="status-badge {{ match(strtolower($event['result'])) { 'accepted', 'completed' => 'status-active', 'rejected', 'error' => 'status-inactive', 'review' => 'status-warning', default => 'status-info' } }}">{{ $event['result'] }}</span></td>
                </tr>@empty<tr><td colspan="5" class="empty-state empty-state--stacked"><i class="ri-shield-check-line" aria-hidden="true"></i><strong>No system activity matches these filters.</strong><span>Try a wider date range or clear the category and search filters.</span></td></tr>@endforelse</tbody>
            </table></div>
            <div class="no-print">{{ $auditEvents->withQueryString()->links() }}</div>
        </div>
    @endif
</div>
</div>
@endsection

@section('extra-styles')
@vite('resources/css/admin-reports.css')
@endsection
