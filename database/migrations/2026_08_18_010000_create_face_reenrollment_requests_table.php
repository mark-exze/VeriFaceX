<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('face_reenrollment_requests', function (Blueprint $table): void {
            $table->id('request_id');
            $table->foreignId('student_id')->unique()->constrained('users', 'user_id')->cascadeOnDelete();
            $table->longText('encrypted_descriptors')->nullable();
            $table->string('model_version');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users', 'user_id')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_reenrollment_requests');
    }
};
