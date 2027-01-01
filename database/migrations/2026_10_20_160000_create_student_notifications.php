<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->string('event_key', 191)->unique();
            $table->string('kind', 40);
            $table->string('title');
            $table->text('body');
            $table->string('url');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('push_sent_at')->nullable();
            $table->unsignedTinyInteger('push_attempts')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'id']);
        });
        Schema::create('student_push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users', 'user_id')->cascadeOnDelete();
            $table->char('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->text('public_key');
            $table->text('auth_token');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_push_subscriptions');
        Schema::dropIfExists('student_notifications');
    }
};
