<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KEYS = [
        'course_offerings' => ['offering_id', 'course_offerings_assignment_unique', ['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year']],
        'schedules' => ['schedule_id', 'schedules_exact_unique', ['offering_id', 'room_id', 'day_of_week', 'start_time', 'end_time']],
    ];

    public function up(): void
    {
        foreach (self::KEYS as $table => [$key, $index, $columns]) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedTinyInteger('archive_unique')->nullable()->default(1));
            Schema::table($table, fn (Blueprint $t) => $t->unique([...$columns, 'archive_unique'], $index.'_next'));
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique($index));
            Schema::table($table, fn (Blueprint $t) => $t->renameIndex($index.'_next', $index));
            DB::table('record_archives')->where('entity_type', $table)->orderBy('id')->each(function ($entry) use ($table, $key): void {
                DB::table($table)->where($key, $entry->record_id)->update(['archive_unique' => null]);
                $previous = json_decode($entry->previous_state, true, flags: JSON_THROW_ON_ERROR);
                $previous['archive_unique'] = 1;
                DB::table('record_archives')->where('id', $entry->id)->update(['previous_state' => json_encode($previous, JSON_THROW_ON_ERROR)]);
            });
        }
    }

    public function down(): void
    {
        // Fail before changing schema when restoring old uniqueness would lose compatibility.
        foreach (self::KEYS as $table => [$key, $index, $columns]) {
            if (DB::table($table)->select($columns)->groupBy($columns)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new RuntimeException('Resolve archived replacement duplicates before rolling back academic uniqueness.');
            }
        }
        foreach (self::KEYS as $table => [$key, $index, $columns]) {
            Schema::table($table, fn (Blueprint $t) => $t->unique($columns, $index.'_previous'));
            Schema::table($table, fn (Blueprint $t) => $t->dropUnique($index));
            Schema::table($table, fn (Blueprint $t) => $t->renameIndex($index.'_previous', $index));
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('archive_unique'));
        }
    }
};
