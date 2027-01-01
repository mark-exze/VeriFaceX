<?php

namespace App\Services\Reporting;

use App\Models\AttendanceRecord;
use App\Models\OccupancyLog;
use App\Models\SystemLog;
use App\Models\VerificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SystemAuditTrailService
{
    public const CATEGORIES = [
        'authentication' => 'Authentication',
        'accounts' => 'Accounts',
        'academic' => 'Academic Setup',
        'biometrics' => 'Biometrics',
        'verification' => 'Verification',
        'attendance' => 'Attendance',
        'occupancy' => 'Entry / Exit',
        'monitoring' => 'Monitoring',
        'system' => 'System',
    ];

    /**
     * Request-scoped memo of built event sets, keyed by filter.
     *
     * Controllers build one page and one summary from the same filters. Without
     * this the audit report reads and maps every matching row twice per request.
     */
    private array $eventCache = [];

    public function paginate(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $events = $this->events($filters);
        $page = max(1, request()->integer('audit_page', 1));

        return new LengthAwarePaginator(
            $events->forPage($page, $perPage)->values(),
            $events->count(),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => 'audit_page',
                'query' => request()->query(),
            ]
        );
    }

    /**
     * The newest $limit events across every source.
     *
     * `events()` loads and maps every matching row, which for an unfiltered
     * request is the entire history of four tables, so asking it for ten rows
     * cost the same as asking for all of them. Each source is instead ordered and
     * limited in SQL first. Taking the newest $limit from each source is enough
     * to produce the correct global newest $limit: a row that is not among its own
     * source's newest $limit cannot be among the merged newest $limit either.
     *
     * A free-text search matches fields that only exist after mapping, so that
     * one filter still falls back to the full build.
     */
    public function recent(int $limit = 10, array $filters = []): Collection
    {
        $limit = max(1, $limit);

        if (($filters['audit_search'] ?? '') !== '' || ($filters['audit_action'] ?? '') !== '') {
            return $this->events($filters)->take($limit);
        }

        $category = $filters['audit_category'] ?? null;
        $events = collect();

        if (! $category || in_array($category, ['authentication', 'accounts', 'academic', 'biometrics', 'monitoring', 'system'], true)) {
            $events = $events->merge(
                $this->systemLogQuery($filters)
                    ->with('user.role')
                    ->orderByDesc('timestamp')->limit($limit)
                    ->get()
                    ->map(fn (SystemLog $log): array => $this->systemEvent($log))
                    ->when($category, fn (Collection $items) => $items->where('category', $category))
            );
        }

        if (! $category || $category === 'verification') {
            $events = $events->merge(
                $this->verificationQuery($filters)
                    ->with(['user', 'type', 'device.room', 'session.opener.role', 'session.room', 'session.offering.course'])
                    ->orderByDesc('verified_at')->limit($limit)
                    ->get()
                    ->map(fn (VerificationLog $log): array => $this->verificationEvent($log))
            );
        }

        if (! $category || $category === 'attendance') {
            $events = $events->merge(
                $this->attendanceQuery($filters)
                    ->with(['user', 'status', 'session.opener.role', 'session.room', 'session.offering.course'])
                    ->orderByDesc(DB::raw('COALESCE(check_in_at, created_at)'))->limit($limit)
                    ->get()
                    ->map(fn (AttendanceRecord $record): array => $this->attendanceEvent($record))
            );
        }

        if (! $category || $category === 'occupancy') {
            $events = $events->merge(
                $this->occupancyQuery($filters)
                    ->with(['camera', 'session.opener.role', 'session.room', 'session.offering.course'])
                    ->orderByDesc('observed_at')->limit($limit)
                    ->get()
                    ->map(fn (OccupancyLog $log): array => $this->occupancyEvent($log))
            );
        }

        return $events->sortByDesc('occurred_at')->values()->take($limit);
    }

    public function summary(array $filters = []): array
    {
        // When this request has already built the full event set — the audit
        // report does, for its paginator — the counts are free from that set and
        // re-reading the sources would double the queries for no new information.
        if (isset($this->eventCache[$this->filterKey($filters)])) {
            return $this->mappedSummary($filters);
        }

        return $this->canCountWithoutMapping($filters)
            ? $this->countedSummary($filters)
            : $this->mappedSummary($filters);
    }

    /**
     * Whether the counts can be produced without loading the rows.
     *
     * A free-text search and a user filter both match fields that only exist
     * after mapping, and the system categories other than authentication are
     * derived by string rules over the action text, so those keep the exact
     * previous behaviour. The dashboard passes no filters at all and is the case
     * that matters for load time.
     */
    private function canCountWithoutMapping(array $filters): bool
    {
        return ($filters['audit_search'] ?? '') === ''
            && ($filters['audit_action'] ?? '') === ''
            && ! isset($filters['audit_user_id'])
            && ! in_array($filters['audit_category'] ?? null, ['accounts', 'academic', 'biometrics', 'monitoring', 'system'], true);
    }

    /**
     * The same figures as mappedSummary(), read as aggregate counts.
     */
    private function countedSummary(array $filters): array
    {
        $category = $filters['audit_category'] ?? null;
        $wanted = fn (string $name): bool => $category === null || $category === $name;

        // System categories are derived by string rules over the action text.
        // Only the action column is read, and only from the administrative log,
        // which holds one row per action rather than one per attendance or
        // crossing. systemCategory stays the single source of truth instead of
        // being duplicated as SQL LIKE patterns that could drift from it.
        $actions = $this->systemLogQuery($filters)->pluck('action');
        $systemCount = $actions->filter(
            fn (string $action) => $category === null || $this->systemCategory($action) === $category
        )->count();
        $authentication = $wanted('authentication')
            ? $actions->filter(fn (string $action) => $this->systemCategory($action) === 'authentication')->count()
            : 0;

        $today = (int) $this->systemLogQuery($filters)->whereDate('timestamp', now()->toDateString())->count();
        $counts = [];

        if ($wanted('verification')) {
            $query = $this->verificationQuery($filters);
            $counts['Verification'] = $query->count();
            $today += (int) (clone $query)->whereDate('verified_at', now()->toDateString())->count();
        }

        if ($wanted('attendance')) {
            $query = $this->attendanceQuery($filters);
            $counts['Attendance'] = $query->count();
            $today += (int) (clone $query)
                ->whereDate(DB::raw('COALESCE(check_in_at, created_at)'), now()->toDateString())
                ->count();
        }

        if ($wanted('occupancy')) {
            $query = $this->occupancyQuery($filters);
            $counts['Entry / Exit'] = $query->count();
            $today += (int) (clone $query)->whereDate('observed_at', now()->toDateString())->count();
        }

        return [
            'Total Events' => $systemCount + array_sum($counts),
            'Today' => $today,
            'Authentication' => $authentication,
            'Verification' => $counts['Verification'] ?? 0,
            'Attendance' => $counts['Attendance'] ?? 0,
            'Entry / Exit' => $counts['Entry / Exit'] ?? 0,
        ];
    }

    private function mappedSummary(array $filters): array
    {
        $events = $this->events($filters);

        return [
            'Total Events' => $events->count(),
            'Today' => $events->where(fn (array $event) => $event['occurred_at']->isToday())->count(),
            'Authentication' => $events->where('category', 'authentication')->count(),
            'Verification' => $events->where('category', 'verification')->count(),
            'Attendance' => $events->where('category', 'attendance')->count(),
            'Entry / Exit' => $events->where('category', 'occupancy')->count(),
        ];
    }

    public function events(array $filters = []): Collection
    {
        return $this->eventCache[$this->filterKey($filters)] ??= $this->buildEvents($filters);
    }

    private function filterKey(array $filters): string
    {
        ksort($filters);

        return serialize($filters);
    }

    /**
     * The four filtered source queries, shared by the full build, the bounded
     * recent list, and the counted summary so all three agree on which rows are
     * in scope.
     */
    private function systemLogQuery(array $filters): Builder
    {
        return SystemLog::query()
            ->when($filters['date_from'] ?? null, fn ($logs, $date) => $logs->whereDate('timestamp', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($logs, $date) => $logs->whereDate('timestamp', '<=', $date))
            ->when($filters['audit_user_id'] ?? null, fn ($logs, $id) => $logs->where('user_id', $id));
    }

    private function verificationQuery(array $filters): Builder
    {
        return VerificationLog::query()
            ->when($filters['date_from'] ?? null, fn ($logs, $date) => $logs->whereDate('verified_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($logs, $date) => $logs->whereDate('verified_at', '<=', $date))
            ->when($filters['audit_user_id'] ?? null, fn ($logs, $id) => $logs->where(function ($users) use ($id) {
                $users->where('user_id', $id)->orWhereHas('session', fn ($sessions) => $sessions->where('opened_by', $id));
            }));
    }

    private function attendanceQuery(array $filters): Builder
    {
        return AttendanceRecord::query()
            ->when($filters['date_from'] ?? null, fn ($records, $date) => $records->whereDate('created_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($records, $date) => $records->whereDate('created_at', '<=', $date))
            ->when($filters['audit_user_id'] ?? null, fn ($records, $id) => $records->where(function ($users) use ($id) {
                $users->where('user_id', $id)->orWhereHas('session', fn ($sessions) => $sessions->where('opened_by', $id));
            }));
    }

    private function occupancyQuery(array $filters): Builder
    {
        return OccupancyLog::query()
            ->when($filters['date_from'] ?? null, fn ($logs, $date) => $logs->whereDate('observed_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($logs, $date) => $logs->whereDate('observed_at', '<=', $date))
            ->when($filters['audit_user_id'] ?? null, fn ($logs, $id) => $logs->whereHas('session', fn ($sessions) => $sessions->where('opened_by', $id)));
    }

    private function buildEvents(array $filters): Collection
    {
        $events = collect();
        $category = $filters['audit_category'] ?? null;

        if (! $category || in_array($category, ['authentication', 'accounts', 'academic', 'biometrics', 'monitoring', 'system'], true)) {
            $systemLogs = $this->systemLogQuery($filters)
                ->with('user.role')
                ->get()
                ->map(fn (SystemLog $log): array => $this->systemEvent($log));
            $events->push(...$systemLogs->when($category, fn (Collection $items) => $items->where('category', $category)));
        }

        if (! $category || $category === 'verification') {
            $verificationLogs = $this->verificationQuery($filters)
                ->with(['user', 'type', 'device.room', 'session.opener.role', 'session.room', 'session.offering.course'])
                ->get()
                ->map(fn (VerificationLog $log): array => $this->verificationEvent($log));
            $events->push(...$verificationLogs);
        }

        if (! $category || $category === 'attendance') {
            $attendance = $this->attendanceQuery($filters)
                ->with(['user', 'status', 'session.opener.role', 'session.room', 'session.offering.course'])
                ->get()
                ->map(fn (AttendanceRecord $record): array => $this->attendanceEvent($record));
            $events->push(...$attendance);
        }

        if (! $category || $category === 'occupancy') {
            $occupancy = $this->occupancyQuery($filters)
                ->with(['camera', 'session.opener.role', 'session.room', 'session.offering.course'])
                ->get()
                ->map(fn (OccupancyLog $log): array => $this->occupancyEvent($log));
            $events->push(...$occupancy);
        }

        $search = str($filters['audit_search'] ?? '')->trim()->lower()->toString();
        if ($search !== '') {
            $events = $events->filter(function (array $event) use ($search): bool {
                return str(implode(' ', [
                    $event['action'], $event['actor_name'], $event['actor_role'],
                    $event['subject'], $event['context'], $event['result'],
                ]))->lower()->contains($search);
            });
        }

        $action = str($filters['audit_action'] ?? '')->trim()->lower()->toString();
        if ($action !== '') {
            $events = $events->filter(fn ($event) => str($event['action'])->lower()->contains($action));
        }

        return $events->sortByDesc('occurred_at')->values();
    }

    private function systemEvent(SystemLog $log): array
    {
        $category = $this->systemCategory($log->action);

        return $this->event(
            "system-{$log->log_id}",
            $log->timestamp,
            $category,
            str($log->action)->replace(['.', '-'], ' ')->headline()->toString(),
            $log->user,
            'System operation',
            $this->safeSystemDescription($log),
            str_ends_with($log->action, '.failed') ? 'Failed' : (str_contains($log->action, 'failed') || str_contains($log->action, 'blocked') ? 'Review' : 'Completed'),
            $category === 'authentication' ? 'ri-login-box-line' : 'ri-settings-3-line'
        );
    }

    private function verificationEvent(VerificationLog $log): array
    {
        $type = $log->type?->type_name ?? 'Identity';
        $result = $log->result?->value ?? (string) $log->result;
        $context = collect([
            $log->session?->offering?->course?->course_code,
            $log->session?->room?->room_name ?? $log->device?->room?->room_name,
        ])->filter()->implode(' · ');

        return $this->event(
            "verification-{$log->verification_id}",
            $log->verified_at,
            'verification',
            "{$type} verification",
            $log->session?->opener,
            $log->user ? "{$log->user->university_id} — {$log->user->full_name}" : 'Unidentified person',
            $context ?: 'Off-schedule verification',
            str($result)->headline()->toString(),
            $type === 'Face' ? 'ri-user-smile-line' : 'ri-qr-scan-2-line'
        );
    }

    private function attendanceEvent(AttendanceRecord $record): array
    {
        $status = $record->status?->status_name ?? 'Attendance';

        return $this->event(
            "attendance-{$record->attendance_id}",
            $record->check_in_at ?? $record->created_at,
            'attendance',
            "{$status} attendance recorded",
            $record->session?->opener,
            $record->user ? "{$record->user->university_id} — {$record->user->full_name}" : 'Unknown student',
            collect([$record->session?->offering?->course?->course_code, $record->session?->room?->room_name])->filter()->implode(' · '),
            str($record->attendance_method?->value ?? 'manual')->replace('_', ' ')->headline()->toString(),
            'ri-calendar-check-line'
        );
    }

    private function occupancyEvent(OccupancyLog $log): array
    {
        $direction = strtoupper($log->direction);

        return $this->event(
            "occupancy-{$log->id}",
            $log->observed_at,
            'occupancy',
            $direction === 'OUT' ? 'Exit crossing recorded' : 'Entry crossing recorded',
            $log->session?->opener,
            'Anonymous room crossing',
            collect([$log->session?->room?->room_name, $log->camera?->camera_name])->filter()->implode(' · '),
            'Occupancy '.($log->resulting_occupancy ?? 'not available'),
            $direction === 'OUT' ? 'ri-logout-box-r-line' : 'ri-login-box-line'
        );
    }

    private function event(string $id, $occurredAt, string $category, string $action, $actor, string $subject, string $context, string $result, string $icon): array
    {
        return [
            'id' => $id,
            'occurred_at' => $occurredAt,
            'category' => $category,
            'category_label' => self::CATEGORIES[$category],
            'action' => $action,
            'actor_name' => $actor?->full_name ?? 'System',
            'actor_id' => $actor?->getKey(),
            'actor_role' => $actor?->role ?? 'Automated',
            'subject' => $subject,
            'context' => $context ?: '—',
            'result' => $result,
            'icon' => $icon,
        ];
    }

    private function systemCategory(string $action): string
    {
        return match (true) {
            str_starts_with($action, 'auth.') || $action === 'logout' => 'authentication',
            str_contains($action, 'facial_') || str_contains($action, 'facial-verification') || str_contains($action, 'face-enrollment') || str_contains($action, 'reenrollment') || str_starts_with($action, 'admin.evidence.') => 'biometrics',
            str_contains($action, 'course') || str_contains($action, 'enrollment') || str_contains($action, 'schedule') || str_contains($action, 'room') => 'academic',
            str_contains($action, 'student') || str_contains($action, 'faculty') || str_contains($action, 'profile') || str_contains($action, 'password') => 'accounts',
            str_contains($action, 'attendance-session') || str_starts_with($action, 'demo.') => 'monitoring',
            default => 'system',
        };
    }

    private function safeSystemDescription(SystemLog $log): string
    {
        $decoded = json_decode((string) $log->description, true);
        if (is_array($decoded)) {
            if (($decoded['audit_version'] ?? null) === 1) {
                $parts = [];
                foreach (is_array($decoded['targets'] ?? null) ? $decoded['targets'] : [] as $target) {
                    if (is_array($target) && preg_match('/^[A-Za-z]+$/', (string) ($target['entity'] ?? '')) && is_int($target['id'] ?? null) && in_array($target['operation'] ?? '', ['created', 'updated', 'deleted'], true)) {
                        $parts[] = str($target['entity'])->headline().' #'.$target['id'].' ('.$target['operation'].')';
                    }
                }
                foreach (is_array($decoded['target_ids'] ?? null) ? $decoded['target_ids'] : [] as $name => $ids) {
                    if (! preg_match('/^[A-Za-z_]+$/', (string) $name) || ! is_array($ids)) {
                        continue;
                    }
                    $numericIds = array_filter($ids, 'is_int');
                    if ($numericIds !== []) {
                        $parts[] = str($name)->headline().': '.implode(', ', $numericIds);
                    }
                }

                return (($decoded['outcome'] ?? null) === 'Failed' ? 'Failed' : 'Completed').' · '.($parts ? implode(' · ', array_unique($parts)) : 'Administrative operation');
            }
            if (array_key_exists('template_count', $decoded)) {
                return 'Biometric enrollment audit · Student #'.((int) ($decoded['target_student_id'] ?? 0)).' · '.((int) $decoded['template_count']).' templates recorded';
            }
            $summary = [];
            foreach (['id', 'ids', 'request_ids', 'activity_id', 'attempt_id', 'target_student_id', 'affected_records', 'count', 'stage_count'] as $key) {
                $values = is_array($decoded[$key] ?? null) ? $decoded[$key] : [$decoded[$key] ?? null];
                $numbers = array_filter($values, fn ($value) => is_int($value));
                if ($numbers !== []) {
                    $summary[] = str($key)->headline().': '.implode(', ', $numbers);
                }
            }

            return $summary ? implode(' · ', $summary) : 'Recorded system operation';
        }

        if (preg_match('/\b(similarity|confidence_score|match_distance|embedding_vector|descriptor|password|barcode_value_hash)\b/i', (string) $log->description)) {
            return 'Confidential activity details withheld.';
        }

        return $log->description ?: 'System action completed.';
    }
}
