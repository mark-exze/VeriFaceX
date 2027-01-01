<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('occupancy_identity_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('session_id');
            $table->foreign('session_id')->references('session_id')->on('attendance_sessions')->cascadeOnDelete();
            $table->unsignedBigInteger('occupancy_log_id')->unique();
            $table->foreign('occupancy_log_id')->references('id')->on('occupancy_logs')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('attendance_id');
            $table->foreign('attendance_id')->references('attendance_id')->on('attendance_records')->cascadeOnDelete();
            $table->unsignedBigInteger('verification_id')->nullable();
            $table->foreign('verification_id')->references('verification_id')->on('verification_logs')->nullOnDelete();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->foreign('reviewed_by')->references('user_id')->on('users')->nullOnDelete();
            $table->string('basis', 40)->default('instructor_observation');
            $table->timestamp('confirmed_at');
            $table->timestamps();
            $table->index(['session_id', 'user_id', 'occupancy_log_id'], 'occupancy_identity_session_user_event_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occupancy_identity_links');
    }
};
