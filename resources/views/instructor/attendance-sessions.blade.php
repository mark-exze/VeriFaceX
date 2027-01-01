@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Attendance')
@section('header-icon', 'ri-file-list-3-line')
@section('header-section', 'Teaching')
@section('header-page', 'Attendance')
@section('content')
@include('admin.partials.teaching-navigation')
<div class="attendance-page">
    <x-page-hero kicker="Class attendance" title="Attendance Roster" summary="Review every enrolled student for the selected scheduled class. Students without a recorded check-in are shown as absent." icon="ri-file-list-3-line" id="attendanceSessionsPageTitle">
        <div class="attendance-date-card">
            <span>Selected date</span>
            <strong>{{ $date->format('F j, Y') }}</strong>
            <small>{{ $date->format('l') }}</small>
        </div>
    </x-page-hero>

    <x-filter-panel class="attendance-filter-shell" :open-when-active="false" :active="request()->anyFilled(['date', 'offering_id', 'section_id', 'schedule_id', 'status'])">
        <x-slot:search>
            <label class="filter-search-field">Search student
                <span class="input-with-icon"><i class="ri-search-line" aria-hidden="true"></i><input class="form-input" type="search" name="search" form="instructorAttendanceFilters" value="{{ $filters['search'] ?? '' }}" placeholder="Name, university ID, or email"></span>
            </label>
        </x-slot:search>
    <form data-dependent-filters="teaching-sessions" data-filter-url="{{ route('filters.options') }}" id="instructorAttendanceFilters" method="GET" action="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.index') }}" class="attendance-filters">
        <div class="filter-grid">
            <label>Class date
                <input class="form-input" type="date" name="date" value="{{ $date->toDateString() }}">
            </label>
            <label>Course
                <select class="form-input" name="offering_id">
                    <option value="">All courses</option>
                    @foreach($courseOptions as $session)
                        <option value="{{ $session->course_offering_id }}" @selected((string) ($filters['offering_id'] ?? '') === (string) $session->course_offering_id)>
                            {{ $session->offering->course->course_code }} — {{ $session->offering->course->course_title }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Section
                <select class="form-input" name="section_id">
                    <option value="">All sections</option>
                    @foreach($sectionOptions as $session)
                        <option value="{{ $session->offering->section_id }}" @selected((string) ($filters['section_id'] ?? '') === (string) $session->offering->section_id)>
                            {{ $session->offering->section->display_name }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Class time
                <select class="form-input" name="schedule_id">
                    <option value="">Choose a class time</option>
                    @foreach($availableSessions as $session)
                        <option value="{{ $session->schedule_id }}" @selected($selectedSession?->schedule_id === $session->schedule_id)>
                            {{ \Carbon\Carbon::parse($session->schedule?->start_time ?? $session->opens_at)->format('g:i A') }}–{{ \Carbon\Carbon::parse($session->schedule?->end_time ?? $session->closes_at ?? $session->opens_at)->format('g:i A') }}
                            · {{ $session->offering->course->course_code }} · {{ $session->room->room_name }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label>Attendance status
                <select class="form-input" name="status">
                    <option value="">All statuses</option>
                    @foreach(['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="filter-actions">
            <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.index', ['schedule_id' => '']) }}">Reset filters</a>
            <button class="btn btn-primary" type="submit"><i class="ri-filter-3-line"></i> Apply filters</button>
        </div>
    </form>
    </x-filter-panel>

    @if($selectedSession)
        <section class="class-summary card">
            <div class="class-summary-main">
                <span>Current selected schedule</span>
                <h2>{{ $selectedSession->offering->course->course_code }} — {{ $selectedSession->offering->course->course_title }}</h2>
                <p>
                    <strong>{{ $selectedSession->offering->section?->display_name ?? 'No section' }}</strong>
                    <span>{{ $selectedSession->room->room_name }}</span>
                    <span>{{ \Carbon\Carbon::parse($selectedSession->schedule?->start_time ?? $selectedSession->opens_at)->format('g:i A') }}–{{ \Carbon\Carbon::parse($selectedSession->schedule?->end_time ?? $selectedSession->closes_at ?? $selectedSession->opens_at)->format('g:i A') }}</span>
                </p>
            </div>
            <div class="class-state">
                <span class="status-badge status-{{ $selectedSession->status }}">{{ ucfirst($selectedSession->status) }}</span>
                <small>{{ $enrolledCount }} enrolled {{ \Illuminate\Support\Str::plural('student', $enrolledCount) }}</small>
            </div>
        </section>

        @if($enrolledCount === 0)
            <section class="card roster-warning" role="status">
                <i class="ri-user-add-line"></i>
                <div><strong>No students are enrolled in this course offering</strong><span>Camera A cannot create Present or Late attendance until students are added from Instructor → Enrollment.</span></div>
                <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'enrollment', ['offering_id' => $selectedSession->course_offering_id]) }}">Open Enrollment</a>
            </section>
        @endif

        <div class="attendance-metrics">
            <div class="metric-card metric-present"><span>Present</span><strong>{{ $attendanceSummary['present'] }}</strong><small>On-time check-ins</small></div>
            <div class="metric-card metric-late"><span>Late</span><strong>{{ $attendanceSummary['late'] }}</strong><small>Late check-ins</small></div>
            <div class="metric-card metric-absent"><span>Absent</span><strong>{{ $attendanceSummary['absent'] }}</strong><small>No attendance record</small></div>
            <div class="metric-card metric-enrolled"><span>Enrolled</span><strong>{{ $enrolledCount }}</strong><small>Active class roster</small></div>
        </div>

        <section class="card roster-card">
            <div class="roster-card-header">
                <div><span>Student attendance</span><h2>Enrolled Students</h2></div>
                <strong>{{ $roster->count() }} {{ \Illuminate\Support\Str::plural('result', $roster->count()) }}</strong>
            </div>
            <div class="table-container" role="region" tabindex="0" aria-label="Student attendance table">
                <table class="attendance-table" aria-label="Student attendance for the selected class">
                    <thead><tr><th scope="col">Student</th><th scope="col">Academic Section</th><th scope="col">Check-in</th><th scope="col">Attendance Status</th></tr></thead>
                    <tbody>
                    @forelse($roster as $row)
                        @php($student = $row['student'])
                        @php($record = $row['record'])
                        <tr>
                            <td><div class="student-cell"><span class="student-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($student->first_name, 0, 1).mb_substr($student->last_name, 0, 1)) }}</span><div><strong class="table-primary">{{ $student->name_with_middle_initial }}</strong><small class="table-secondary">{{ $student->university_id }}</small><details class="table-row-details"><summary aria-haspopup="dialog">Contact</summary><span class="table-secondary">{{ $student->email }}</span></details></div></div></td>
                            <td>{{ $student->academicSection?->display_name ?? $selectedSession->offering->section?->display_name ?? '—' }}</td>
                            <td>@if($record?->check_in_at)<strong class="table-primary">{{ $record->check_in_at->timezone(config('attendance.schedule_timezone'))->format('g:i A') }}</strong><small class="table-secondary">{{ ucwords(str_replace('_', ' ', $record->attendance_method?->value ?? (string) $record->attendance_method)) }}</small>@else<span class="not-recorded">Not recorded</span>@endif</td>
                            <td><span class="attendance-status attendance-status-{{ $row['attendance_status'] }}"><i class="ri-checkbox-blank-circle-fill"></i>{{ ucfirst($row['attendance_status']) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="empty-state empty-state--stacked"><i class="ri-user-search-line"></i><strong>No students match these filters</strong><span>Try a different student search or attendance status.</span></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="card empty-schedule">
            <i class="ri-calendar-close-line"></i>
            <h2>{{ $availableSessions->isEmpty() ? 'No scheduled class found' : 'Choose a class time' }}</h2>
            <p>{{ $availableSessions->isEmpty() ? 'You have no active scheduled classes matching the selected date, course, and section.' : 'Open Filters, choose a class time, and apply to see its attendance roster.' }}</p>
        </section>
    @endif
</div>
@endsection
@section('extra-styles')
<style>
.attendance-page{display:flex;flex-direction:column;gap:16px}.attendance-hero{margin-bottom:0!important}.attendance-kicker,.class-summary-main>span,.roster-card-header span{display:block;margin-bottom:5px;color:#087a55;font-size:.7rem;font-weight:800;letter-spacing:.11em;text-transform:uppercase}.attendance-date-card{display:flex;min-width:205px;flex-direction:column;gap:2px;padding:13px 16px;border:1px solid #cfe4db;border-radius:13px;background:rgba(255,255,255,.8)}.attendance-date-card span,.attendance-date-card small{color:#6a7b73;font-size:.72rem}.attendance-date-card strong{font-size:.96rem}.class-summary{display:flex;align-items:center;justify-content:space-between;gap:20px;margin:0!important;padding:18px 20px!important;border-left:4px solid #087a55}.class-summary-main h2{margin:0;font-size:1.08rem}.class-summary-main p{display:flex;flex-wrap:wrap;gap:8px 16px;margin:7px 0 0;color:#63756d;font-size:.8rem}.class-summary-main p span{position:relative}.class-summary-main p span::before{margin-right:8px;color:#a5b2ac;content:'•'}.class-state{display:flex;flex:0 0 auto;align-items:flex-end;flex-direction:column;gap:7px}.class-state small{color:#6a7b73}.attendance-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.metric-card{position:relative;display:flex;min-height:112px;flex-direction:column;justify-content:center;padding:16px 18px;border:1px solid #dce8e2;border-top:4px solid;border-radius:14px;background:#fff;box-shadow:0 6px 18px rgba(19,53,40,.05)}.metric-card span{color:#65776f;font-size:.72rem;font-weight:780;letter-spacing:.06em;text-transform:uppercase}.metric-card strong{margin:4px 0;font-size:2rem;line-height:1}.metric-card small{color:#7b8a84;font-size:.7rem}.metric-present{border-top-color:#16a36f}.metric-present strong{color:#087a55}.metric-late{border-top-color:#e3a02e}.metric-late strong{color:#a96800}.metric-absent{border-top-color:#ef5a5a}.metric-absent strong{color:#c83232}.metric-enrolled{border-top-color:#5b8def}.metric-enrolled strong{color:#315fae}.roster-card{margin:0!important;padding:0!important;overflow:visible}.roster-card-header{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:17px 20px;border-bottom:1px solid #e2ebe6}.roster-card-header h2{margin:0;font-size:1.04rem}.roster-card-header>strong{padding:7px 11px;border-radius:999px;background:#eaf7f1;color:#087a55;font-size:.72rem}.attendance-table{min-width:930px}.attendance-table th{padding:13px 18px;color:#53665d;font-size:.7rem;letter-spacing:.04em;text-transform:uppercase}.attendance-table td{padding:13px 18px;vertical-align:middle}.student-id{font-weight:750;color:#174c3a}.student-cell{display:flex;align-items:center;gap:10px;min-width:240px}.student-cell>div{display:flex;min-width:0;flex-direction:column;gap:2px}.student-cell strong{color:#1c2f28}.student-cell small{overflow:hidden;max-width:270px;color:#75857e;text-overflow:ellipsis;white-space:nowrap}.student-avatar{display:grid;width:34px;height:34px;flex:0 0 34px;place-items:center;border-radius:10px;background:#e5f6ef;color:#087a55;font-size:.72rem;font-weight:800}.cell-detail{display:block;margin-top:3px;color:#7a8982;font-size:.7rem}.not-recorded{color:#8b9993;font-style:italic}.attendance-status{display:inline-flex;align-items:center;gap:7px;padding:7px 11px;border-radius:999px;font-size:.75rem;font-weight:780}.attendance-status i{font-size:.48rem}.attendance-status-present{background:#e5f7ef;color:#087a55}.attendance-status-late{background:#fff4dc;color:#9b6200}.attendance-status-absent{background:#feeaea;color:#c53232}.attendance-status-excused{background:#eaf1ff;color:#315fae}.empty-state{height:210px;text-align:center!important}.empty-state i,.empty-state strong,.empty-state span{display:block}.empty-state i{margin-bottom:8px;color:#8eaaa0;font-size:1.8rem}.empty-state strong{color:#40534b}.empty-state span{margin-top:5px;color:#7b8b84}.empty-schedule{display:flex;min-height:260px;align-items:center;justify-content:center;flex-direction:column;text-align:center}.empty-schedule i{color:#8eaaa0;font-size:2.5rem}.empty-schedule h2{margin:12px 0 5px}.empty-schedule p{color:#718078}@media(max-width:820px){.attendance-hero,.class-summary{align-items:stretch;flex-direction:column}.attendance-date-card{min-width:0}.class-state{align-items:flex-start}.attendance-metrics{grid-template-columns:1fr 1fr}}@media(max-width:540px){.attendance-metrics{grid-template-columns:1fr}.metric-card{min-height:95px}}
.attendance-table{min-width:600px}
.student-search .search-control{margin-top:6px}.student-search .search-control .form-input{margin-top:0}
.roster-warning{display:flex;align-items:center;gap:14px;margin:0!important;padding:15px 18px!important;border-color:#f4c86b!important;background:#fffaf0!important}.roster-warning>i{display:grid;width:40px;height:40px;flex:0 0 40px;place-items:center;border-radius:11px;background:#fff0c8;color:#a96800;font-size:1.15rem}.roster-warning>div{display:flex;min-width:0;flex:1;flex-direction:column;gap:3px}.roster-warning strong{color:#684800}.roster-warning span{color:#876b32;font-size:.78rem}.roster-warning .btn{flex:0 0 auto}
@media(max-width:820px){}@media(max-width:540px){}

.attendance-filter-shell .vx-filter-content { padding: clamp(12px, 2vw, 20px); background: var(--vx-surface); }
.attendance-filter-shell .attendance-filters { display: grid; gap: 14px; margin: 0; }
.attendance-filters .filter-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; }
.attendance-filters .filter-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 190px), 1fr));
    gap: 12px;
}
.attendance-filters .filter-grid label { display: grid; gap: 5px; min-width: 0; margin: 0; }
.attendance-filters > .table-secondary { margin: 0; }
.attendance-filters > .table-secondary:empty { display: none; }
</style>
@endsection
