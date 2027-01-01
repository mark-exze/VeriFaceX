<?php

namespace App\Services\Security;

use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\FaceReenrollmentRequest;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class DestructiveActionGuard
{
    public function supports(Request $request): bool
    {
        if (in_array($request->route()?->getName(), ['admin.data.destroy', 'admin.data.archive', 'admin.data.restore', 'instructor.courses.deactivate', 'instructor.courses.destroy'], true)) {
            return true;
        }
        if (in_array($request->route()?->getName(), ['instructor.attendance-sessions.cancel', 'admin.teaching.attendance-sessions.cancel'], true)) {
            return true;
        }

        return (bool) preg_match('/^(admin\.(students|faculty)\.(destroy|reactivate|update|bulk-deactivate|bulk-reactivate|bulk-status)|admin\.(courses|rooms|schedules)\.(destroy|deactivate|reactivate|update)|admin\.course-offerings\.(destroy|update)|admin\.enrollments\.destroy|instructor\.schedules\.destroy|(instructor|admin\.teaching)\.(courses\.update|schedules\.(deactivate|reactivate)|enrollment\.(remove|enroll))|admin\.face-enrollment\.store|admin\.face-reenrollment-requests\.(approve|reject))$/', $request->route()?->getName() ?? '');
    }

    public function describe(Request $request): ?array
    {
        if ($request->routeIs('admin.schedules.destroy', 'admin.course-offerings.destroy', 'instructor.courses.destroy')) {
            $request->route()->setParameter('type', $request->routeIs('admin.schedules.destroy') ? 'schedules' : 'course_offerings');
            $request->merge(['record_ids' => [(int) ($request->route('id') ?? $request->route('course'))]]);

            return app(RecordArchiveService::class)->describe($request);
        }
        if ($request->routeIs('admin.data.archive', 'admin.data.restore')) {
            return app(RecordArchiveService::class)->describe($request);
        }
        if ($request->route()?->getName() === 'admin.data.destroy') {
            return app(PermanentDeletionService::class)->describe($request);
        }
        $route = $request->route();
        $name = $route?->getName() ?? '';
        $model = null;
        $ids = [];
        $status = null;
        $bulk = false;
        $permanent = false;
        $password = false;
        $entity = '';
        $operation = '';

        if (in_array($name, ['instructor.attendance-sessions.cancel', 'admin.teaching.attendance-sessions.cancel'], true)) {
            $entity = 'attendance session';
            $model = AttendanceSession::class;
            $ids = [$this->id($route->parameter('attendanceSession'))];
            $status = 'cancelled';
            $operation = 'Cancel attendance session';
        } elseif (preg_match('/^admin\.(students|faculty)\.(destroy|reactivate|update|bulk-deactivate|bulk-reactivate|bulk-status)$/', $name, $match)) {
            $entity = $match[1] === 'students' ? 'Student' : 'Instructor';
            $model = User::class;
            $bulk = str_starts_with($match[2], 'bulk-');
            $ids = $bulk ? $this->ids($request, $entity === 'Student' ? 'student_ids' : 'instructor_ids') : [$this->id($route->parameter('id'))];
            $status = match ($match[2]) {
                'destroy', 'bulk-deactivate' => 'Inactive',
                'reactivate', 'bulk-reactivate' => 'Active',
                default => $request->input('status'),
            };
            $password = true;
        } elseif (preg_match('/^admin\.(courses|rooms|schedules)\.(destroy|deactivate|reactivate|update)$/', $name, $match)) {
            $entity = $match[1];
            $model = ['courses' => Course::class, 'rooms' => Room::class, 'schedules' => Schedule::class][$entity];
            $ids = [$this->id($route->parameter('id'))];
            $permanent = $entity === 'schedules' && $match[2] === 'destroy';
            $status = match ($match[2]) {
                'destroy', 'deactivate' => 'Inactive',
                'reactivate' => 'Active',
                default => $request->input('status'),
            };
        } elseif ($name === 'admin.course-offerings.destroy' || $name === 'admin.course-offerings.update'
            || in_array($name, ['instructor.courses.update', 'admin.teaching.courses.update', 'instructor.courses.deactivate'], true)) {
            $entity = 'course offering';
            $model = CourseOffering::class;
            $ids = [$this->id($route->parameter('id') ?? $route->parameter('course'))];
            $status = str_ends_with($name, '.deactivate') ? 'inactive' : $request->input('status');
        } elseif ($name === 'instructor.schedules.destroy') {
            $entity = 'schedules';
            $model = Schedule::class;
            $ids = [$this->id($route->parameter('schedule'))];
            $permanent = true;
        } elseif (preg_match('/^(instructor|admin\.teaching)\.schedules\.(deactivate|reactivate)$/', $name, $match)) {
            $entity = 'schedules';
            $model = Schedule::class;
            $ids = [$this->id($route->parameter('schedule'))];
            $status = $match[2] === 'deactivate' ? 'Inactive' : 'Active';
        } elseif ($name === 'admin.enrollments.destroy' || in_array($name, ['instructor.enrollment.remove', 'admin.teaching.enrollment.remove'], true)) {
            $entity = 'enrollment';
            $model = Enrollment::class;
            $ids = [$this->id($route->parameter('id') ?? $route->parameter('enrollmentId'))];
            $status = 'dropped';
        } elseif (in_array($name, ['instructor.enrollment.enroll', 'admin.teaching.enrollment.enroll'], true) && $request->filled('remove_ids')) {
            $entity = 'enrollment';
            $model = Enrollment::class;
            $ids = $this->ids($request, 'remove_ids');
            $bulk = true;
            $status = 'dropped';
        } elseif ($name === 'admin.face-enrollment.store') {
            $entity = 'Student';
            $model = User::class;
            $ids = [$this->id($route->parameter('student'))];
            if (! DB::table('face_embeddings')->where('user_id', $ids[0])->exists() && ! DB::table('face_images')->where('user_id', $ids[0])->exists()) {
                return null;
            }
            $password = true;
            $operation = 'Replace face templates';
        } elseif (in_array($name, ['admin.face-reenrollment-requests.approve', 'admin.face-reenrollment-requests.reject'], true)) {
            $entity = 'face replacement request';
            $model = FaceReenrollmentRequest::class;
            $ids = [$this->id($route->parameter('reenrollmentRequest'))];
            $password = false;
            $operation = str_ends_with($name, '.approve') ? 'Replace face templates' : 'Reject face replacement';
        } else {
            return null;
        }

        $actor = User::whereKey($request->user()?->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($actor->status === 'Active', 403, 'An active account is required.');
        abort_unless($actor->isAdministrator() || (str_starts_with($name, 'instructor.') && $actor->role === 'Instructor'), 403);
        $query = $model::query()->whereKey($ids)->orderBy((new $model)->getKeyName())->lockForUpdate();
        $records = $query->get();
        if ($records->count() !== count($ids)) {
            throw ValidationException::withMessages(['action' => 'A selected record is no longer available. Refresh the page and review your selection.']);
        }
        $impact = [];
        foreach ($records as $record) {
            if (Schema::hasTable('record_archives') && DB::table('record_archives')->where('entity_type', $record->getTable())->where('record_id', $record->getKey())->exists()) {
                throw ValidationException::withMessages(['action' => 'Restore this record from Archive before changing availability.']);
            }
            $this->authorizeRecord($actor, $record, $entity, $bulk);
            if ($record instanceof CourseOffering) {
                if ($status === 'inactive' && $record->attendanceSessions()->where('status', 'open')->exists()) {
                    throw ValidationException::withMessages(['action' => 'Close the open attendance session before archiving this offering.']);
                }
                foreach ((array) $request->input('schedules', []) as $meeting) {
                    if (! is_array($meeting) || empty($meeting['schedule_id']) || ! isset($meeting['status'])) {
                        continue;
                    }
                    $existing = $record->schedules()->whereKey($meeting['schedule_id'])->lockForUpdate()->first();
                    if ($existing && $existing->status !== $meeting['status']) {
                        throw ValidationException::withMessages(['schedules' => 'Use the separate Deactivate or Reactivate schedule action to review availability changes.']);
                    }
                }
            }
            if ($record instanceof Schedule && $status === 'Inactive' && $record->attendanceSessions()->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['action' => 'Close the open attendance session before deactivating this schedule.']);
            }
            if ($record instanceof Course && $status === 'Inactive' && $record->offerings()->exists()) {
                throw ValidationException::withMessages(['action' => 'This course is used by course offerings and cannot be deactivated.']);
            }
            $this->addImpact($impact, $record);
            if ($record instanceof Enrollment) {
                abort_if($request->filled('offering_id') && $record->offering_id !== $request->integer('offering_id'), 403);
                if ($record->getRawOriginal('status') === 'completed') {
                    throw ValidationException::withMessages(['action' => 'Completed enrollments are historical records and cannot be withdrawn.']);
                }
            }
        }
        if ($status === null && $operation === '') {
            return null;
        }
        $states = $records->map(fn ($record) => [$record->getKey(), $record->getRawOriginal('status'), $record->getRawOriginal('updated_at')])->all();
        $changed = $status === null || $permanent ? $records->count() : $records->filter(fn ($record) => $record->getRawOriginal('status') !== $status)->count();
        if (! $changed && str_ends_with($name, '.update')) {
            return null;
        }
        if (! $changed) {
            throw ValidationException::withMessages(['action' => 'These records already have that status. Refresh the page before continuing.']);
        }
        if ($permanent && array_sum(array_column($impact, 'count')) > 0) {
            throw ValidationException::withMessages(['action' => 'This schedule has linked records. Use Deactivate to preserve its attendance and enrollment references.']);
        }
        $password = $password || $bulk || $permanent || array_sum(array_column($impact, 'count')) > 0;
        $operation = $operation ?: match (true) {
            $permanent => 'Delete unused schedule',
            $model === Enrollment::class => 'Withdraw enrollment',
            $model === CourseOffering::class && $status === 'inactive' => 'Deactivate course offering',
            $model === CourseOffering::class && $status === 'completed' => 'Complete course offering',
            $model === CourseOffering::class && $status === 'cancelled' => 'Cancel course offering',
            in_array($status, ['Active', 'active'], true) => 'Reactivate',
            default => 'Deactivate',
        };
        $phrase = $permanent ? 'DELETE' : ($bulk ? strtoupper(strtok($operation, ' ')) : null);
        if ($model === Enrollment::class || $request->routeIs('instructor.courses.deactivate', 'instructor.schedules.deactivate', 'instructor.schedules.reactivate', 'admin.face-reenrollment-requests.approve', 'admin.face-reenrollment-requests.reject')) {
            $password = false;
            $phrase = null;
        }
        if ($actor->isAdministrator() && in_array($operation, ['Deactivate', 'Reactivate', 'Deactivate course offering', 'Complete course offering', 'Cancel course offering'], true)) {
            $password = false;
            $phrase = null;
        }
        $binding = [$actor->getKey(), $name, $ids, $status, $states, $impact, $request->only(['student_ids', 'remove_ids', 'offering_id'])];

        return [
            'action' => $name,
            'entity' => $entity,
            'ids' => $ids,
            'title' => $operation,
            'label' => $records->count() === 1 ? $this->label($records->first()) : $records->count().' selected '.$entity.' records',
            'count' => $changed,
            'selected_count' => $records->count(),
            'consequence' => match ($operation) {
                'Delete unused schedule' => 'Permanently deletes this unused schedule. This cannot be undone.',
                'Replace face templates' => 'Replaces existing face templates and retires their reference files. Attendance, verification and audit history is preserved.',
                'Reject face replacement' => 'Rejects the pending request and discards its pending biometric material. Current active templates and historical records are preserved.',
                'Deactivate course offering' => 'Stops this offering from starting new attendance sessions and appearing in active schedules. Enrollment, schedule and historical records are preserved. Reactivate it when needed.',
                'Withdraw enrollment' => 'Withdraws the selected memberships from the active roster. Existing attendance and meeting assignments are preserved. Eligible students can be enrolled again.',
                'Cancel attendance session' => 'Cancels this scheduled session. Existing attendance, verification and occupancy records are preserved.',
                'Deactivate' => $model === User::class ? 'Disables sign-in and protected portal access for the selected accounts, including existing sessions on their next protected request. All linked history is preserved.' : 'Makes the selected records unavailable for new operations. Existing historical records are preserved.',
                'Reactivate' => $model === User::class ? 'Restores sign-in and portal access to the selected accounts. Existing credentials and historical records are preserved.' : 'Restores availability after the existing schedule and room checks pass. Historical records are preserved.',
                default => 'Changes availability or membership. Existing attendance, verification, occupancy and audit history is preserved.',
            },
            'related' => array_map(fn ($entry) => $entry['count'], $impact),
            'related_effects' => array_combine(array_keys($impact), array_map(fn ($table) => $operation === 'Replace face templates' && in_array($table, ['face_embeddings', 'face_images'], true) ? 'replaced or retired' : ($operation === 'Deactivate course offering' && in_array($table, ['schedules', 'enrollments'], true) ? 'unavailable for new operations; retained' : 'preserved'), array_keys($impact))),
            'password_required' => $password,
            'confirmation_phrase' => $phrase,
            'digest' => hash('sha256', json_encode($binding, JSON_THROW_ON_ERROR)),
        ];
    }

    public function token(array $plan, User $actor): string
    {
        return Crypt::encryptString(json_encode(['actor' => $actor->getKey(), 'digest' => $plan['digest'], 'expires' => now()->addMinutes(5)->timestamp], JSON_THROW_ON_ERROR));
    }

    public function verifyToken(Request $request, array $plan): void
    {
        try {
            $token = json_decode(Crypt::decryptString((string) $request->input('deletion_token')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $token = [];
        }
        if (($token['actor'] ?? null) !== $request->user()->getKey() || ($token['expires'] ?? 0) < now()->timestamp
            || ! hash_equals($plan['digest'], $token['digest'] ?? '')) {
            throw ValidationException::withMessages(['deletion_token' => 'The action or its impact changed, or confirmation expired. Review a fresh confirmation before continuing.']);
        }
    }

    private function ids(Request $request, string $field): array
    {
        $data = $request->validate([$field => ['required', 'array', 'min:1', 'max:100'], $field.'.*' => ['required', 'integer', 'distinct', 'min:1']]);
        $ids = array_map('intval', $data[$field]);
        sort($ids);

        return $ids;
    }

    private function id(mixed $value): int
    {
        return $value instanceof Model ? (int) $value->getKey() : (int) $value;
    }

    private function authorizeRecord(User $actor, Model $record, string $entity, bool $bulk): void
    {
        if ($record instanceof User) {
            abort_if($record->is($actor), 403, 'You cannot deactivate or delete your own account.');
            if ($record->isAdministrator()) {
                $remaining = User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->where('status', 'Active')->whereKeyNot($record->getKey())->count();
                abort(403, $remaining === 0 ? 'The last active administrator must be preserved.' : 'Administrator accounts cannot be changed through student or instructor management.');
            }
            if ($record->role !== $entity && $bulk) {
                throw ValidationException::withMessages([$entity === 'Student' ? 'student_ids' : 'instructor_ids' => 'Every selected account must have the requested role.']);
            }
            abort_unless($record->role === $entity, 404);
        }
        if (! $actor->isAdministrator()) {
            $offering = $record instanceof CourseOffering ? $record : $record->offering;
            abort_unless($offering?->instructor_id === $actor->getKey(), $record instanceof Enrollment ? 403 : 404);
        }
    }

    private function addImpact(array &$impact, Model $record): void
    {
        $references = match (true) {
            $record instanceof User => ['attendance_records' => ['user_id', $record->getKey()], 'verification_logs' => ['user_id', $record->getKey()], 'enrollments' => ['student_id', $record->getKey()], 'course_offerings' => ['instructor_id', $record->getKey()], 'face_embeddings' => ['user_id', $record->getKey()], 'face_images' => ['user_id', $record->getKey()]],
            $record instanceof CourseOffering => ['schedules' => ['offering_id', $record->getKey()], 'enrollments' => ['offering_id', $record->getKey()], 'attendance_sessions' => ['course_offering_id', $record->getKey()]],
            $record instanceof Schedule => ['attendance_sessions' => ['schedule_id', $record->getKey()], 'enrollments' => ['schedule_id', $record->getKey()]],
            $record instanceof AttendanceSession => ['attendance_records' => ['session_id', $record->getKey()], 'verification_logs' => ['session_id', $record->getKey()], 'occupancy_logs' => ['session_id', $record->getKey()]],
            $record instanceof Enrollment => ['attendance_records' => ['user_id', $record->student_id]],
            $record instanceof Course => ['course_offerings' => ['course_id', $record->getKey()]],
            $record instanceof Room => ['schedules' => ['room_id', $record->getKey()], 'attendance_sessions' => ['room_id', $record->getKey()], 'cameras' => ['room_id', $record->getKey()], 'devices' => ['room_id', $record->getKey()]],
            $record instanceof FaceReenrollmentRequest => ['face_embeddings' => ['user_id', $record->student_id], 'face_images' => ['user_id', $record->student_id]],
            default => [],
        };
        foreach ($references as $table => [$column, $value]) {
            $query = DB::table($table)->where($column, $value);
            if ($record instanceof Enrollment) {
                $query->whereIn('session_id', DB::table('attendance_sessions')->where('course_offering_id', $record->offering_id)->select('session_id'));
            }
            $count = $query->count();
            $impact[$table]['count'] = ($impact[$table]['count'] ?? 0) + $count;
        }
        if ($record instanceof CourseOffering || $record instanceof Schedule || $record instanceof Room) {
            $column = match (true) {
                $record instanceof CourseOffering => 'course_offering_id',
                $record instanceof Schedule => 'schedule_id',
                default => 'room_id',
            };
            $sessions = DB::table('attendance_sessions')->where($column, $record->getKey())->select('session_id');
            foreach (['attendance_records', 'verification_logs', 'occupancy_logs'] as $table) {
                $query = DB::table($table)->whereIn('session_id', $sessions);
                if ($record instanceof Room && $table === 'occupancy_logs') {
                    $query->orWhereIn('camera_id', DB::table('cameras')->where('room_id', $record->getKey())->select('camera_id'));
                }
                $impact[$table]['count'] = ($impact[$table]['count'] ?? 0) + $query->count();
            }
        }
    }

    private function label(Model $record): string
    {
        return match (true) {
            $record instanceof User => $record->name_with_middle_initial,
            $record instanceof Course => $record->course_code,
            $record instanceof Room => $record->room_name,
            default => class_basename($record).' #'.$record->getKey(),
        };
    }
}
