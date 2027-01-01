<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_evidences', function (Blueprint $table): void {
            $table->id('entry_evidence_id');
            $table->foreignId('occupancy_log_id')->unique()->constrained('occupancy_logs')->cascadeOnDelete();
            $table->unsignedBigInteger('expected_user_id')->nullable();
            $table->unsignedBigInteger('recognized_user_id')->nullable();
            $table->string('status', 40)->index();
            $table->string('capture_status', 40);
            $table->string('snapshot_path')->nullable();
            $table->decimal('match_distance', 8, 6)->nullable();
            $table->string('model_version')->nullable();
            $table->unsignedTinyInteger('face_count')->default(0);
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->foreign('expected_user_id')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('recognized_user_id')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_evidences');
    }
};
