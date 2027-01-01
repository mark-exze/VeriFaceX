<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Course extends Model
{
    public const STATUS_ACTIVE = 'Active';

    public const STATUS_INACTIVE = 'Inactive';

    protected $primaryKey = 'course_id';

    protected $fillable = ['course_code', 'course_title', 'units', 'lecture_hours', 'laboratory_hours', 'year_level', 'term', 'status'];

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function offerings()
    {
        return $this->hasMany(CourseOffering::class, 'course_id', 'course_id');
    }

    public function enrollments()
    {
        return $this->hasManyThrough(Enrollment::class, CourseOffering::class, 'course_id', 'offering_id', 'course_id', 'offering_id');
    }

    public function schedules()
    {
        return $this->hasManyThrough(Schedule::class, CourseOffering::class, 'course_id', 'offering_id', 'course_id', 'offering_id');
    }

    public function getScheduleDisplayAttribute()
    {
        $schedules = $this->schedules;
        if ($schedules->isEmpty()) {
            return 'No schedule';
        }

        return $schedules->map(function ($s) {
            return $s->day_of_week.' '.$s->start_time.'-'.$s->end_time.($s->room ? ' ('.$s->room->room_name.')' : '');
        })->join(', ');
    }

    public function getCodeAttribute()
    {
        return $this->course_code;
    }

    public function getNameAttribute()
    {
        return $this->course_title;
    }
}
