@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Live Monitoring')
@section('header-icon', 'ri-live-line')
@section('header-section', 'Monitoring')
@section('header-page', 'Live Monitoring')
@section('content')
@include('admin.partials.teaching-navigation')
<x-page-hero kicker="Monitoring" title="Live Monitoring" summary="Rooms assigned through your active course-offering schedules." icon="ri-live-line" id="liveMonitoringPageTitle" />
<div class="card"><div class="table-container" role="region" tabindex="0" aria-label="Assigned monitoring rooms table"><table aria-label="Assigned monitoring rooms"><thead><tr><th scope="col">Room</th><th scope="col">Current / Scheduled Class</th><th scope="col">Cameras</th><th scope="col">Actions</th></tr></thead><tbody>
@forelse($rooms as $room)
@php($context = $contexts[$room->room_id])
@php($session = $context['session'])
<tr><td><strong class="table-primary">{{ $room->room_name }}</strong><small class="table-secondary">{{ $room->building_name }}{{ $room->floor ? ' · '.$room->floor : '' }}</small></td>
<td>@if($session)<strong class="table-primary">{{ $session->offering->course->course_code }} · {{ $session->offering->section?->display_name ?? 'No section' }}</strong><small class="table-secondary">{{ \Carbon\Carbon::parse($session->schedule->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($session->schedule->end_time)->format('g:i A') }}</small>@elseif($context['status'] === 'ambiguous_schedule')<span class="status-badge status-warning">Schedule conflict</span><small class="table-secondary">Review required</small>@else No class right now @endif</td>
<td><span class="table-primary">A: {{ $room->devices->isNotEmpty() ? 'Available' : 'Unavailable' }}</span><span class="table-secondary">B: {{ $room->cameras->isNotEmpty() ? 'Available' : 'Unavailable' }}</span></td>
<td><a class="btn btn-primary" href="{{ route(auth()->user()->teachingRoutePrefix().'monitoring-station.show', $room) }}">View Monitoring</a></td></tr>
@empty<tr><td colspan="4" class="empty-state">No rooms are assigned through your active schedules.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
