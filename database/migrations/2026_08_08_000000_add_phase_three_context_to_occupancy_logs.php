<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('occupancy_logs', function (Blueprint $table): void {
            $table->renameColumn('camera_id', 'legacy_camera_reference');
        });

        Schema::table('occupancy_logs', function (Blueprint $table): void {
            // Nullable columns preserve any legacy aggregate rows; Phase 3A writes complete event rows.
            $table->string('legacy_camera_reference')->nullable()->change();
            $table->unsignedBigInteger('session_id')->nullable()->after('id');
            $table->foreign('session_id')->references('session_id')->on('attendance_sessions')->cascadeOnDelete();
            $table->unsignedBigInteger('camera_id')->nullable()->after('session_id');
            $table->foreign('camera_id')->references('camera_id')->on('cameras')->nullOnDelete();
            $table->string('direction', 3)->nullable()->after('legacy_camera_reference');
            $table->unsignedInteger('resulting_occupancy')->nullable()->after('exit_count');
            $table->timestamp('observed_at')->nullable()->after('resulting_occupancy');
            $table->index(['session_id', 'observed_at'], 'occupancy_logs_session_observed_index');
        });
    }

    public function down(): void
    {
        DB::table('occupancy_logs')
            ->whereNull('legacy_camera_reference')
            ->update(['legacy_camera_reference' => 'phase-3-event']);

        Schema::table('occupancy_logs', function (Blueprint $table): void {
            $table->dropForeign(['camera_id']);
            $table->dropForeign(['session_id']);
        });

        Schema::table('occupancy_logs', function (Blueprint $table): void {
            $table->dropIndex('occupancy_logs_session_observed_index');
            $table->dropColumn(['session_id', 'camera_id', 'direction', 'resulting_occupancy', 'observed_at']);
        });

        Schema::table('occupancy_logs', function (Blueprint $table): void {
            $table->string('legacy_camera_reference')->nullable(false)->change();
            $table->renameColumn('legacy_camera_reference', 'camera_id');
        });
    }
};
