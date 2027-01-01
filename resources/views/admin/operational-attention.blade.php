@extends('layouts.admin')

@section('page-title', 'Operational Attention Review')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Operational Attention')
@section('header-icon', 'ri-focus-3-line')

@section('content')
<x-page-hero kicker="Monitoring & Records" title="Operational Attention Review" summary="Derived session evidence for neutral operational review. This page does not persist acknowledgment or infer a cause." icon="ri-focus-3-line" id="operationalAttentionPageTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">

<section class="monitoring-metrics" aria-label="Operational attention summary">
@foreach(['needs_review' => 'Needs Review', 'pending' => 'Pending', 'clear' => 'Clear', 'no_data' => 'No Data'] as $key => $label)
<x-monitoring-metric :label="$label" :value="$counts[$key]" icon="ri-focus-3-line" :tone="match($key) { 'needs_review' => 'danger', 'pending' => 'warning', 'clear' => 'positive', default => 'neutral' }" />
@endforeach
</section>

<x-filter-panel :active="request()->anyFilled(['attention_status', 'session_status', 'course_id', 'instructor_id', 'room_id', 'date_from', 'date_to'])">
<div class="card" style="padding:20px;margin-bottom:20px">
<form method="GET" class="filter-grid">
    <label>Attention state<select name="attention_status" class="form-input"><option value="">All attention states</option>@foreach(['needs_review' => 'Needs Review', 'pending' => 'Pending', 'clear' => 'Clear', 'no_data' => 'No Data'] as $value => $label)<option value="{{ $value }}" @selected(request('attention_status') === $value)>{{ $label }}</option>@endforeach</select></label>
    <label>Session state<select name="session_status" class="form-input"><option value="">All session states</option>@foreach(['scheduled','open','closed','cancelled'] as $status)<option value="{{ $status }}" @selected(request('session_status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label>
    <label>Course<select name="course_id" class="form-input"><option value="">All courses</option>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) request('course_id') === (string) $course->course_id)>{{ $course->course_code }}</option>@endforeach</select></label>
    <label>Instructor<select name="instructor_id" class="form-input"><option value="">All instructors</option>@foreach($instructors as $instructor)<option value="{{ $instructor->user_id }}" @selected((string) request('instructor_id') === (string) $instructor->user_id)>{{ $instructor->full_name }}</option>@endforeach</select></label>
    <label>Room<select name="room_id" class="form-input"><option value="">All rooms</option>@foreach($rooms as $room)<option value="{{ $room->room_id }}" @selected((string) request('room_id') === (string) $room->room_id)>{{ $room->room_name }}</option>@endforeach</select></label>
    <input type="date" name="date_from" value="{{ request('date_from') }}" class="form-input" aria-label="Date from">
    <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-input" aria-label="Date to">
    <button class="btn btn-primary">Apply Filters</button><a href="{{ route('admin.operational-attention') }}" class="btn btn-secondary">Clear</a>
</form>
</div>
</x-filter-panel>


<div class="card">


<div class="table-container" role="region" tabindex="0" aria-label="Operational attention review table"><table aria-label="Operational attention review"><thead><tr><th scope="col">Attention</th><th scope="col">Course / Section</th><th scope="col">Session</th><th scope="col">Attendance / Occupancy</th><th scope="col">Evidence</th></tr></thead><tbody>
@forelse($sessions as $session)
@php($item = $sessionAttention[$session->session_id])
<tr>
    <td><span class="attention-badge {{ $item['status'] }} status-badge {{ match($item['status']) { 'clear' => 'status-active', 'needs_review' => 'status-inactive', 'pending' => 'status-warning', default => 'status-info' } }}">{{ $item['label'] }}</span></td>
    <td><a class="table-primary" href="{{ route('admin.occupancy-logs', ['session_id' => $session->session_id]) }}">{{ $session->offering->course->course_code }}</a><span class="table-secondary">{{ $session->offering->section?->display_name ?? 'No section' }}</span><details class="table-row-details"><summary aria-haspopup="dialog">Details</summary><dl><dt>Instructor</dt><dd>{{ $session->offering->instructor->full_name }}</dd></dl></details></td>
    <td><strong class="table-primary">{{ $session->session_date->format('M j, Y') }}</strong><span class="table-secondary">{{ $session->room->room_name }} · {{ ucfirst($session->status) }}</span></td>
    <td><span class="table-primary">Attendance: {{ $item['attendance_count'] }}</span><span class="table-secondary">Occupancy: {{ $item['occupancy_count'] ?? '—' }}</span><span class="table-secondary">Difference: {{ $item['difference'] === null ? '—' : sprintf('%+d', $item['difference']) }}</span></td>
    <td>{{ implode(', ', array_map(fn ($reason) => ucwords(str_replace('_', ' ', $reason)), $item['reason_codes'])) }}</td>
</tr>
@empty<tr><td colspan="5" class="empty-state">{{ request('attention_status') === 'needs_review' ? 'No sessions currently need review.' : 'No sessions match the selected attention filters.' }}</td></tr>@endforelse
</tbody></table></div>{{ $sessions->withQueryString()->links() }}</div>
</div>
@endsection
