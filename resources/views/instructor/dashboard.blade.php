@extends('layouts.instructor')
@section('page-title', 'Instructor Dashboard')
@section('header-icon', 'ri-dashboard-line')
@section('header-section', 'Overview')
@section('header-page', 'Dashboard')
@section('content')
<x-page-hero kicker="Overview" title="Instructor Dashboard" summary="Your assigned classes and attendance activity." icon="ri-dashboard-line" id="dashboardPageTitle" />

<section id="dashboardOverview" class="dashboard-section-anchor"><div class="kpi-grid">
    <div class="kpi-card"><div class="kpi-value">{{ $totalCourses }}</div><div class="kpi-label">Assigned Offerings</div></div>
    <div class="kpi-card"><div class="kpi-value">{{ $totalStudents }}</div><div class="kpi-label">Active Students</div></div>
    <div class="kpi-card"><div class="kpi-value">{{ $scheduledSessions }}</div><div class="kpi-label">Upcoming Classes</div></div>
    <div class="kpi-card"><div class="kpi-value">{{ $activeSessions }}</div><div class="kpi-label">Classes In Progress</div></div>
    <div class="kpi-card"><div class="kpi-value">{{ $attendanceCount }}</div><div class="kpi-label">Today's Attendance</div></div>
</div></section>
@include('partials.attendance-analytics', ['analyticsTitle' => 'My Attendance Analytics', 'analyticsSubtitle' => 'Recorded attendance from your assigned offerings during the last seven days.'])
<section id="dashboardClasses" class="dashboard-section-anchor"><div class="card">
    <div class="card-header"><h2 class="card-title">Today's Classes</h2><a class="btn btn-primary" href="{{ route('instructor.attendance-sessions.index') }}">View Attendance</a></div>
    <div class="table-container" role="region" tabindex="0" aria-label="Today's assigned classes table"><table aria-label="Today's assigned classes"><thead><tr><th scope="col">Course / Section</th><th scope="col">Schedule / Room</th><th scope="col">Session Status</th></tr></thead><tbody>
    @forelse($todayClasses as $item)
        <tr>
            <td><strong class="table-primary">{{ $item['offering']->course->course_code }}</strong><span class="table-secondary">{{ $item['offering']->course->course_title }}</span><span class="table-secondary">{{ $item['offering']->section?->display_name ?? 'No section' }}</span></td>
            <td>@forelse($item['schedules'] as $schedule)<div class="table-meta"><strong class="table-primary">{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</strong><span class="table-secondary">{{ $schedule->room->room_name }} · {{ $schedule->schedule_type }}</span></div>@empty—@endforelse</td>
            <td>@forelse($item['sessions'] as $session)<span class="status-badge status-{{ $session->status }}">{{ ucfirst($session->status) }}</span>@empty—@endforelse</td>
        </tr>
    @empty<tr><td colspan="3" style="text-align:center;padding:30px;color:#64748b">No classes or attendance sessions today.</td></tr>@endforelse
    </tbody></table></div>
</div></section>
@endsection
