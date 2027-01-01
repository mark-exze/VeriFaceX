<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('privacy_consent_at')->nullable()->after('password_changed_at');
            $table->string('privacy_consent_version', 20)->nullable()->after('privacy_consent_at');
        });

        Schema::table('schedules', function (Blueprint $table): void {
            $table->string('schedule_type', 20)->default('Lecture')->after('day_of_week')->index();
        });

        Schema::create('software_evaluations', function (Blueprint $table): void {
            $table->id('evaluation_id');
            $table->foreignId('user_id')->unique()->constrained('users', 'user_id')->cascadeOnDelete();
            $table->unsignedTinyInteger('functional_suitability');
            $table->unsignedTinyInteger('performance_efficiency');
            $table->unsignedTinyInteger('compatibility');
            $table->unsignedTinyInteger('usability');
            $table->unsignedTinyInteger('reliability');
            $table->unsignedTinyInteger('security');
            $table->unsignedTinyInteger('maintainability');
            $table->unsignedTinyInteger('portability');
            $table->text('comments')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('software_evaluations');
        Schema::table('schedules', fn (Blueprint $table) => $table->dropColumn('schedule_type'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['privacy_consent_at', 'privacy_consent_version']));
    }
};
