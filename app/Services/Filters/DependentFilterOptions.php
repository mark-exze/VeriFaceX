<?php

namespace App\Services\Filters;

use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Reporting\InstructorScheduleActivityReportService;
use App\Services\Reporting\SystemAuditTrailService;
use App\Services\Students\StudentActivityTimelineService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

final class DependentFilterOptions
{
    public function forPage(User $user, string $source, array $filters): array
    {
        $adminSources = ['faces', 'students', 'schedules', 'enrollments', 'attendance', 'verification', 'occupancy', 'report-attendance', 'report-sessions', 'audit'];
        abort_unless(in_array($source, [...$adminSources, 'teaching-sessions', 'teaching-reports', 'student-history'], true), 404);
        abort_unless($user->isAdministrator() || (in_array($source, ['teaching-sessions', 'teaching-reports'], true) && $user->role === 'Instructor') || ($source === 'student-history' && $user->role === 'Student'), 403);
        abort_unless(strcasecmp($user->status, 'Active') === 0, 403);
        if (in_array($source, ['audit', 'student-history', 'teaching-reports'], true)) {
            return $this->eventOptions($user, $source, $filters);
        }

        $dateColumn = null;
        if (in_array($source, ['faces', 'students'], true)) {
            $query = DB::table('users as u')->join('roles as role', 'role.role_id', '=', 'u.role_id')
                ->leftJoin('academic_sections as sec', 'sec.section_id', '=', 'u.academic_section_id')->where('role.role_name', 'Student');
            $query->whereNotIn('u.user_id', DB::table('record_archives')->where('entity_type', 'users')->select('record_id'));
            if ($source === 'faces') {
                $query->where('u.status', 'Active');
            }
            $fields = ['program' => ['sec.program'], 'year_level' => ['sec.year_level'], 'section_id' => ['sec.section_id', 'sec.program', 'sec.year_level', 'sec.section'], 'section' => ['sec.section'], 'status' => ['u.status']];
            if ($source === 'faces') {
                unset($fields['section'], $fields['status']);
                // The enrollment choice depends on the academic parents, not on an image preview.
                $fields['enrollment'] = [DB::raw("CASE WHEN EXISTS (SELECT 1 FROM face_embeddings fe WHERE fe.user_id = u.user_id) THEN 'enrolled' ELSE 'not_enrolled' END")];
            } else {
                unset($fields['section_id']);
            }
        } else {
            $base = match ($source) {
                'schedules', 'teaching-sessions' => 'schedules as sched',
                'enrollments' => 'enrollments as e',
                'attendance', 'report-attendance' => 'attendance_records as a',
                'verification' => 'verification_logs as v',
                'occupancy' => 'occupancy_logs as occ',
                default => 'attendance_sessions as s',
            };
            $query = DB::table($base);
            if (in_array($source, ['attendance', 'report-attendance'], true)) {
                $query->join('attendance_sessions as s', 's.session_id', '=', 'a.session_id')->join('attendance_statuses as ast', 'ast.status_id', '=', 'a.status_id')->leftJoin('users as student', 'student.user_id', '=', 'a.user_id');
            } elseif ($source === 'verification') {
                $query->leftJoin('attendance_sessions as s', 's.session_id', '=', 'v.session_id')->leftJoin('users as student', 'student.user_id', '=', 'v.user_id')->leftJoin('verification_types as vt', 'vt.verification_type_id', '=', 'v.verification_type_id');
            } elseif ($source === 'occupancy') {
                $query->leftJoin('attendance_sessions as s', 's.session_id', '=', 'occ.session_id')->leftJoin('cameras as cam', 'cam.camera_id', '=', 'occ.camera_id');
            }
            $offeringColumn = match ($source) {
                'schedules', 'teaching-sessions' => 'sched.offering_id', 'enrollments' => 'e.offering_id', default => 's.course_offering_id'
            };
            $query->leftJoin('course_offerings as o', 'o.offering_id', '=', $offeringColumn)
                ->leftJoin('courses as c', 'c.course_id', '=', 'o.course_id')
                ->leftJoin('academic_sections as sec', 'sec.section_id', '=', 'o.section_id')
                ->leftJoin('users as teacher', 'teacher.user_id', '=', 'o.instructor_id');
            if (in_array($source, ['teaching-sessions', 'teaching-reports'], true) && ! $user->isAdministrator()) {
                $query->where('o.instructor_id', $user->getKey());
            }
            if (in_array($source, ['schedules', 'teaching-sessions', 'enrollments'], true)) {
                $query->whereNotIn('o.offering_id', DB::table('record_archives')->where('entity_type', 'course_offerings')->select('record_id'));
                if ($source !== 'enrollments') {
                    $query->whereNotIn('sched.schedule_id', DB::table('record_archives')->where('entity_type', 'schedules')->select('record_id'));
                }
            }
            $fields = [
                'course_id' => ['o.course_id', 'c.course_code', 'c.course_title'],
                'offering_id' => ['o.offering_id', 'c.course_code', 'o.academic_year', 'o.semester'],
                'section_id' => ['o.section_id', 'sec.program', 'sec.year_level', 'sec.section'],
                'instructor_id' => ['o.instructor_id', 'teacher.last_name', 'teacher.first_name'],
            ];
            if ($source === 'enrollments') {
                $fields['status'] = ['e.status'];
            } else {
                $roomColumn = in_array($source, ['schedules', 'teaching-sessions'], true) ? 'sched.room_id' : ($source === 'occupancy' ? DB::raw('COALESCE(s.room_id, cam.room_id)') : 's.room_id');
                $query->leftJoin('rooms as room', 'room.room_id', '=', $roomColumn);
                $fields['room_id'] = [$roomColumn, 'room.room_name'];
                if ($source === 'teaching-sessions') {
                    $query->where('sched.status', 'Active')->where('o.status', 'active');
                    if (filled($filters['date'] ?? null)) {
                        $query->where('sched.day_of_week', CarbonImmutable::parse($filters['date'])->format('l'));
                    }
                    $fields['schedule_id'] = ['sched.schedule_id', 'c.course_code', 'sched.start_time', 'sched.end_time', 'room.room_name'];
                } elseif ($source === 'schedules') {
                    $fields += ['day' => ['sched.day_of_week'], 'schedule_type' => ['sched.schedule_type'], 'status' => ['sched.status']];
                } else {
                    $dateColumn = $source === 'verification' ? 'v.verified_at' : ($source === 'occupancy' ? 'occ.observed_at' : 's.session_date');
                    if (in_array($source, ['attendance', 'report-attendance'], true)) {
                        $fields += ['student_id' => ['a.user_id', 'student.university_id', 'student.last_name'], 'status_id' => ['a.status_id', 'ast.status_name'], 'attendance_status' => ['ast.status_name'], 'attendance_method' => ['a.attendance_method']];
                        if ($source === 'attendance') {
                            $fields['status'] = ['ast.status_name'];
                        }
                    } elseif ($source === 'verification') {
                        $context = DB::raw("CASE WHEN v.session_id IS NULL THEN 'off_schedule' ELSE 'scheduled' END");
                        $fields['context'] = [$context];
                        $fields['type'] = ['vt.type_name'];
                        $fields += ['student_id' => ['v.user_id', 'student.university_id', 'student.last_name'], 'result' => ['v.result']];

                    } elseif ($source === 'report-sessions') {
                        $query->leftJoin('attendance_records as a', 'a.session_id', '=', 's.session_id')->leftJoin('users as student', 'student.user_id', '=', 'a.user_id');
                        $fields += ['student_id' => ['a.user_id', 'student.university_id', 'student.last_name'], 'session_status' => ['s.status']];
                    }
                }
            }
        }
        if ($dateColumn) {
            foreach (['date' => '=', 'date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
                if (filled($filters[$key] ?? null)) {
                    $query->whereDate($dateColumn, $operator, $filters[$key]);
                }
            }
        }
        $options = [];
        $normalized = [];
        foreach ($fields as $field => $columns) {
            $select = [];
            foreach ($columns as $index => $column) {
                $select[] = DB::raw(($column instanceof Expression ? $column->getValue(DB::connection()->getQueryGrammar()) : $column).' as f'.$index);
            }
            $options[$field] = (clone $query)->select($select)->whereNotNull($columns[0])->distinct()->get()
                ->map(fn ($row) => ['value' => (string) $row->f0, 'label' => count($columns) === 1 ? (string) $row->f0 : implode(' · ', array_slice((array) $row, 1))])->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
            $selected = (string) ($filters[$field] ?? '');
            if ($selected !== '' && in_array($selected, array_column($options[$field], 'value'), true)) {
                $query->where($columns[0], $selected);
                $normalized[$field] = $selected;
            }
        }

        return ['options' => $options, 'selected' => $normalized, 'order' => array_keys($fields)];
    }

    private function eventOptions(User $user, string $source, array $filters): array
    {
        $dates = array_intersect_key($filters, array_flip(['date_from', 'date_to']));
        if ($source === 'audit') {
            $events = app(SystemAuditTrailService::class)->events($dates);
            $fields = ['audit_category' => ['category', 'category_label'], 'audit_user_id' => ['actor_id', 'actor_name']];
        } else {
            $events = $source === 'student-history'
                ? app(StudentActivityTimelineService::class)->events($user->getKey(), $dates)
                : app(InstructorScheduleActivityReportService::class)->events($user->isAdministrator() ? null : $user->getKey(), $dates);
            $sessions = AttendanceSession::whereIn('session_id', $events->pluck('session_id'))->pluck('course_offering_id', 'session_id');
            $events = $events->map(fn ($event) => $event + ['offering_id' => $sessions[$event['session_id']] ?? null]);
            $fields = $source === 'student-history'
                ? ['offering_id' => ['offering_id', 'course_code'], 'activity' => ['kind', 'kind_label'], 'status' => ['result', 'result']]
                : ['offering_ids[]' => ['offering_id', 'course_code'], 'activity' => ['kind', 'kind'], 'level' => ['level', 'level']];
        }
        $options = [];
        $selected = [];
        foreach ($fields as $name => [$valueKey, $labelKey]) {
            $choices = $events;
            if ($name === 'status') {
                $choices = $choices->where('kind', 'attendance');
            }
            $options[$name] = $choices->filter(fn ($event) => filled($event[$valueKey] ?? null))->unique($valueKey)
                ->map(fn ($event) => ['value' => (string) $event[$valueKey], 'label' => (string) ($event[$labelKey] ?? $event[$valueKey])])->sortBy('label')->values()->all();
            if ($source === 'teaching-reports' && $name === 'activity' && $events->contains('level', 'alert')) {
                $options[$name] = collect($options[$name])->keyBy('value')->put('alert', ['value' => 'alert', 'label' => 'Alerts only'])->values()->all();
            }
            $values = array_filter(explode(',', (string) ($filters[str_replace('[]', '', $name)] ?? '')));
            $valid = array_values(array_intersect($values, array_column($options[$name], 'value')));
            if ($valid) {
                $selected[$name] = str_ends_with($name, '[]') ? $valid : $valid[0];
                $events = $source === 'teaching-reports' && $name === 'activity' && $valid[0] === 'alert'
                    ? $events->where('level', 'alert')
                    : $events->filter(fn ($event) => in_array((string) ($event[$valueKey] ?? ''), $valid, true));
            }
        }

        return ['options' => $options, 'selected' => $selected, 'order' => array_keys($fields)];
    }
}
