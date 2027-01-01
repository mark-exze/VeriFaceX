@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Semester Attendance Summary - VeriFaceX')
@section('header-section', 'Insights')
@section('header-page', 'Semester Attendance Summary')
@section('header-icon', 'ri-calendar-check-line')
@section('content')
<div class="report-page">
    <x-page-hero kicker="Attendance reports" title="Semester Attendance Summary" summary="Review recorded attendance by student, course, section, and academic term." icon="ri-calendar-check-line" class="schedule-report-hero">
        <div class="report-actions no-print">
            <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'reports', $filters) }}">Back to Reports</a>
            <a class="btn btn-primary" href="{{ route(auth()->user()->teachingRoutePrefix().'reports.csv', $filters + ['format' => 'semester']) }}" data-full-navigation>Download Semester Summary</a>
        </div>
    </x-page-hero>
    @include('instructor.partials.report-filters', ['reportRoute' => auth()->user()->teachingRoutePrefix().'reports.semester', 'summaryMode' => true])
    <p class="report-retention">Recent reports cover {{ $retentionMonths }} months. Older attendance remains available in Archived older records and All retained records. No automatic deletion is performed. Missing records are not counted as absences.</p>
    <section class="card semester-attendance-summary" aria-label="Student attendance totals">
        <div class="table-container" role="region" tabindex="0" aria-label="Semester attendance summary"><table class="activity-table" aria-label="Semester attendance summary">
            <thead><tr><th scope="col">Student</th><th scope="col">Academic term</th><th scope="col">Course / Year &amp; Section</th><th scope="col">Present / Late</th><th scope="col">Recorded absences</th><th scope="col">Details</th></tr></thead>
            <tbody>
            @forelse($semesterRows as $row)
                <tr><td><strong>{{ $row['student'] }}</strong><small>{{ $row['student_id'] }}</small><small>{{ $row['recorded'] }} recorded sessions</small></td><td>{{ $row['academic_year'] }}<small>{{ $row['semester'] }}</small></td><td>{{ $row['course'] }}<small>{{ $row['section'] }}</small></td><td>{{ $row['present'] }} Present<small>{{ $row['late'] }} Late</small></td><td>{{ $row['absent'] }}</td><td><button type="button" class="btn btn-sm btn-secondary" data-attendance-details data-student="{{ $row['student'].' · '.$row['student_id'] }}" data-details-url="{{ route(auth()->user()->teachingRoutePrefix().'reports.semester.details', $filters + ['offering' => $row['offering_id'], 'student' => $row['user_id']]) }}" aria-haspopup="dialog" aria-controls="attendanceDetailsDialog">View Details</button></td></tr>
            @empty
                <tr><td colspan="6">No recorded attendance matches the selected filters.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        {{ $semesterRows->links() }}
    </section>
</div>
<dialog id="attendanceDetailsDialog" class="attendance-details-dialog" aria-labelledby="attendanceDetailsTitle" aria-describedby="attendanceDetailsStudent">
    <header><div><h2 id="attendanceDetailsTitle">Student Attendance Details</h2><p id="attendanceDetailsStudent"></p></div><button type="button" class="btn btn-secondary" data-close-attendance-details autofocus>Close</button></header>
    <div class="attendance-details-content">
        <p id="attendanceDetailsMessage" role="status" aria-live="polite"></p>
        <div class="table-container" role="region" tabindex="0" aria-label="Individual attendance records"><table aria-label="Individual attendance records"><thead><tr><th scope="col">Date</th><th scope="col">Time</th><th scope="col">Status</th><th scope="col">Course / Session</th></tr></thead><tbody id="attendanceDetailsRows"></tbody></table></div>
        <nav class="attendance-details-pages" aria-label="Attendance detail pages"><button type="button" class="btn btn-secondary" id="attendanceDetailsPrevious">Previous</button><span id="attendanceDetailsPage" role="status"></span><button type="button" class="btn btn-secondary" id="attendanceDetailsNext">Next</button></nav>
    </div>
</dialog>
@endsection
@section('extra-styles')
@include('instructor.partials.report-styles')
<style>
.attendance-details-dialog{width:min(900px,calc(100% - 24px));max-height:calc(100dvh - 32px);padding:0;border:1px solid var(--vx-border);border-radius:16px;background:var(--vx-surface);color:var(--vx-text);margin:auto}
.attendance-details-dialog::backdrop{background:rgba(7,26,18,.65)}
.attendance-details-dialog header{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px;border-bottom:1px solid var(--vx-border)}
.attendance-details-dialog h2{margin:0;font-size:1.15rem}.attendance-details-dialog header p{margin:6px 0 0;color:var(--vx-text-muted);font-size:.85rem}
.attendance-details-content{padding:20px}.attendance-details-dialog table{width:100%;min-width:580px}.attendance-details-dialog th,.attendance-details-dialog td{padding:12px;text-align:left;border-bottom:1px solid var(--vx-border);font-size:.85rem}
.attendance-details-pages{display:flex;justify-content:flex-end;align-items:center;gap:12px;padding-top:16px}.attendance-details-dialog td{white-space:pre-line}
body:has(#attendanceDetailsDialog[open]){overflow:hidden}@media(max-width:600px){.attendance-details-dialog header,.attendance-details-content{padding:14px}.attendance-details-pages{justify-content:space-between;font-size:.75rem}}
</style>
@endsection
@section('extra-scripts')
@vite('resources/js/semester-attendance-details.js')
@endsection
