<?php

namespace App\Models;

use App\Enums\CourseOfferingStatus;
use App\Services\Security\RecordArchiveService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

class CourseOffering extends Model
{
    protected $primaryKey = 'offering_id';

    protected $fillable = ['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year', 'status'];

    protected function casts(): array
    {
        return ['status' => CourseOfferingStatus::class];
    }

    public static function createUnique(array $attributes): self
    {
        return DB::transaction(function () use ($attributes): self {
            Course::query()->whereKey($attributes['course_id'])->lockForUpdate()->firstOrFail();

            $query = RecordArchiveService::exclude(self::query(), 'course_offerings', 'offering_id')
                ->where('course_id', $attributes['course_id'])
                ->where('instructor_id', $attributes['instructor_id'])
                ->where('semester', $attributes['semester'])
                ->where('academic_year', $attributes['academic_year']);

            isset($attributes['section_id'])
                ? $query->where('section_id', $attributes['section_id'])
                : $query->whereNull('section_id');

            if ($query->exists()) {
                throw new LogicException('An identical course offering already exists.');
            }

            return self::create($attributes);
        });
    }

    public function course()
    {
        return $this->belongsTo(Course::class, 'course_id', 'course_id');
    }

    public function instructor()
    {
        return $this->belongsTo(User::class, 'instructor_id', 'user_id');
    }

    public function section()
    {
        return $this->belongsTo(AcademicSection::class, 'section_id', 'section_id');
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'offering_id', 'offering_id');
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class, 'offering_id', 'offering_id');
    }

    public function attendanceSessions()
    {
        return $this->hasMany(AttendanceSession::class, 'course_offering_id', 'offering_id');
    }
}
