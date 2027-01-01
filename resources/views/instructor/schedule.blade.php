@extends('layouts.instructor')

@section('page-title', 'My Schedule - VeriFaceX')
@section('header-icon', 'ri-calendar-event-line')
@section('header-section', 'Teaching')
@section('header-page', 'My Schedule')

@section('content')
@php
    $calendarDays = collect(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']);
    $schedulesByDay = $schedules->groupBy(fn ($schedule) => strtolower($schedule->day_of_week));
    $schedules = $schedules->reject(fn ($meeting) => strtolower($meeting->day_of_week) === 'sunday');
    $startHour = max(0, (int) ($schedules->map(fn ($m) => (int) substr($m->start_time, 0, 2))->min() ?? 7) - 1);
    $endHour = min(24, (int) ceil(($schedules->map(fn ($m) => (int) substr($m->end_time, 0, 2) * 60 + (int) substr($m->end_time, 3, 2))->max() ?? 1080) / 60) + 1);
    $today = now()->format('l');
@endphp

<x-page-hero kicker="Weekly calendar" title="My Schedule" summary="See every assigned class, meeting time, section, and room at a glance." icon="ri-calendar-event-line" id="schedulePageTitle">
    <div class="schedule-meeting-summary"><i class="ri-calendar-event-line" aria-hidden="true"></i><strong>{{ $schedules->count() }}</strong><span>Weekly Meetings</span></div>
</x-page-hero>

<section class="card weekly-calendar-card">
    <div class="calendar-toolbar">
        <div><span class="section-kicker">Recurring timetable</span><h2>Class Week</h2></div>
        <div class="calendar-legend"><span><i></i>Class meeting</span><span class="today-key"><i></i>Today</span></div>
    </div>

    @if($schedules->isEmpty())
        <div class="empty-state calendar-empty"><i class="ri-calendar-close-line" aria-hidden="true"></i><strong>No teaching schedules yet</strong><span>Your assigned teaching meetings will appear here.</span></div>
    @else
        <div class="week-calendar" role="grid" aria-label="Weekly class calendar">
            <div class="calendar-time-axis" aria-label="Hourly time scale"><header>Time</header><div>@foreach(range($startHour, $endHour - 1) as $hour)<time>{{ date('g A', mktime($hour, 0)) }}</time>@endforeach</div></div>
            @foreach($calendarDays as $day)
                @php
$daySchedules = $schedulesByDay->get(strtolower($day), collect())->sortBy('start_time');
@endphp
                <section class="calendar-day {{ $day === $today ? 'is-today' : '' }}" role="gridcell" aria-label="{{ $day }}">
                    <header><span>{{ strtoupper(substr($day, 0, 3)) }}</span><small>{{ $day === $today ? 'Today' : $day }}</small><strong>{{ $daySchedules->count() }}</strong></header>
                    <div class="calendar-day-events" style="height:{{ ($endHour - $startHour) * 80 }}px">
                        @forelse($daySchedules as $schedule)
                            @php
                                $startMinute = (int) substr($schedule->start_time, 0, 2) * 60 + (int) substr($schedule->start_time, 3, 2);
                                $endMinute = (int) substr($schedule->end_time, 0, 2) * 60 + (int) substr($schedule->end_time, 3, 2);
                                $overlaps = collect([$schedule]);
                                do {
                                    $previousCount = $overlaps->count();
                                    $firstStart = $overlaps->min('start_time');
                                    $lastEnd = $overlaps->max('end_time');
                                    $overlaps = $daySchedules->filter(fn ($m) => $m->start_time < $lastEnd && $m->end_time > $firstStart)->values();
                                } while ($overlaps->count() > $previousCount);
                                $lane = $overlaps->search(fn ($m) => $m->schedule_id === $schedule->schedule_id);
                            @endphp
                            <article class="calendar-event" style="top:{{ ($startMinute - $startHour * 60) * 80 / 60 }}px;min-height:{{ max(40, ($endMinute - $startMinute) * 80 / 60 - 4) }}px;width:{{ 100 / max(1, $overlaps->count()) }}%;left:{{ $lane * 100 / max(1, $overlaps->count()) }}%">
                                <time>{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }} – {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</time>
                                <strong>{{ $schedule->offering->course->course_code }}</strong>
                                <span>{{ $schedule->offering->course->course_title }}</span>
                                <dl>
                                    <div><dt><i class="ri-group-line" aria-hidden="true"></i></dt><dd>{{ $schedule->offering->section?->display_name ?? 'No section' }}</dd></div>
                                    <div><dt><i class="ri-map-pin-line" aria-hidden="true"></i></dt><dd>{{ ($schedule->room?->room_name ?? 'No room assigned') }}</dd></div>
                                    <div><dt><i class="ri-user-star-line" aria-hidden="true"></i></dt><dd>{{ $schedule->schedule_type.' · '.$schedule->offering->semester }}</dd></div>
                                </dl>
                            </article>
                        @empty

                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>

        <div class="schedule-agenda" aria-label="Mobile weekly schedule">
            @foreach($calendarDays as $day)
                @php
$daySchedules = $schedulesByDay->get(strtolower($day), collect())->sortBy('start_time');
@endphp
                @if($daySchedules->isNotEmpty())
                    <section class="agenda-day {{ $day === $today ? 'is-today' : '' }}">
                        <header><div><span>{{ $day === $today ? 'Today' : 'Class day' }}</span><h2>{{ $day }}</h2></div><strong>{{ $daySchedules->count() }}</strong></header>
                        @foreach($daySchedules as $schedule)
                            <article class="agenda-event">
                                <time>{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}<span>to {{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }}</span></time>
                                <div><strong>{{ $schedule->offering->course->course_code }}</strong><span>{{ $schedule->offering->course->course_title }}</span><small>{{ $schedule->offering->section?->display_name ?? 'No section' }} · {{ ($schedule->room?->room_name ?? 'No room assigned') }} · {{ $schedule->schedule_type.' · '.$schedule->offering->semester }}</small></div>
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
.weekly-calendar-card{overflow:hidden}.calendar-toolbar{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:20px 22px;border-bottom:1px solid var(--vx-border)}.calendar-toolbar h2{margin-top:3px;color:var(--vx-text);font-size:1.1rem}.calendar-legend{display:flex;gap:14px;color:var(--vx-text-muted);font-size:.75rem;font-weight:650}.calendar-legend span{display:flex;align-items:center;gap:6px}.calendar-legend i{width:9px;height:9px;border-radius:3px;background:var(--vx-brand-soft)}.calendar-legend .today-key i{background:var(--vx-warning-strong)}.week-calendar{display:grid;grid-template-columns:64px repeat(6,minmax(145px,1fr));min-width:934px}.calendar-day{min-width:0;border-right:1px solid var(--vx-border);background:var(--vx-surface)}.calendar-day:last-child{border-right:0}.calendar-day>header{display:grid;grid-template-columns:1fr auto;gap:2px 8px;min-height:68px;padding:13px;border-bottom:1px solid var(--vx-border);background:var(--vx-surface-muted)}.calendar-day>header span{color:var(--vx-brand);font-size:.66rem;font-weight:850;letter-spacing:.12em}.calendar-day>header small{grid-column:1;color:var(--vx-text-muted);font-size:.73rem}.calendar-day>header strong{grid-column:2;grid-row:1/3;align-self:center;color:var(--vx-text-muted);font-size:.78rem}.calendar-day.is-today>header{background:var(--vx-warning-soft);box-shadow:inset 0 3px #f4c94d}.calendar-day.is-today>header span{color:var(--vx-warning-strong)}.calendar-day-events{display:grid;align-content:start;gap:9px;min-height:350px;padding:10px}.calendar-event{padding:11px;border:1px solid var(--vx-border);border-left:3px solid var(--vx-brand);border-radius:11px;background:var(--vx-surface-muted);box-shadow:0 3px 10px rgba(10,99,67,.05)}.calendar-event time{display:block;margin-bottom:8px;color:var(--vx-brand);font-size:.66rem;font-weight:800;white-space:nowrap}.calendar-event>strong,.calendar-event>span{display:block}.calendar-event>strong{color:var(--vx-text);font-size:.82rem}.calendar-event>span{display:-webkit-box;overflow:hidden;margin:3px 0 10px;color:var(--vx-text-muted);font-size:.69rem;line-height:1.35;-webkit-box-orient:vertical;-webkit-line-clamp:2}.calendar-event dl{display:grid;gap:5px}.calendar-event dl div{display:grid;grid-template-columns:14px minmax(0,1fr);gap:4px;color:var(--vx-text-muted);font-size:.65rem}.calendar-event dd{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.calendar-day-empty{display:grid;min-height:90px;place-items:center;align-content:center;color:var(--vx-text-muted);font-size:.68rem}.calendar-day-empty i{font-size:1.15rem}.schedule-agenda{display:none}.calendar-empty{display:grid;place-items:center;gap:7px;min-height:360px}.calendar-empty i{color:#8bb9a5;font-size:2.4rem}.calendar-empty strong{color:var(--vx-text)}.calendar-empty span{font-size:.8rem}
@media(max-width:1220px){.week-calendar{overflow-x:auto}.weekly-calendar-card{overflow-x:auto}}
@media(max-width:760px){.week-calendar,.calendar-legend{display:none}.schedule-agenda{display:grid;gap:12px;padding:14px}.calendar-toolbar{padding:17px}.agenda-day{overflow:hidden;border:1px solid var(--vx-border);border-radius:14px}.agenda-day>header{display:flex;align-items:center;justify-content:space-between;padding:13px 15px;background:var(--vx-surface-muted)}.agenda-day>header span{color:var(--vx-brand);font-size:.63rem;font-weight:800;letter-spacing:.09em;text-transform:uppercase}.agenda-day>header h2{margin-top:2px;color:var(--vx-text);font-size:1rem}.agenda-day>header>strong{display:grid;width:30px;height:30px;place-items:center;border-radius:9px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:.76rem}.agenda-day.is-today>header{background:var(--vx-warning-soft)}.agenda-event{display:grid;grid-template-columns:88px minmax(0,1fr);gap:12px;padding:14px 15px;border-top:1px solid var(--vx-border)}.agenda-event time{color:var(--vx-brand);font-size:.75rem;font-weight:800}.agenda-event time span,.agenda-event div>strong,.agenda-event div>span,.agenda-event div>small{display:block}.agenda-event time span{margin-top:3px;color:var(--vx-text-muted);font-size:.63rem;font-weight:600}.agenda-event div>strong{color:var(--vx-text);font-size:.82rem}.agenda-event div>span{margin-top:2px;color:var(--vx-text-muted);font-size:.73rem}.agenda-event div>small{margin-top:7px;color:var(--vx-text-muted);font-size:.66rem;line-height:1.4}}
.calendar-time-axis>header{height:68px;display:grid;place-items:center;border-bottom:1px solid var(--vx-border);font-size:.7rem;color:var(--vx-text-muted)}.calendar-time-axis time{display:block;height:80px;padding:6px;font-size:.7rem;color:var(--vx-text-muted);border-top:1px solid var(--vx-border)}.calendar-day-events{position:relative;display:block;padding:0;min-height:0;background:repeating-linear-gradient(to bottom,transparent 0,transparent 79px,var(--vx-border) 79px,var(--vx-border) 80px)}.calendar-event{position:absolute;box-sizing:border-box;max-height:100%;overflow:auto;margin:2px 0;padding:8px;border-radius:7px}.calendar-event time{white-space:normal}.calendar-day-empty{min-height:90px}
.schedule-meeting-summary{display:flex;align-items:center;gap:9px;padding:10px 14px;border:1px solid var(--vx-border);border-radius:12px;background:var(--vx-surface);color:var(--vx-text-muted);font-size:.8rem;white-space:nowrap}.schedule-meeting-summary i{color:var(--vx-brand);font-size:1.1rem}.schedule-meeting-summary strong{color:var(--vx-text);font-size:1.3rem;font-variant-numeric:tabular-nums}.calendar-toolbar{padding:12px 16px}.calendar-toolbar h2{font-size:1rem}.calendar-day>header,.calendar-time-axis>header{min-height:54px;height:54px;padding:8px 10px;box-sizing:border-box}.calendar-event{box-shadow:0 2px 6px #00634108}.calendar-event dl{margin:0}.calendar-event>span{-webkit-line-clamp:2}.calendar-empty{min-height:200px}.calendar-legend{gap:12px}@media(max-width:760px){.schedule-meeting-summary{justify-content:center}.schedule-agenda{gap:8px;padding:10px}.agenda-event{padding:10px 12px}}
</style>
@endsection
