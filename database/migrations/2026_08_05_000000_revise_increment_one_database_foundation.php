<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Legacy courses and enrollments are copied only where mappings are
         * unambiguous. Legacy attendance sessions, attendance rows, schedules,
         * and verification logs cannot be mapped reliably to course offerings
         * and are not copied. Use this only in development or as a controlled
         * migration after taking a verified backup.
         */
        $this->guardAgainstLegacyDataLoss();

        Schema::disableForeignKeyConstraints();
        $legacyForeignKeys = [
            'courses' => [['instructor_id']],
            'enrollments' => [['user_id'], ['course_id']],
            'schedules' => [['course_id']],
            'verification_logs' => [['user_id'], ['verification_type_id']],
            'attendance_sessions' => [['user_id'], ['device_id'], ['room_id']],
            'attendance' => [['session_id'], ['status_id']],
        ];
        foreach ($legacyForeignKeys as $table => $keys) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($keys) {
                foreach ($keys as $key) {
                    $t->dropForeign($key);
                }
            });
        }
        foreach (['attendance', 'attendance_sessions', 'verification_logs', 'schedules', 'enrollments', 'courses'] as $name) {
            if (Schema::hasTable($name)) {
                Schema::rename($name, $name.'_legacy_i1');
            }
        }
        Schema::create('courses', function (Blueprint $t) {
            $t->id('course_id');
            $t->string('course_code')->unique();
            $t->string('course_title');
            $t->timestamps();
        });
        Schema::create('course_offerings', function (Blueprint $t) {
            $t->id('offering_id');
            $t->foreignId('course_id')->references('course_id')->on('courses')->cascadeOnDelete();
            $t->unsignedBigInteger('instructor_id');
            $t->foreign('instructor_id')->references('user_id')->on('users')->restrictOnDelete();
            $t->unsignedBigInteger('section_id')->nullable();
            $t->foreign('section_id')->references('section_id')->on('academic_sections')->nullOnDelete();
            $t->string('semester');
            $t->string('academic_year');
            $t->string('status')->default('active');
            $t->timestamps();
            $t->unique(
                ['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year'],
                'course_offerings_assignment_unique'
            );
        });
        Schema::create('enrollments', function (Blueprint $t) {
            $t->id('enrollment_id');
            $t->foreignId('offering_id')->references('offering_id')->on('course_offerings')->cascadeOnDelete();
            $t->unsignedBigInteger('student_id');
            $t->foreign('student_id')->references('user_id')->on('users')->cascadeOnDelete();
            $t->timestamp('enrolled_at')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
            $t->unique(['offering_id', 'student_id']);
        });
        Schema::create('schedules', function (Blueprint $t) {
            $t->id('schedule_id');
            $t->foreignId('offering_id')->references('offering_id')->on('course_offerings')->cascadeOnDelete();
            $t->unsignedBigInteger('room_id');
            $t->foreign('room_id')->references('room_id')->on('rooms')->restrictOnDelete();
            $t->string('day_of_week');
            $t->time('start_time');
            $t->time('end_time');
            $t->timestamps();
            $t->unique(['offering_id', 'room_id', 'day_of_week', 'start_time', 'end_time'], 'schedules_exact_unique');
        });
        Schema::create('attendance_sessions', function (Blueprint $t) {
            $t->id('session_id');
            $t->foreignId('course_offering_id')->references('offering_id')->on('course_offerings')->cascadeOnDelete();
            $t->unsignedBigInteger('schedule_id')->nullable();
            $t->foreign('schedule_id')->references('schedule_id')->on('schedules')->nullOnDelete();
            $t->unsignedBigInteger('room_id');
            $t->foreign('room_id')->references('room_id')->on('rooms')->restrictOnDelete();
            $t->unsignedBigInteger('opened_by');
            $t->foreign('opened_by')->references('user_id')->on('users')->restrictOnDelete();
            $t->date('session_date');
            $t->dateTime('opens_at');
            $t->dateTime('closes_at')->nullable();
            $t->enum('status', ['scheduled', 'open', 'closed', 'cancelled'])->default('scheduled');
            $t->timestamps();
        });
        Schema::create('attendance_records', function (Blueprint $t) {
            $t->id('attendance_id');
            $t->foreignId('session_id')->references('session_id')->on('attendance_sessions')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id');
            $t->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $t->unsignedBigInteger('status_id');
            $t->foreign('status_id')->references('status_id')->on('attendance_statuses')->restrictOnDelete();
            $t->dateTime('check_in_at')->nullable();
            $t->dateTime('check_out_at')->nullable();
            $t->string('attendance_method')->default('barcode');
            $t->text('remarks')->nullable();
            $t->timestamps();
            $t->unique(['session_id', 'user_id']);
        });
        Schema::create('barcode_credentials', function (Blueprint $t) {
            $t->id('barcode_credential_id');
            $t->unsignedBigInteger('user_id');
            $t->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $t->char('barcode_value_hash', 64)->unique()->comment('Deterministic SHA-256; raw barcode is not stored.');
            $t->boolean('is_active')->default(true);
            $t->timestamp('issued_at');
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('verification_logs', function (Blueprint $t) {
            $t->id('verification_id');
            $t->unsignedBigInteger('session_id')->nullable();
            $t->foreign('session_id')->references('session_id')->on('attendance_sessions')->nullOnDelete();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
            $t->unsignedBigInteger('device_id')->nullable();
            $t->foreign('device_id')->references('device_id')->on('devices')->nullOnDelete();
            $t->unsignedBigInteger('verification_type_id');
            $t->foreign('verification_type_id')->references('verification_type_id')->on('verification_types')->restrictOnDelete();
            $t->string('result');
            $t->decimal('confidence_score', 5, 4)->nullable();
            $t->string('failure_reason')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamp('verified_at');
            $t->timestamps();
        });
        if (Schema::hasTable('face_images') && ! Schema::hasColumn('face_images', 'expires_at')) {
            Schema::table('face_images', fn (Blueprint $t) => $t->timestamp('expires_at')->nullable()->comment('Temporary enrollment capture retention deadline.'));
        }
        $this->copyLegacyData();
        foreach (['attendance', 'attendance_sessions', 'verification_logs', 'schedules', 'enrollments', 'courses'] as $name) {
            Schema::dropIfExists($name.'_legacy_i1');
        }
        Schema::enableForeignKeyConstraints();
    }

    private function guardAgainstLegacyDataLoss(): void
    {
        $populatedTables = collect(['attendance', 'attendance_sessions', 'verification_logs', 'schedules'])
            ->filter(fn (string $table): bool => Schema::hasTable($table) && DB::table($table)->exists());

        $allowDataDrop = filter_var(env('ALLOW_INCREMENT_ONE_LEGACY_DATA_DROP', false), FILTER_VALIDATE_BOOL);

        if ($populatedTables->isNotEmpty() && ! $allowDataDrop) {
            throw new RuntimeException(
                'Legacy data exists in '.$populatedTables->implode(', ').'. Back it up and set ALLOW_INCREMENT_ONE_LEGACY_DATA_DROP=true to continue.'
            );
        }
    }

    private function copyLegacyData(): void
    {
        if (! Schema::hasTable('courses_legacy_i1')) {
            return;
        }
        $now = now();
        foreach (DB::table('courses_legacy_i1')->get() as $old) {
            DB::table('courses')->insert(['course_id' => $old->id, 'course_code' => $old->code, 'course_title' => $old->name, 'created_at' => $old->created_at ?? $now, 'updated_at' => $old->updated_at ?? $now]);
            DB::table('course_offerings')->insert(['offering_id' => $old->id, 'course_id' => $old->id, 'instructor_id' => $old->instructor_id, 'section_id' => null, 'semester' => 'Unspecified', 'academic_year' => (string) now()->year, 'status' => 'active', 'created_at' => $old->created_at ?? $now, 'updated_at' => $old->updated_at ?? $now]);
        }
        if (Schema::hasTable('enrollments_legacy_i1')) {
            foreach (DB::table('enrollments_legacy_i1')->get() as $old) {
                DB::table('enrollments')->insertOrIgnore(['offering_id' => $old->course_id, 'student_id' => $old->user_id, 'enrolled_at' => $old->created_at, 'status' => 'active', 'created_at' => $old->created_at ?? $now, 'updated_at' => $old->updated_at ?? $now]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'This structural migration is not reversible. Restore from backup or use migrate:fresh in development.'
        );
    }
};
