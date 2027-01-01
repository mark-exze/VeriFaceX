@extends('layouts.instructor')

@section('page-title', 'My Classes')

@section('content')
<x-page-hero title="My Classes" icon="ri-book-2-line" id="myClassesPageTitle" />

<div class="my-classes-container">
    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="top-bar">
        <form method="GET" action="{{ route('instructor.my-classes') }}" class="search-form">
            <input type="text" name="search" placeholder="Search classes by code or name..." value="{{ $search ?? '' }}">
            <button type="submit"><i class="ri-search-line"></i></button>
        </form>
        <div class="view-toggle">
            <a href="{{ route('instructor.my-classes', array_merge(request()->query(), ['view' => 'grid'])) }}" class="toggle-btn {{ ($view ?? 'grid') == 'grid' ? 'active' : '' }}">
                <i class="ri-grid-line"></i>
            </a>
            <a href="{{ route('instructor.my-classes', array_merge(request()->query(), ['view' => 'list'])) }}" class="toggle-btn {{ ($view ?? 'grid') == 'list' ? 'active' : '' }}">
                <i class="ri-list-check"></i>
            </a>
        </div>
    </div>

    @if(($view ?? 'grid') == 'grid')
    <div class="class-grid">
        @forelse($courses ?? [] as $course)
        <div class="class-card">
            <div class="class-header">
                <span class="course-code">{{ $course->code }}</span>
                <span class="course-id">ID: {{ $course->course_id }}</span>
            </div>
            <h3 class="course-name">{{ $course->name }}</h3>
            <div class="course-schedule">
                <i class="ri-time-line"></i>
{{ $course->time_in ? \Carbon\Carbon::parse($course->time_in)->format('g:i a') : '--:--' }} – {{ $course->time_out ? \Carbon\Carbon::parse($course->time_out)->format('g:i a') : '--:--' }}
            </div>
            @if($course->room)
            <div class="course-room">
                <i class="ri-map-pin-line"></i>
                {{ $course->room }}
            </div>
            @endif
            <div class="course-students">
                <i class="ri-team-line"></i>
                {{ $course->student_count ?? 0 }} students enrolled
            </div>
            <div class="class-actions">
                <a href="{{ route('instructor.class-roster', $course->course_id) }}" class="btn-action">
                    <i class="ri-user-line"></i> View Roster
                </a>
                <a href="{{ route('instructor.attendance-records', ['course_id' => $course->course_id]) }}" class="btn-action secondary">
                    <i class="ri-file-list-3-line"></i> Attendance
                </a>
            </div>
        </div>
        @empty
        <div class="no-classes">
            <i class="ri-book-2-line"></i>
            <p>No classes found.</p>
        </div>
        @endforelse
    </div>
    @else
    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Subject Code</th>
                    <th>Title</th>
                    <th>Schedule</th>
                    <th>Room</th>
                    <th>Students</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($courses ?? [] as $course)
                <tr>
                    <td><strong>{{ $course->code }}</strong></td>
                    <td>{{ $course->name }}</td>
                    <td>{{ $course->time_in ? \Carbon\Carbon::parse($course->time_in)->format('g:i a') : '--:--' }} – {{ $course->time_out ? \Carbon\Carbon::parse($course->time_out)->format('g:i a') : '--:--' }}</td>
                    <td>{{ $course->room ?? '-' }}</td>
                    <td>{{ $course->student_count ?? 0 }}</td>
                    <td>
                        <a href="{{ route('instructor.class-roster', $course->course_id) }}" class="btn-link">View Roster</a>
                        <a href="{{ route('instructor.attendance-records', ['course_id' => $course->course_id]) }}" class="btn-link">Attendance</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center">No classes found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @endif
</div>

<style>
    .my-classes-container { padding: 20px; }
    .top-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
    .search-form { display: flex; gap: 10px; flex: 1; max-width: 400px; }
    .search-form input { flex: 1; padding: 10px 14px; border: 1px solid #d1d5db; border-radius: 6px; }
    .search-form button { padding: 10px 16px; background: #006341; color: white; border: none; border-radius: 6px; cursor: pointer; }
    .view-toggle { display: flex; gap: 5px; background: #f1f5f9; border-radius: 6px; padding: 4px; }
    .toggle-btn { padding: 8px 12px; background: transparent; border: none; border-radius: 4px; color: #6b7280; text-decoration: none; }
    .toggle-btn.active { background: white; color: #006341; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }

    .class-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
    .class-card { background: white; border: 1px solid #e5e7eb; border-radius: 10px; padding: 20px; transition: transform 0.2s, box-shadow 0.2s; }
    .class-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
    .class-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .course-code { background: #006341; color: white; padding: 5px 10px; border-radius: 4px; font-size: 0.85rem; font-weight: 600; }
    .course-id { font-size: 0.8rem; color: #9ca3af; }
    .course-name { margin: 0 0 12px; color: #1e293b; font-size: 1.1rem; }
    .course-schedule, .course-room, .course-students { display: flex; align-items: center; gap: 8px; color: #6b7280; margin: 8px 0; font-size: 0.9rem; }
    .class-actions { display: flex; gap: 10px; margin-top: 16px; padding-top: 16px; border-top: 1px solid #f1f5f9; }
    .btn-action { display: flex; align-items: center; gap: 6px; padding: 8px 14px; background: #006341; color: white; text-decoration: none; border-radius: 6px; font-size: 0.85rem; }
    .btn-action:hover { background: #004d33; }
    .btn-action.secondary { background: #f1f5f9; color: #374151; }
    .btn-action.secondary:hover { background: #e2e8f0; }

    .table-container { overflow-x: auto; }
    .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
    .data-table th, .data-table td { padding: 14px 16px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    .data-table th { background: #f8fafc; font-weight: 600; font-size: 0.85rem; color: #6b7280; }
    .data-table tr:last-child td { border-bottom: none; }
    .btn-link { color: #006341; text-decoration: none; margin-right: 12px; font-size: 0.9rem; }
    .btn-link:hover { text-decoration: underline; }
    .text-center { text-align: center; }

    .no-classes { grid-column: 1 / -1; text-align: center; padding: 60px 20px; background: white; border-radius: 8px; border: 1px solid #e5e7eb; }
    .no-classes i { font-size: 3rem; color: #9ca3af; }
    .no-classes p { color: #6b7280; margin-top: 10px; }

    .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
    .alert-success { background: #d1fae5; color: #065f46; }
    .alert-error { background: #fee2e2; color: #991b1b; }

    @media (max-width: 640px) {
        .top-bar { flex-direction: column; align-items: stretch; }
        .search-form { max-width: none; }
    }
</style>
@endsection