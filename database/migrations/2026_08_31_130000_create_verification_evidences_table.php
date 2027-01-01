<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_evidences', function (Blueprint $table): void {
            $table->id('verification_evidence_id');
            $table->unsignedBigInteger('verification_id')->unique();
            $table->string('snapshot_path');
            $table->timestamp('captured_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->foreign('verification_id')
                ->references('verification_id')
                ->on('verification_logs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_evidences');
    }
};
