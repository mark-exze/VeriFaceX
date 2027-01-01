@extends('layouts.admin')

@section('page-title', 'Attendance Logs - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Attendance Logs')
@section('header-icon', 'ri-file-list-line')

@section('content')
<x-page-hero kicker="Monitoring & Records" title="Attendance Logs" summary="Review recorded attendance outcomes by student, course, status, and date." icon="ri-file-list-line" id="attendanceLogsPageTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">
<section class="monitoring-metrics" aria-label="Attendance summary">
@foreach($summary as $label => $count)<x-monitoring-metric :label="$label" :value="$count" icon="ri-calendar-check-line" :tone="strtolower($label) === 'absent' ? 'danger' : (strtolower($label) === 'late' ? 'warning' : 'positive')" />@endforeach
</section>
<x-filter-panel :active="request()->anyFilled(['offering_id', 'student_id', 'status', 'date_from', 'date_to'])">
<div class="card filter-card">
    <form data-dependent-filters="attendance" data-filter-url="{{ route('filters.options') }}" method="GET" action="{{ route('admin.attendance-logs') }}" class="filter-bar">
        <label>Course Offering<select name="offering_id" class="form-input"><option value="">All offerings</option>@foreach($offerings as $offering)<option value="{{ $offering->offering_id }}" @selected((string) request('offering_id') === (string) $offering->offering_id)>{{ $offering->course->course_code }} — {{ $offering->semester }} {{ $offering->academic_year }}</option>@endforeach</select></label>
        <label>Student<select name="student_id" class="form-input"><option value="">All students</option>@foreach($students as $student)<option value="{{ $student->user_id }}" @selected((string) request('student_id') === (string) $student->user_id)>{{ $student->university_id }} — {{ $student->full_name }}</option>@endforeach</select></label>
        <label>Status<select name="status" class="form-input"><option value="">All statuses</option>@foreach(['Present','Late','Absent'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select></label>
        <label>Date From<input type="date" name="date_from" class="form-input" value="{{ request('date_from') }}"></label>
        <label>Date To<input type="date" name="date_to" class="form-input" value="{{ request('date_to') }}"></label>
        <button class="btn btn-primary">Apply Filters</button>
    </form>
</div>
</x-filter-panel>


<div class="card">


    <div class="card-header"><h3 class="card-title">Attendance Records</h3></div>

<div class="table-container" role="region" tabindex="0" aria-label="Attendance records table"><table aria-label="Attendance records">
        <thead><tr><th scope="col">Student</th><th scope="col">Course / Section</th><th scope="col">Session</th><th scope="col">Attendance</th><th scope="col">Verification</th></tr></thead>
        <tbody>
        @forelse($logs as $log)
            @php($verification = $log->session->verificationLogs->firstWhere('user_id', $log->user_id))
            <tr>
                <td><strong class="table-primary">{{ $log->user->full_name }}</strong><code class="id-badge">{{ $log->user->university_id }}</code></td>
                <td><span class="academic-code">{{ $log->session->offering->course->course_code }}</span><span class="table-secondary">{{ $log->session->offering->section?->display_name ?? '—' }}</span><details class="table-row-details"><summary aria-haspopup="dialog">Details</summary><dl><dt>Course</dt><dd>{{ $log->session->offering->course->course_title }}</dd><dt>Instructor</dt><dd>{{ $log->session->opener->full_name }}</dd></dl></details></td>
                <td><strong class="table-primary">{{ $log->session->session_date->format('M j, Y') }}</strong><span class="table-secondary"><i class="ri-building-line"></i> {{ $log->session->room->room_name }}</span></td>
                <td><span class="status-badge {{ match(strtolower($log->status->status_name)) { 'present' => 'status-present', 'late' => 'status-late', 'absent' => 'status-absent', 'excused' => 'status-excused', default => 'status-info' } }}">{{ $log->status->status_name }}</span><span class="table-secondary"><i class="ri-time-line"></i> {{ $log->check_in_at?->format('g:i A') ?? '—' }}</span><span class="method-tag">{{ ucwords(str_replace('_', ' ', $log->attendance_method->value)) }}</span></td>
                <td>
                    @if($verification)
                        <span class="status-badge {{ match($verification->result->value) { 'accepted' => 'status-active', 'rejected', 'error' => 'status-inactive', default => 'status-info' } }}">{{ $verification->outcomeLabel() }}</span>
                        <span class="table-secondary">{{ $verification->type?->type_name ?? 'Unknown check' }}</span>
                        @if($verification->failure_reason && $verification->failure_reason !== 'face_mismatch')
                            <span class="table-secondary">{{ \Illuminate\Support\Str::headline($verification->failure_reason) }}</span>
                        @endif
                    @else
                        <span class="table-secondary">—</span>
                    @endif
                </td>
            </tr>
        @empty<tr><td colspan="5" class="empty-state empty-state--stacked"><i class="ri-calendar-event-line"></i><strong>No attendance records found</strong><span>No attendance records found for the selected filters.</span></td></tr>@endforelse
        </tbody>
    </table></div>
    {{ $logs->withQueryString()->links() }}
</div>
</div>
@endsection

@section('extra-styles')
<style>.filter-card{padding:20px}.filter-bar{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap}.filter-bar label{display:flex;flex-direction:column;gap:5px;color:#64748b}</style>
@endsection
