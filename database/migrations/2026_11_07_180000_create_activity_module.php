<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_activities', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->text('instructions');
            $t->longText('content');
            $t->boolean('is_open')->default(false);
            $t->boolean('release_review')->default(false);
            $t->foreignId('created_by')->constrained('users', 'user_id')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('activity_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->constrained('learning_activities')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users', 'user_id')->restrictOnDelete();
            $t->longText('snapshot');
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['activity_id', 'user_id']);
        });
        Schema::create('activity_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attempt_id')->constrained('activity_attempts')->cascadeOnDelete();
            $t->unsignedTinyInteger('number');
            $t->string('status')->default('locked');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('deadline')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->json('answers')->nullable();
            $t->json('scrambles')->nullable();
            $t->unsignedInteger('score')->default(0);
            $t->string('lease_hash', 64)->nullable();
            $t->timestamp('lease_until')->nullable();
            $t->unsignedInteger('unlock_failures')->default(0);
            $t->timestamp('cooldown_until')->nullable();
            $t->timestamps();
            $t->unique(['attempt_id', 'number']);
        });
        Schema::create('activity_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stage_id')->constrained('activity_stages')->cascadeOnDelete();
            $t->string('type', 40);
            $t->timestamp('received_at');
            $t->timestamp('returned_at')->nullable();
            $t->unsignedInteger('duration_seconds')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['activity_events', 'activity_stages', 'activity_attempts', 'learning_activities'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
