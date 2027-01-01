    <x-filter-panel class="no-print report-search-toolbar" :active="request()->anyFilled(['offering_ids', 'date_from', 'date_to', 'activity', 'level', 'search', 'academic_year', 'semester', 'course_id', 'section_id', 'retention'])">
        <x-slot:search>
            <div class="report-search"><label class="filter-search-field">{{ $summaryMode ? 'Search students' : 'Search activity' }}
                <span class="input-with-icon"><i class="ri-search-line" aria-hidden="true"></i><input class="form-input" type="search" name="search" form="instructorReportFilters" value="{{ $filters['search'] ?? '' }}" placeholder="{{ $summaryMode ? 'Student name or university ID' : 'Student, course, room, or event' }}"></span>
            </label><button class="btn btn-secondary" type="submit" form="instructorReportFilters">Search</button></div>
        </x-slot:search>
        <form id="instructorReportFilters" method="GET" action="{{ route($reportRoute) }}" class="report-filter-grid">
            @if($summaryMode)
            <label>Sort by<select name="sort" class="form-input">@foreach(['student' => 'Student', 'term' => 'Academic term', 'course' => 'Course and section'] as $value => $label)<option value="{{ $value }}" @selected(($filters['sort'] ?? 'student') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label>Order<select name="direction" class="form-input"><option value="asc" @selected(($filters['direction'] ?? 'asc') === 'asc')>Ascending</option><option value="desc" @selected(($filters['direction'] ?? 'asc') === 'desc')>Descending</option></select></label>
            @endif
            <label>Academic year<select class="form-input" name="academic_year"><option value="">All academic years</option>@foreach($offerings->pluck('academic_year')->unique()->sortDesc() as $year)<option value="{{ $year }}" @selected(($filters['academic_year'] ?? '') === $year)>{{ $year }}</option>@endforeach</select></label>
            <label>Semester<select class="form-input" name="semester"><option value="">All semesters</option>@foreach($offerings->pluck('semester')->unique()->sort() as $semester)<option value="{{ $semester }}" @selected(($filters['semester'] ?? '') === $semester)>{{ $semester }}</option>@endforeach</select></label>
            <label>Course<select class="form-input" name="course_id"><option value="">All courses</option>@foreach($offerings->unique('course_id')->sortBy('course.course_code') as $offering)<option value="{{ $offering->course_id }}" @selected((string) ($filters['course_id'] ?? '') === (string) $offering->course_id)>{{ $offering->course->course_code }}</option>@endforeach</select></label>
            <label>Year &amp; Section<select class="form-input" name="section_id"><option value="">All sections</option>@foreach($offerings->whereNotNull('section_id')->unique('section_id')->sortBy('section.display_name') as $offering)<option value="{{ $offering->section_id }}" @selected((string) ($filters['section_id'] ?? '') === (string) $offering->section_id)>{{ $offering->section?->display_name }}</option>@endforeach</select></label>
            <label>Report records<select class="form-input" name="retention">@foreach(['recent' => 'Recent '.$retentionMonths.' months', 'archive' => 'Archived older records', 'all' => 'All retained records'] as $value => $label)<option value="{{ $value }}" @selected(($filters['retention'] ?? 'recent') === $value)>{{ $label }}</option>@endforeach</select></label>
            <fieldset class="offering-filter">
                <legend>Course offerings</legend>
                <details class="report-offering-picker" data-report-picker data-empty="All offerings">
                    <summary data-offering-count>Choose course offerings</summary>
                    <div class="report-offering-options">
                        @forelse($offerings->groupBy(fn ($offering) => $offering->academic_year.' / '.($offering->section?->display_name ?? 'No section')) as $group => $members)
                            <fieldset data-offering-group>
                                <legend>{{ $group }}</legend>
                                <label class="report-group-toggle" hidden><input type="checkbox" data-select-group> Select this group</label>
                                @foreach($members as $offering)
                                    <label>
                                        <input type="checkbox" name="offering_ids[]" value="{{ $offering->offering_id }}" @checked(in_array($offering->offering_id, $filters['offering_ids'] ?? []))>
                                        <span>{{ $offering->course->course_code }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @empty
                            <span>No course offerings available.</span>
                        @endforelse
                    </div>
                </details>
                <small>Leave unchecked to include all offerings.</small>
            </fieldset>
            <label>Date from<input class="form-input" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></label>
            <label>Date to<input class="form-input" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></label>
            @unless($summaryMode)
            <fieldset class="report-choice">
                <legend>Activity</legend>
                <details class="report-offering-picker" data-report-picker data-empty="All activity">
                    <summary data-offering-count>All activity</summary>
                    <div class="report-offering-options">
                        @foreach(['barcode' => 'Barcode scans', 'face' => 'Face verification', 'attendance' => 'Attendance outcomes', 'entry' => 'Room entries', 'exit' => 'Room exits', 'alert' => 'Alerts only'] as $value => $label)
                            <label><input type="checkbox" name="activity[]" value="{{ $value }}" @checked(in_array($value, $filters['activity'] ?? [], true))> {{ $label }}</label>
                        @endforeach
                    </div>
                </details>
            </fieldset>
            <fieldset class="report-choice">
                <legend>Result</legend>
                <details class="report-offering-picker" data-report-picker data-empty="All results">
                    <summary data-offering-count>All results</summary>
                    <div class="report-offering-options">
                        @foreach(['success' => 'Successful / confirmed', 'info' => 'Recorded', 'warning' => 'Warning', 'alert' => 'Alert / rejected'] as $value => $label)
                            <label><input type="checkbox" name="level[]" value="{{ $value }}" @checked(in_array($value, $filters['level'] ?? [], true))> {{ $label }}</label>
                        @endforeach
                    </div>
                </details>
            </fieldset>
            @endunless
            <div class="report-filter-actions">
                <a class="btn btn-secondary" href="{{ route($reportRoute) }}">Reset</a>
                <button class="btn btn-primary" type="submit">Apply filters</button>
            </div>
        </form>
    </x-filter-panel>
