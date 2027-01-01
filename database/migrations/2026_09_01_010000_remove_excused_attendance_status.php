<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('attendance_statuses') || ! Schema::hasTable('attendance_records')) {
            return;
        }

        $absentId = DB::table('attendance_statuses')->whereRaw('LOWER(status_name) = ?', ['absent'])->value('status_id');
        $excusedId = DB::table('attendance_statuses')->whereRaw('LOWER(status_name) = ?', ['excused'])->value('status_id');

        if ($absentId && $excusedId) {
            DB::table('attendance_records')->where('status_id', $excusedId)->update(['status_id' => $absentId]);
            DB::table('attendance_statuses')->where('status_id', $excusedId)->delete();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_statuses')) {
            DB::table('attendance_statuses')->updateOrInsert(
                ['status_name' => 'Excused'],
                ['description' => 'Student absence was approved.']
            );
        }
    }
};
