<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceSession extends Model
{
    protected $primaryKey = 'session_id';

    protected $fillable = ['course_offering_id', 'schedule_id', 'room_id', 'opened_by', 'session_date', 'opens_at', 'closes_at', 'status'];

    protected function casts(): array
    {
        return ['session_date' => 'date', 'opens_at' => 'datetime', 'closes_at' => 'datetime'];
    }

    public function offering()
    {
        return $this->belongsTo(CourseOffering::class, 'course_offering_id', 'offering_id');
    }

    public function schedule()
    {
        return $this->belongsTo(Schedule::class, 'schedule_id', 'schedule_id');
    }

    public function opener()
    {
        return $this->belongsTo(User::class, 'opened_by', 'user_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function attendanceRecords()
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id', 'session_id');
    }

    public function verificationLogs()
    {
        return $this->hasMany(VerificationLog::class, 'session_id', 'session_id');
    }

    public function occupancyLogs()
    {
        return $this->hasMany(OccupancyLog::class, 'session_id', 'session_id');
    }
}
