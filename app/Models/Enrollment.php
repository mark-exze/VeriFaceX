<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    protected $primaryKey = 'enrollment_id';

    protected $fillable = ['offering_id', 'schedule_id', 'student_id', 'enrolled_at', 'status'];

    public function scopeOrderByStudentName($query)
    {
        foreach (['last_name', 'first_name'] as $column) {
            $query->orderBy(User::select($column)->whereColumn('users.user_id', 'enrollments.student_id'));
        }

        return $query;
    }

    protected function casts(): array
    {
        return ['enrolled_at' => 'datetime', 'status' => EnrollmentStatus::class];
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id', 'user_id');
    }

    public function offering()
    {
        return $this->belongsTo(CourseOffering::class, 'offering_id', 'offering_id');
    }

    public function schedule()
    {
        return $this->belongsTo(Schedule::class, 'schedule_id', 'schedule_id');
    }
}
