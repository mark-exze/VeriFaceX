<details class="table-row-details course-schedule-details">
    <summary aria-haspopup="dialog" data-detail-title="Schedule &amp; Room">{{ $scheduleButton ?? 'Details' }} ({{ $offering->schedules->count() }})</summary>
    <h3>{{ $offering->course->course_code }} &middot; {{ $offering->course->course_title }}</h3>
    <p class="table-secondary">{{ $offering->academic_year }} &middot; {{ $offering->semester }}</p>
    <div class="course-schedule-grid">
        @forelse($offering->schedules->sortBy('start_time') as $meeting)
            <div class="course-meeting">
                <div class="course-meeting-info">
                    <span>{{ $meeting->schedule_type }}</span>
                    <strong>{{ $meeting->day_of_week }} · {{ date('g:i A', strtotime($meeting->start_time)) }}–{{ date('g:i A', strtotime($meeting->end_time)) }}</strong>
                    <small>{{ $meeting->room?->room_name ?? 'No room assigned' }} · {{ $meeting->isActive() ? 'Active' : 'Inactive' }}</small>
                </div>
                <form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().($meeting->isActive() ? 'schedules.deactivate' : 'schedules.reactivate'), $meeting) }}">
                    @csrf @method('PUT')
                    <button class="btn btn-sm {{ $meeting->isActive() ? 'btn-danger' : 'btn-primary' }}" type="submit">{{ $meeting->isActive() ? 'Deactivate' : 'Reactivate' }}</button>
                </form>
            </div>
        @empty
            <p>No meetings scheduled.</p>
        @endforelse
    </div>
</details>
