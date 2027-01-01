@extends('layouts.student')

@section('page-title', 'My Schedule - VeriFaceX')
@section('header-icon', 'ri-calendar-event-line')
@section('header-section', 'Academics')
@section('header-page', 'My Schedule')

@section('content')
@php
    $calendarDays = collect(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
    $schedulesByDay = $schedules->groupBy(fn ($schedule) => strtolower($schedule->day_of_week));
    $today = now()->format('l');
@endphp

<x-page-hero kicker="Weekly calendar" title="My Schedule" summary="See every active class, meeting time, instructor, and room at a glance." icon="ri-calendar-event-line" id="schedulePageTitle">
    <div class="hero-summary"><strong>{{ $schedules->count() }}</strong><span>weekly meeting{{ $schedules->count() === 1 ? '' : 's' }}</span></div>
</x-page-hero>

<section class="card weekly-calendar-card">
    <div class="calendar-toolbar">
        <div><span class="section-kicker">Recurring timetable</span><h2>Class Week</h2></div>
        <div class="calendar-legend"><span><i></i>Class meeting</span><span class="today-key"><i></i>Today</span></div>
    </div>

    @if($schedules->isEmpty())
        <div class="empty-state calendar-empty"><i class="ri-calendar-close-line" aria-hidden="true"></i><strong>No scheduled classes yet</strong><span>Your active enrolled course meetings will appear here.</span></div>
    @else
        <div class="week-calendar" role="grid" aria-label="Weekly class calendar">
            @foreach($calendarDays as $day)
                @php($daySchedules = $schedulesByDay->get(strtolower($day), collect())->sortBy('start_time'))
                <section class="calendar-day {{ $day === $today ? 'is-today' : '' }}" role="gridcell" aria-label="{{ $day }}">
                    <header><span>{{ strtoupper(substr($day, 0, 3)) }}</span><small>{{ $day === $today ? 'Today' : $day }}</small><strong>{{ $daySchedules->count() }}</strong></header>
                    <div class="calendar-day-events">
                        @forelse($daySchedules as $schedule)
                            <article class="calendar-event">
                                <time>{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</time>
                                <strong>{{ $schedule->offering->course->course_code }}</strong>
                                <span>{{ $schedule->offering->course->course_title }}</span>
                                <dl>
                                    <div><dt><i class="ri-group-line" aria-hidden="true"></i></dt><dd>{{ $schedule->offering->section?->display_name ?? 'No section' }}</dd></div>
                                    <div><dt><i class="ri-map-pin-line" aria-hidden="true"></i></dt><dd>{{ $schedule->room->room_name }}</dd></div>
                                    <div><dt><i class="ri-user-star-line" aria-hidden="true"></i></dt><dd>{{ $schedule->offering->instructor->full_name }}</dd></div>
                                </dl>
                            </article>
                        @empty
                            <div class="calendar-day-empty"><i class="ri-subtract-line" aria-hidden="true"></i><span>No class</span></div>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>

        <div class="schedule-agenda" aria-label="Mobile weekly schedule">
            @foreach($calendarDays as $day)
                @php($daySchedules = $schedulesByDay->get(strtolower($day), collect())->sortBy('start_time'))
                @if($daySchedules->isNotEmpty())
                    <section class="agenda-day {{ $day === $today ? 'is-today' : '' }}">
                        <header><div><span>{{ $day === $today ? 'Today' : 'Class day' }}</span><h2>{{ $day }}</h2></div><strong>{{ $daySchedules->count() }}</strong></header>
                        @foreach($daySchedules as $schedule)
                            <article class="agenda-event">
                                <time>{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}<span>to {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</span></time>
                                <div><strong>{{ $schedule->offering->course->course_code }}</strong><span>{{ $schedule->offering->course->course_title }}</span><small>{{ $schedule->offering->section?->display_name ?? 'No section' }} · {{ $schedule->room->room_name }} · {{ $schedule->offering->instructor->full_name }}</small></div>
                            </article>
                        @endforeach
                    </section>
                @endif
            @endforeach
        </div>
    @endif
</section>
@endsection

@section('extra-styles')
<style>
.weekly-calendar-card{overflow:hidden}.calendar-toolbar{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:20px 22px;border-bottom:1px solid var(--vx-border)}.calendar-toolbar h2{margin-top:3px;color:var(--vx-text);font-size:1.1rem}.calendar-legend{display:flex;gap:14px;color:var(--vx-text-muted);font-size:.75rem;font-weight:650}.calendar-legend span{display:flex;align-items:center;gap:6px}.calendar-legend i{width:9px;height:9px;border-radius:3px;background:var(--vx-brand-soft)}.calendar-legend .today-key i{background:var(--vx-warning-strong)}.week-calendar{display:grid;grid-template-columns:repeat(6,minmax(145px,1fr));min-width:870px}.calendar-day{min-width:0;border-right:1px solid var(--vx-border);background:var(--vx-surface)}.calendar-day:last-child{border-right:0}.calendar-day>header{display:grid;grid-template-columns:1fr auto;gap:2px 8px;min-height:68px;padding:13px;border-bottom:1px solid var(--vx-border);background:var(--vx-surface-muted)}.calendar-day>header span{color:var(--vx-brand);font-size:.66rem;font-weight:850;letter-spacing:.12em}.calendar-day>header small{grid-column:1;color:var(--vx-text-muted);font-size:.73rem}.calendar-day>header strong{grid-column:2;grid-row:1/3;align-self:center;color:var(--vx-text-muted);font-size:.78rem}.calendar-day.is-today>header{background:var(--vx-warning-soft);box-shadow:inset 0 3px #f4c94d}.calendar-day.is-today>header span{color:var(--vx-warning-strong)}.calendar-day-events{display:grid;align-content:start;gap:9px;min-height:350px;padding:10px}.calendar-event{padding:11px;border:1px solid var(--vx-border);border-left:3px solid var(--vx-brand);border-radius:11px;background:var(--vx-surface-muted);box-shadow:0 3px 10px rgba(10,99,67,.05)}.calendar-event time{display:block;margin-bottom:8px;color:var(--vx-brand);font-size:.66rem;font-weight:800;white-space:nowrap}.calendar-event>strong,.calendar-event>span{display:block}.calendar-event>strong{color:var(--vx-text);font-size:.82rem}.calendar-event>span{display:-webkit-box;overflow:hidden;margin:3px 0 10px;color:var(--vx-text-muted);font-size:.69rem;line-height:1.35;-webkit-box-orient:vertical;-webkit-line-clamp:2}.calendar-event dl{display:grid;gap:5px}.calendar-event dl div{display:grid;grid-template-columns:14px minmax(0,1fr);gap:4px;color:var(--vx-text-muted);font-size:.65rem}.calendar-event dd{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.calendar-day-empty{display:grid;min-height:90px;place-items:center;align-content:center;color:var(--vx-text-muted);font-size:.68rem}.calendar-day-empty i{font-size:1.15rem}.schedule-agenda{display:none}.calendar-empty{display:grid;place-items:center;gap:7px;min-height:360px}.calendar-empty i{color:#8bb9a5;font-size:2.4rem}.calendar-empty strong{color:var(--vx-text)}.calendar-empty span{font-size:.8rem}
@media(max-width:1220px){.week-calendar{overflow-x:auto}.weekly-calendar-card{overflow-x:auto}}
@media(max-width:760px){.week-calendar,.calendar-legend{display:none}.schedule-agenda{display:grid;gap:12px;padding:14px}.calendar-toolbar{padding:17px}.agenda-day{overflow:hidden;border:1px solid var(--vx-border);border-radius:14px}.agenda-day>header{display:flex;align-items:center;justify-content:space-between;padding:13px 15px;background:#f7faf8}.agenda-day>header span{color:var(--vx-brand);font-size:.63rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase}.agenda-day>header h2{margin-top:2px;color:var(--vx-text);font-size:1rem}.agenda-day>header>strong{display:grid;width:30px;height:30px;place-items:center;border-radius:9px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:.76rem}.agenda-day.is-today>header{background:var(--vx-warning-soft)}.agenda-event{display:grid;grid-template-columns:88px minmax(0,1fr);gap:12px;padding:14px 15px;border-top:1px solid var(--vx-border)}.agenda-event time{color:var(--vx-brand);font-size:.75rem;font-weight:800}.agenda-event time span,.agenda-event div>strong,.agenda-event div>span,.agenda-event div>small{display:block}.agenda-event time span{margin-top:3px;color:var(--vx-text-muted);font-size:.63rem;font-weight:600}.agenda-event div>strong{color:var(--vx-text);font-size:.82rem}.agenda-event div>span{margin-top:2px;color:var(--vx-text-muted);font-size:.73rem}.agenda-event div>small{margin-top:7px;color:var(--vx-text-muted);font-size:.66rem;line-height:1.4}}
</style>
@endsection
