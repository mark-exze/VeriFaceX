@extends('layouts.admin')
@section('page-title', 'Live Monitoring - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Live Monitoring')
@section('header-icon', 'ri-live-line')
@section('content')
<x-page-hero kicker="Monitoring & Records" title="Live Monitoring" summary="Read-only oversight of registered rooms and server-authoritative monitoring state." icon="ri-live-line" id="liveMonitoringPageTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">
<div class="card monitoring-note"><strong>Local camera limitation</strong><p>The camera computer must remain online with its monitoring page open. @if(config('streaming.enabled'))For an open session, the operator can start sharing cameras. Open the room, then choose View shared cameras for authorized live viewing.@else Remote access shows registered hardware and recorded attendance/occupancy updates.@endif</p></div>

<div class="card">


<div class="table-container" role="region" tabindex="0" aria-label="Room monitoring overview table"><table aria-label="Room monitoring overview"><thead><tr><th scope="col">Room</th><th scope="col">Cameras</th><th scope="col">Current Class</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
@forelse($rooms as $room)
@php($context = $contexts[$room->room_id]) @php($schedule = $context['schedule'])
<tr><td><strong class="table-primary">{{ $room->room_name }}</strong><span class="table-secondary">{{ $room->building_name }}</span></td><td><span class="table-primary">Camera A: <span class="status-badge {{ $room->devices->isNotEmpty() ? 'status-info' : 'status-inactive' }}" title="Registered hardware; not a live camera health check">{{ $room->devices->isNotEmpty() ? 'Registered · availability unknown' : 'Not registered' }}</span></span><span class="table-secondary">Camera B: <span class="status-badge {{ $room->cameras->isNotEmpty() ? 'status-info' : 'status-inactive' }}" title="Registered hardware; not a live camera health check">{{ $room->cameras->isNotEmpty() ? 'Registered · availability unknown' : 'Not registered' }}</span></span></td>
<td>@if($schedule)<strong class="table-primary">{{ $schedule->offering->course->course_code }}</strong><span class="table-secondary">{{ $schedule->offering->section?->display_name ?? 'No section' }}</span><span class="table-secondary">{{ $schedule->offering->instructor->full_name }}</span><span class="table-secondary">{{ $schedule->day_of_week }} · {{ \Illuminate\Support\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($schedule->end_time)->format('g:i A') }}</span>@elseif($context['status'] === 'ambiguous_schedule')Schedule conflict — review required @else No active class @endif</td>
<td><span class="status-badge status-{{ $context['session']?->status === 'open' ? 'active' : 'inactive' }}">{{ $context['session']?->status ?? 'Idle' }}</span></td><td><a class="btn btn-primary" href="{{ route('admin.live-monitoring.show', $room) }}">View Monitoring</a></td></tr>
@empty<tr><td colspan="5" class="empty-state">No active rooms have registered monitoring hardware.</td></tr>@endforelse
</tbody></table></div></div>
</div>
@endsection
@section('extra-styles')<style>.monitoring-note{padding:18px;margin-bottom:18px;border-left:4px solid #2563eb}.monitoring-note p{margin:6px 0 0;color:#64748b}</style>@endsection
