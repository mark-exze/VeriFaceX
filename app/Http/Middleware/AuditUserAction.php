<?php

namespace App\Http\Middleware;

use App\Models\SystemLog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditUserAction
{
    private const ALREADY_AUDITED = [
        'admin.face-enrollment.store',
        'admin.face-reenrollment-requests.approve',
        'admin.face-reenrollment-requests.reject',
        'student.face-enrollment.store',
        'safeguards.preview',
        'camera-stream.exchange',
        'admin.activities.reset',
    ];

    private const SENSITIVE_READS = [
        'admin.reports', 'admin.teaching.reports', 'admin.teaching.reports.csv',
        'admin.teaching.reports.semester', 'admin.teaching.reports.semester.details',
        'admin.evaluations.export', 'admin.verification-activity',
        'admin.face-reenrollment-requests.index', 'admin.face-reenrollment-requests.reference-image',
        'admin.evidence.entries.show', 'admin.evidence.verifications.show',
    ];

    private const TARGET_IDS = ['id', 'student_id', 'student_ids', 'user_id', 'user_ids', 'offering_id', 'course_offering_id', 'course_id', 'section_id', 'academic_section_id', 'room_id', 'schedule_id', 'schedule_ids', 'existing_schedule_ids', 'session_id', 'enrollment_id', 'enrollment_ids', 'remove_ids', 'record_ids', 'request_id', 'request_ids', 'instructor_id', 'ids'];

    private const TRACKED_MODELS = ['User', 'Course', 'CourseOffering', 'AcademicSection', 'Enrollment', 'Room', 'Schedule', 'AttendanceSession', 'AttendanceRecord', 'Device', 'Camera', 'FaceReenrollmentRequest', 'PasswordChangeRequest', 'Activity'];

    public static function captureModel(string $event, array $models): void
    {
        $request = app('request');
        $model = $models[0] ?? null;
        if (! $request instanceof Request || ! $request->attributes->get('admin_audit_capture') || ! $model instanceof Model) {
            return;
        }
        $entity = class_basename($model);
        if (! in_array($entity, self::TRACKED_MODELS, true) || ! is_numeric($model->getKey())) {
            return;
        }
        $targets = $request->attributes->get('admin_audit_targets', []);
        $key = $entity.':'.$model->getKey();
        if (count($targets) < 100 || isset($targets[$key])) {
            $targets[$key] = ['entity' => $entity, 'id' => (int) $model->getKey(), 'operation' => str($event)->after('eloquent.')->before(':')->toString()];
            $request->attributes->set('admin_audit_targets', $targets);
        }
    }

    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $routeName = $request->route()?->getName();
        $admin = $actor?->isAdministrator() ?? false;
        $sensitiveRead = $admin && in_array($routeName, self::SENSITIVE_READS, true);
        if ($admin && ! $request->isMethodSafe()) {
            $request->attributes->set('admin_audit_capture', true);
        }
        try {
            $response = $next($request);
        } finally {
            $request->attributes->remove('admin_audit_capture');
        }

        if ($sensitiveRead) {
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        if (! $actor || ! $routeName || ($request->isMethodSafe() && ! $sensitiveRead) || $request->attributes->get('destructive_audited')) {
            return $response;
        }

        if ((str_starts_with($routeName, 'api.') && ! ($admin && $routeName === 'api.facial-verification.verify')) || in_array($routeName, ['admin.session.heartbeat', 'safeguards.preview', 'camera-stream.exchange'], true)) {
            return $response;
        }

        $failed = $response->getStatusCode() >= 400 || ($request->hasSession() && array_intersect(['error', 'errors'], $request->session()->get('_flash.new', [])));
        if ($failed && ! $admin) {
            return $response;
        }
        if (! $failed && in_array($routeName, self::ALREADY_AUDITED, true)) {
            return $response;
        }

        SystemLog::create([
            'user_id' => $actor->user_id,
            'action' => $failed ? $routeName.'.failed' : $routeName,
            'description' => $admin ? $this->adminDescription($request, $failed) : $this->description($request, $routeName),
            'ip_address' => $request->ip(),
            'timestamp' => now(),
        ]);

        return $response;
    }

    private function adminDescription(Request $request, bool $failed): string
    {
        $ids = [];
        foreach ($request->route()?->parameters() ?? [] as $name => $value) {
            $id = $value instanceof Model ? $value->getKey() : $value;
            if (is_scalar($id) && ctype_digit((string) $id)) {
                $ids[$name] = [(int) $id];
            }
        }
        if (! $failed && ! $request->isMethodSafe()) {
            foreach (self::TARGET_IDS as $name) {
                $values = is_array($request->input($name)) ? $request->input($name) : [$request->input($name)];
                $values = array_values(array_unique(array_map('intval', array_filter($values, fn ($id) => is_scalar($id) && ctype_digit((string) $id)))));
                if ($values !== []) {
                    $ids[$name] = array_slice($values, 0, 100);
                }
            }
        }

        return json_encode(['audit_version' => 1, 'method' => $request->method(), 'outcome' => $failed ? 'Failed' : 'Completed', 'target_ids' => $ids, 'targets' => $failed ? [] : array_values($request->attributes->get('admin_audit_targets', []))], JSON_THROW_ON_ERROR);
    }

    private function description(Request $request, string $routeName): string
    {
        $operation = str($routeName)->afterLast('.')->replace('-', ' ')->headline()->lower();
        $area = str($routeName)->beforeLast('.')->replace(['admin.', 'instructor.', 'student.', '.', '-'], ['', '', '', ' ', ' '])->headline();

        return trim("{$area}: {$operation} completed via {$request->method()}.");
    }
}
