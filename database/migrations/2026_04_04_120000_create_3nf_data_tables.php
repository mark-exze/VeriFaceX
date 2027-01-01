<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Face Embeddings (Supports multi-template recognition)
        Schema::create('face_embeddings', function (Blueprint $table) {
            $table->id('embedding_id');
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->json('embedding_vector');
            $table->string('model_version')->default('1.0');
            $table->timestamps();
        });

        // 2. Face Images
        Schema::create('face_images', function (Blueprint $table) {
            $table->id('image_id');
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->string('image_path');
            $table->timestamp('captured_at');
        });

        // 3. Verification Logs
        Schema::create('verification_logs', function (Blueprint $table) {
            $table->id('verification_id');
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->unsignedBigInteger('verification_type_id');
            $table->foreign('verification_type_id')->references('verification_type_id')->on('verification_types')->onDelete('cascade');
            $table->boolean('result');
            $table->float('confidence_score');
            $table->timestamp('timestamp')->useCurrent();
        });

        // 4. Attendance Sessions - Links user, device, and room
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id('session_id');
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('cascade');
            $table->unsignedBigInteger('device_id');
            $table->foreign('device_id')->references('device_id')->on('devices')->onDelete('cascade');
            $table->unsignedBigInteger('room_id');
            $table->foreign('room_id')->references('room_id')->on('rooms')->onDelete('cascade');
            $table->dateTime('check_in_time');
            $table->dateTime('check_out_time')->nullable();
            $table->date('date')->useCurrent();
            $table->timestamps();
        });

        // 5. Final Attendance Record (Links Session to Status)
        Schema::create('attendance', function (Blueprint $table) {
            $table->id('attendance_id');
            $table->unsignedBigInteger('session_id');
            $table->foreign('session_id')->references('session_id')->on('attendance_sessions')->onDelete('cascade');
            $table->unsignedBigInteger('status_id');
            $table->foreign('status_id')->references('status_id')->on('attendance_statuses')->onDelete('cascade');
            $table->timestamps();
        });

        // 6. System Logs
        Schema::create('system_logs', function (Blueprint $table) {
            $table->id('log_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreign('user_id')->references('user_id')->on('users')->onDelete('set null');
            $table->string('action');
            $table->text('description')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('timestamp')->useCurrent();
        });

        // 7. Reports
        Schema::create('reports', function (Blueprint $table) {
            $table->id('report_id');
            $table->unsignedBigInteger('generated_by');
            $table->foreign('generated_by')->references('user_id')->on('users')->onDelete('cascade');
            $table->string('report_type');
            $table->string('file_path');
            $table->timestamp('generated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('system_logs');
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('attendance_sessions');
        Schema::dropIfExists('verification_logs');
        Schema::dropIfExists('face_images');
        Schema::dropIfExists('face_embeddings');
    }
};
