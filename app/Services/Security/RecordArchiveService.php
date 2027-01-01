<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordArchiveService
{
    public static function exclude($query, string $table, string $key)
    {
        if (Schema::hasTable('record_archives')) {
            $query->whereNotIn($table.'.'.$key, DB::table('record_archives')->where('entity_type', $table)->select('record_id'));
        }

        return $query;
    }

    public static function guardModelWrite($model): void
    {
        if (! $model->exists || ! isset(PermanentDeletionService::TYPES[$model->getTable()]) || ! Schema::hasTable('record_archives')) {
            return;
        }
        if (DB::table('record_archives')->where('entity_type', $model->getTable())->where('record_id', $model->getKey())->exists()) {
            throw ValidationException::withMessages(['archive' => 'Restore this record from Archive before editing it.']);
        }
    }

    public static function validateReferences(Request $request): void
    {
        if ($request->isMethodSafe() || $request->routeIs('admin.data.*') || ! Schema::hasTable('record_archives')) {
            return;
        }
        if (! str_starts_with($request->route()?->getName() ?? '', 'admin.') && ! str_starts_with($request->route()?->getName() ?? '', 'instructor.')) {
            return;
        }
        $references = ['course_id' => 'courses', 'offering_id' => 'course_offerings', 'course_offering_id' => 'course_offerings', 'room_id' => 'rooms', 'section_id' => 'academic_sections', 'academic_section_id' => 'academic_sections', 'student_id' => 'users', 'instructor_id' => 'users', 'schedule_id' => 'schedules'];
        foreach ($references as $field => $table) {
            if ($request->filled($field) && is_scalar($request->input($field)) && DB::table('record_archives')->where('entity_type', $table)->where('record_id', $request->input($field))->exists()) {
                throw ValidationException::withMessages([$field => 'Restore the selected record from Archive before using it.']);
            }
        }
        foreach ((array) $request->input('schedules', []) as $meeting) {
            if (! is_array($meeting)) {
                continue;
            }
            foreach (['schedule_id' => 'schedules', 'room_id' => 'rooms'] as $field => $table) {
                if (! empty($meeting[$field]) && DB::table('record_archives')->where('entity_type', $table)->where('record_id', $meeting[$field])->exists()) {
                    throw ValidationException::withMessages(['schedules' => 'Restore archived schedules and rooms before using them.']);
                }
            }
        }
    }

    public function describe(Request $request): array
    {
        $service = app(PermanentDeletionService::class);
        [$type, $ids] = $service->selection($request);
        if (! Schema::hasTable('record_archives')) {
            throw ValidationException::withMessages(['action' => 'Archive setup is pending. Apply the approved archive migration before using Delete.']);
        }
        $restoring = $request->routeIs('admin.data.restore');
        $actor = User::whereKey($request->user()?->getKey())->lockForUpdate()->firstOrFail();
        abort_unless($actor->status === 'Active' && ($actor->isAdministrator() || $request->routeIs('instructor.courses.destroy')), 403);
        if ($restoring) {
            $selected = DB::table('record_archives')->where('entity_type', $type)->whereIn('record_id', $ids)->lockForUpdate()->get();
            if ($selected->count() !== count($ids)) {
                throw ValidationException::withMessages(['action' => 'Select records that are currently in Archive.']);
            }
            $entries = DB::table('record_archives')->whereIn('archive_group', $selected->pluck('archive_group'))->orderBy('id')->lockForUpdate()->get();
            $counts = $entries->countBy('entity_type')->all();
            $digest = [$actor->getKey(), $request->route()->getName(), $type, $ids, $entries->all()];
            foreach ($entries as $entry) {
                $key = PermanentDeletionService::TYPES[$entry->entity_type][1];
                $row = DB::table($entry->entity_type)->where($key, $entry->record_id)->lockForUpdate()->first();
                if (! $row) {
                    throw ValidationException::withMessages(['action' => 'An archived record changed. Refresh Archive.']);
                }
                $digest[] = $row;
            }
        } else {
            $graph = $this->archiveGraph($request);
            $counts = [];
            $markers = [];
            foreach ($graph['rows'] as $table => $rows) {
                if (! isset(PermanentDeletionService::TYPES[$table])) {
                    continue;
                }
                $existing = DB::table('record_archives')->where('entity_type', $table)->whereIn('record_id', array_keys($rows))->lockForUpdate()->get();
                $markers[$table] = $existing->all();
                $counts[$table] = count($rows) - $existing->count();
            }
            if (DB::table('record_archives')->where('entity_type', $type)->whereIn('record_id', $ids)->exists()) {
                throw ValidationException::withMessages(['action' => 'A selected record is already in Archive. Refresh the list.']);
            }
            $digest = [$actor->getKey(), $request->route()->getName(), $type, $ids, $graph, $markers];
        }

        if ($restoring) {
            $this->validateRestore($entries);
        }

        return [
            'action' => $request->route()->getName(), 'entity' => $type, 'ids' => $ids,
            'title' => $restoring ? 'Restore archive group' : 'Delete to Archive',
            'label' => PermanentDeletionService::TYPES[$type][0].' · IDs '.implode(', ', $ids),
            'count' => array_sum($counts), 'selected_count' => count($ids),
            'consequence' => $restoring ? 'Restores the selected archive groups, including dependent records archived together. Previous availability is restored. Existing authentication and schedule rules still apply.' : 'Moves the selected records and listed dependents into Archive. Existing data and files are retained. This is separate from Activate/Deactivate. You can restore the archive group or request permanent deletion inside Archive.',
            'related' => $counts, 'related_effects' => array_fill_keys(array_keys($counts), $restoring ? 'restored' : 'moved to Archive'),
            'password_required' => false, 'confirmation_phrase' => null,
            'digest' => hash('sha256', json_encode($digest, JSON_THROW_ON_ERROR)),
        ];
    }

    public function archive(Request $request): void
    {
        $graph = $this->archiveGraph($request);
        $group = (string) Str::uuid();
        foreach ($graph['rows'] as $table => $rows) {
            if (! isset(PermanentDeletionService::TYPES[$table])) {
                continue;
            }
            foreach ($rows as $id => $row) {
                if (DB::table('record_archives')->where('entity_type', $table)->where('record_id', $id)->exists()) {
                    continue;
                }
                $changes = $this->unavailableState($table, $row);
                $previous = array_intersect_key($row, $changes);
                DB::table('record_archives')->insert(['entity_type' => $table, 'record_id' => $id, 'archive_group' => $group, 'previous_state' => json_encode($previous, JSON_THROW_ON_ERROR), 'archived_by' => $request->user()->getKey(), 'archived_at' => now()]);
                if ($changes) {
                    DB::table($table)->where(PermanentDeletionService::TYPES[$table][1], $id)->update($changes);
                }
            }
        }
    }

    private function archiveGraph(Request $request): array
    {
        $service = app(PermanentDeletionService::class);

        return $request->routeIs('instructor.courses.destroy')
            ? $service->inspectInstructorOfferingArchive($request)
            : $service->inspect($request);
    }

    public function restore(Request $request): void
    {
        [$type, $ids] = app(PermanentDeletionService::class)->selection($request);
        $groups = DB::table('record_archives')->where('entity_type', $type)->whereIn('record_id', $ids)->pluck('archive_group');
        $entries = DB::table('record_archives')->whereIn('archive_group', $groups)->orderBy('id')->lockForUpdate()->get();
        $this->validateRestore($entries);
        foreach ($entries as $entry) {
            $previous = json_decode($entry->previous_state, true, flags: JSON_THROW_ON_ERROR);
            if ($previous) {
                DB::table($entry->entity_type)->where(PermanentDeletionService::TYPES[$entry->entity_type][1], $entry->record_id)->update($previous);
            }
        }
        DB::table('record_archives')->whereIn('id', $entries->pluck('id'))->delete();
    }

    private function validateRestore($entries): void
    {
        $grouped = $entries->groupBy('entity_type');
        foreach ($entries as $entry) {
            $previous = json_decode($entry->previous_state, true, flags: JSON_THROW_ON_ERROR);
            if ($entry->entity_type === 'course_offerings') {
                $offering = DB::table('course_offerings')->where('offering_id', $entry->record_id)->first();
                $duplicates = self::exclude(DB::table('course_offerings'), 'course_offerings', 'offering_id');
                foreach (['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year'] as $field) {
                    $duplicates->where($field, $offering->{$field});
                }
                if ($duplicates->lockForUpdate()->exists()) {
                    throw ValidationException::withMessages(['action' => 'A current offering already uses this course, instructor, section and term. Resolve the replacement before restoring this archive group.']);
                }
            }
            if ($entry->entity_type === 'schedules' && ($previous['status'] ?? null) === 'Active') {
                $schedule = DB::table('schedules')->where('schedule_id', $entry->record_id)->first();
                $conflicts = self::exclude(DB::table('schedules'), 'schedules', 'schedule_id')->where('status', 'Active')->where('day_of_week', $schedule->day_of_week)
                    ->where('start_time', '<', $schedule->end_time)->where('end_time', '>', $schedule->start_time)
                    ->where('schedule_id', '<>', $schedule->schedule_id)->whereNotIn('schedule_id', $grouped->get('schedules', collect())->pluck('record_id'))
                    ->where(function ($q) use ($schedule) {
                        $instructor = DB::table('course_offerings')->where('offering_id', $schedule->offering_id)->value('instructor_id');
                        $q->where('room_id', $schedule->room_id)->orWhereIn('offering_id', DB::table('course_offerings')->where('instructor_id', $instructor)->select('offering_id'));
                    })->lockForUpdate()->exists();
                if ($conflicts) {
                    throw ValidationException::withMessages(['action' => 'A restored schedule would overlap an active room or instructor schedule. Resolve the conflict before restoring this archive group.']);
                }
            }
            // A child cannot be restored while its required parent remains archived elsewhere.
            foreach (Schema::getForeignKeys($entry->entity_type) as $fk) {
                if (count($fk['columns']) !== 1) {
                    continue;
                }
                $row = DB::table($entry->entity_type)->where(PermanentDeletionService::TYPES[$entry->entity_type][1], $entry->record_id)->first();
                $value = $row->{$fk['columns'][0]};
                if ($value === null || ! isset(PermanentDeletionService::TYPES[$fk['foreign_table']])) {
                    continue;
                }
                $archivedParent = DB::table('record_archives')->where('entity_type', $fk['foreign_table'])->where('record_id', $value)
                    ->whereNotIn('id', $entries->pluck('id'))->exists();
                if ($archivedParent) {
                    throw ValidationException::withMessages(['action' => 'Restore the archived parent record before restoring this group.']);
                }
            }
        }
    }

    private function unavailableState(string $table, array $row): array
    {
        return match ($table) {
            'users', 'courses', 'rooms', 'cameras', 'devices' => ['status' => 'Inactive'],
            'schedules' => ['status' => 'Inactive', ...(Schema::hasColumn($table, 'archive_unique') ? ['archive_unique' => null] : [])],
            'course_offerings' => ['status' => 'inactive', ...(Schema::hasColumn($table, 'archive_unique') ? ['archive_unique' => null] : [])],
            'enrollments' => ['status' => 'dropped'],
            'attendance_sessions' => ($row['status'] === 'scheduled' ? ['status' => 'cancelled'] : []),
            'barcode_credentials' => ['is_active' => false],
            'face_reenrollment_requests', 'password_change_requests' => ($row['status'] === 'pending' ? ['status' => 'rejected'] : []),
            default => [],
        };
    }
}
