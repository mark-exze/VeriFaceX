<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Schedule extends Model
{
    public const STATUS_ACTIVE = 'Active';

    public const STATUS_INACTIVE = 'Inactive';

    protected $table = 'schedules';

    protected $primaryKey = 'schedule_id';

    public $timestamps = true;

    protected $fillable = ['offering_id', 'room_id', 'day_of_week', 'schedule_type', 'start_time', 'end_time', 'status'];

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function offering()
    {
        return $this->belongsTo(CourseOffering::class, 'offering_id', 'offering_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function attendanceSessions()
    {
        return $this->hasMany(AttendanceSession::class, 'schedule_id', 'schedule_id');
    }
}
