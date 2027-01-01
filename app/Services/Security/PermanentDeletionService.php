<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PermanentDeletionService
{
    public const TYPES = [
        'users' => ['Users', 'user_id', 'university_id'],
        'courses' => ['Courses', 'course_id', 'course_code'],
        'academic_sections' => ['Sections', 'section_id', 'section'],
        'course_offerings' => ['Course offerings', 'offering_id', 'semester'],
        'schedules' => ['Schedules', 'schedule_id', 'day_of_week'],
        'rooms' => ['Rooms', 'room_id', 'room_name'],
        'cameras' => ['Cameras', 'camera_id', 'camera_name'],
        'devices' => ['Devices', 'device_id', 'device_name'],
        'enrollments' => ['Enrollments', 'enrollment_id', 'student_id'],
        'attendance_sessions' => ['Attendance sessions', 'session_id', 'session_date'],
        'attendance_records' => ['Attendance records', 'attendance_id', 'user_id'],
        'verification_logs' => ['Verification records', 'verification_id', 'result'],
        'occupancy_logs' => ['Occupancy records', 'id', 'direction'],
        'face_embeddings' => ['Face templates', 'embedding_id', 'user_id'],
        'face_images' => ['Reference images', 'image_id', 'user_id'],
        'barcode_credentials' => ['Barcode credentials', 'barcode_credential_id', 'user_id'],
        'face_reenrollment_requests' => ['Face replacement requests', 'request_id', 'student_id'],
        'password_change_requests' => ['Password change requests', 'request_id', 'student_id'],
        'software_evaluations' => ['Evaluation responses', 'evaluation_id', 'user_id'],
        'reports' => ['Saved reports', 'report_id', 'report_type'],
        'entry_evidences' => ['Entry evidence', 'entry_evidence_id', 'status'],
        'verification_evidences' => ['Verification evidence', 'verification_evidence_id', 'verification_id'],
    ];

    private const OWNED_TABLES = ['academic_profiles', 'student_notifications', 'student_push_subscriptions', 'sessions', 'password_reset_tokens'];

    private const FILE_COLUMNS = ['face_images' => 'image_path', 'entry_evidences' => 'snapshot_path', 'verification_evidences' => 'snapshot_path', 'reports' => 'file_path'];

    public function selection(Request $request): array
    {
        $type = $request->route('type');
        abort_unless(isset(self::TYPES[$type]), 404);
        $data = $request->validate(['record_ids' => ['required', 'array', 'min:1', 'max:100'], 'record_ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        $ids = array_map('intval', $data['record_ids']);
        sort($ids);

        return [$type, $ids];
    }

    public function describe(Request $request): array
    {
        if (! Schema::hasTable('record_archives')) {
            throw ValidationException::withMessages(['action' => 'Apply the approved archive migration before permanent deletion.']);
        }
        $graph = $this->inspect($request);
        $archiveState = [];
        [$type, $ids] = $this->selection($request);
        $actor = $request->user();
        foreach ($graph['rows'] as $table => $rows) {
            if (! isset(self::TYPES[$table])) {
                continue;
            }
            if (DB::table('record_archives')->where('entity_type', $table)->whereIn('record_id', array_keys($rows))->count() !== count($rows)) {
                throw ValidationException::withMessages(['action' => 'Permanent deletion is available only for archived records and their archived dependents. Use Delete to Archive first.']);
            }
        }
        $counts = array_map('count', $graph['rows']);
        $effects = array_fill_keys(array_keys($counts), 'permanently deleted');
        foreach ($graph['detach'] as $table => $columns) {
            $counts[$table.' references'] = array_sum(array_map('count', $columns));
            $effects[$table.' references'] = 'cleared; records retained';
        }
        $referencedFiles = [];
        foreach (self::FILE_COLUMNS as $table => $column) {
            foreach ($graph['rows'][$table] ?? [] as $row) {
                if (! empty($row[$column])) {
                    $referencedFiles[] = $row[$column];
                }
            }
        }
        $identifier = count($ids) === 1
            ? self::TYPES[$type][0].' #'.$ids[0].' · '.$graph['rows'][$type][$ids[0]][self::TYPES[$type][2]]
            : count($ids).' selected '.self::TYPES[$type][0].' (IDs '.implode(', ', $ids).')';

        return [
            'action' => 'admin.data.destroy', 'entity' => $type, 'ids' => $ids,
            'title' => 'Permanently delete', 'label' => $identifier,
            'count' => array_sum(array_map('count', $graph['rows'])), 'selected_count' => count($ids),
            'consequence' => 'Permanently deletes the selected records and the dependent records listed below. Historical attendance may be removed. References marked retained are cleared. This cannot be undone. Audit records remain available. '.count(array_unique($referencedFiles)).' associated file reference(s) will be checked for cleanup after commit.',
            'related' => $counts, 'related_effects' => $effects,
            'password_required' => true, 'confirmation_phrase' => null,
            'digest' => hash('sha256', json_encode([$actor->getKey(), $type, $ids, $graph, $archiveState], JSON_THROW_ON_ERROR)),
        ];
    }

    public function inspect(Request $request): array
    {
        $actor = User::whereKey($request->user()?->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($actor->isAdministrator() && $actor->status === 'Active', 403);
        [$type, $ids] = $this->selection($request);

        return $this->graph($type, $ids, $actor);
    }

    public function inspectInstructorOfferingArchive(Request $request): array
    {
        abort_unless($request->routeIs('instructor.courses.destroy'), 403);
        $actor = User::whereKey($request->user()?->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($actor->role === 'Instructor' && $actor->status === 'Active', 403);
        $id = (int) $request->route('course');
        abort_unless(DB::table('course_offerings')->where('offering_id', $id)
            ->where('instructor_id', $actor->getKey())->lockForUpdate()->first(), 404);

        return $this->graph('course_offerings', [$id], $actor);
    }

    public function execute(Request $request): void
    {
        [$type, $ids] = $this->selection($request);
        $graph = $this->graph($type, $ids, $request->user());
        // The guard already holds the transaction and verifies this exact graph.
        app(DestructiveActionGuard::class)->verifyToken($request, $this->describe($request));
        $files = [];
        foreach ($graph['rows'] as $table => $rows) {
            if (isset(self::FILE_COLUMNS[$table])) {
                $column = self::FILE_COLUMNS[$table];
                foreach ($rows as $row) {
                    if (! empty($row[$column])) {
                        $files[] = $row[$column];
                    }
                }
            }
        }
        foreach ($graph['detach'] as $table => $columns) {
            foreach ($columns as $column => $rows) {
                DB::table($table)->whereIn($graph['keys'][$table], array_keys($rows))->update([$column => null]);
            }
        }
        // Children are removed explicitly, including RESTRICT relationships, before their parents.
        foreach ($graph['order'] as [$table, $id]) {
            if (isset(self::TYPES[$table])) {
                DB::table('record_archives')->where('entity_type', $table)->where('record_id', $id)->delete();
            }
            DB::table($table)->where($graph['keys'][$table], $id)->delete();
        }
        DB::afterCommit(function () use ($files): void {
            foreach (array_unique($files) as $path) {
                if (! is_string($path) || str_contains($path, '..') || str_contains($path, '\\') || ! preg_match('#^(face-images|face_images|faces|entry-evidence|verification-evidence|reports)/#', $path)) {
                    Log::warning('Permanent deletion file cleanup requires review.');

                    continue;
                }
                try {
                    $referenced = false;
                    foreach (self::FILE_COLUMNS as $table => $column) {
                        $referenced = $referenced || DB::table($table)->where($column, $path)->exists();
                    }
                    if (! $referenced) {
                        if (! Storage::disk('local')->delete($path)) {
                            Log::warning('Permanent deletion file cleanup requires review.');
                        }
                    }
                } catch (\Throwable) {
                    Log::warning('Permanent deletion file cleanup requires review.');
                }
            }
        });
    }

    private function graph(string $type, array $ids, User $actor): array
    {
        $tables = collect(Schema::getTables())->pluck('name')->all();
        $keys = [];
        $foreign = [];
        foreach ($tables as $table) {
            $primary = collect(Schema::getIndexes($table))->firstWhere('primary', true);
            if ($primary && count($primary['columns']) === 1) {
                $keys[$table] = $primary['columns'][0];
            }
            foreach (Schema::getForeignKeys($table) as $fk) {
                if (count($fk['columns']) !== 1 || count($fk['foreign_columns']) !== 1) {
                    throw ValidationException::withMessages(['action' => 'A composite relationship requires a reviewed deletion procedure.']);
                }
                $foreign[$fk['foreign_table']][] = ['table' => $table, 'column' => $fk['columns'][0], 'parent_column' => $fk['foreign_columns'][0], 'rule' => strtolower($fk['on_delete'])];
            }
        }
        $graph = ['rows' => [], 'detach' => [], 'order' => [], 'keys' => $keys];
        $dependencies = [];
        $queue = array_map(fn ($id) => [$type, $id], $ids);
        for ($index = 0; $index < count($queue); $index++) {
            [$table, $id] = $queue[$index];
            if (isset($graph['rows'][$table][$id])) {
                continue;
            }
            if (! isset($keys[$table])) {
                throw ValidationException::withMessages(['action' => 'This record requires a reviewed deletion procedure.']);
            }
            $row = DB::table($table)->where($keys[$table], $id)->lockForUpdate()->first();
            if (! $row) {
                throw ValidationException::withMessages(['action' => 'A selected or linked record changed. Refresh and review the selection.']);
            }
            if ($table === 'users') {
                $this->protectAdministrator((int) $id, $actor);
            }
            if ($table === 'attendance_sessions' && $row->status === 'open') {
                throw ValidationException::withMessages(['action' => 'Close all affected attendance sessions before permanent deletion.']);
            }
            $graph['rows'][$table][$id] = (array) $row;
            $graph['order'][] = [$table, $id];
            if (count($graph['order']) > 5000) {
                throw ValidationException::withMessages(['action' => 'This deletion affects more than 5,000 records. Select a smaller group.']);
            }
            $edges = $foreign[$table] ?? [];
            if ($table === 'users') {
                $edges[] = ['table' => 'sessions', 'column' => 'user_id', 'parent_column' => 'user_id', 'rule' => 'cascade'];
                $edges[] = ['table' => 'password_reset_tokens', 'column' => 'email', 'parent_column' => 'email', 'rule' => 'cascade'];
            }
            foreach ($edges as $edge) {
                $child = $edge['table'];
                $children = DB::table($child)->where($edge['column'], $row->{$edge['parent_column']})->orderBy($keys[$child] ?? $edge['column'])->lockForUpdate()->get();
                if ($children->isEmpty()) {
                    continue;
                }
                if (! isset($keys[$child])) {
                    throw ValidationException::withMessages(['action' => 'A dependent record requires a reviewed deletion procedure.']);
                }
                if ($edge['rule'] === 'set null' || $child === 'system_logs') {
                    foreach ($children as $related) {
                        $graph['detach'][$child][$edge['column']][$related->{$keys[$child]}] = hash('sha256', json_encode($related, JSON_THROW_ON_ERROR));
                    }

                    continue;
                }
                if (! isset(self::TYPES[$child]) && ! in_array($child, self::OWNED_TABLES, true)) {
                    throw ValidationException::withMessages(['action' => 'A protected relationship blocks this deletion.']);
                }
                foreach ($children as $related) {
                    $queue[] = [$child, $related->{$keys[$child]}];
                    $dependencies[$table.':'.$id][] = [$child, $related->{$keys[$child]}];
                }
            }
        }
        foreach ($graph['rows'] as $table => $rows) {
            ksort($graph['rows'][$table]);
        }
        // A row reached through a deletion relationship is deleted even if another
        // relationship would only clear a nullable reference on that same row.
        foreach ($graph['detach'] as $table => $columns) {
            foreach ($columns as $column => $rows) {
                $retained = array_diff_key($rows, $graph['rows'][$table] ?? []);
                if ($retained) {
                    $graph['detach'][$table][$column] = $retained;
                } else {
                    unset($graph['detach'][$table][$column]);
                }
            }
            if (! $graph['detach'][$table]) {
                unset($graph['detach'][$table]);
            }
        }
        ksort($graph['rows']);
        ksort($graph['detach']);
        ksort($graph['keys']);
        $graph['order'] = $this->deletionOrder($graph['order'], $dependencies);

        // Only the final digest is sent to the client. Raw rows remain server-side.
        return $graph;
    }

    private function deletionOrder(array $records, array $dependencies): array
    {
        $ordered = [];
        $visited = [];
        $visiting = [];
        $visit = function (string $table, mixed $id) use (&$visit, &$ordered, &$visited, &$visiting, $dependencies): void {
            $key = $table.':'.$id;
            if (isset($visited[$key])) {
                return;
            }
            if (isset($visiting[$key])) {
                throw ValidationException::withMessages(['action' => 'A circular dependency requires a reviewed deletion procedure.']);
            }
            $visiting[$key] = true;
            foreach ($dependencies[$key] ?? [] as [$child, $childId]) {
                $visit($child, $childId);
            }
            unset($visiting[$key]);
            $visited[$key] = true;
            $ordered[] = [$table, $id];
        };
        foreach ($records as [$table, $id]) {
            $visit($table, $id);
        }

        return $ordered;
    }

    private function protectAdministrator(int $id, User $actor): void
    {
        abort_if($id === $actor->getKey(), 403, 'You cannot permanently delete your own account.');
        $target = User::findOrFail($id);
        if ($target->isAdministrator()) {
            $administrators = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->where('status', 'Active')->orderBy('user_id')->lockForUpdate()->get();
            abort_if($administrators->where('user_id', '<>', $id)->isEmpty(), 403, 'The last active administrator must be preserved.');
        }
    }
}
