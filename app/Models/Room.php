<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Room extends Model
{
    protected $primaryKey = 'room_id';

    protected $fillable = ['room_name', 'building_name', 'floor', 'status'];

    public function devices()
    {
        return $this->hasMany(Device::class, 'room_id', 'room_id');
    }

    public function cameras()
    {
        return $this->hasMany(Camera::class, 'room_id', 'room_id');
    }

    public function sessions()
    {
        return $this->hasMany(AttendanceSession::class, 'room_id', 'room_id');
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class, 'room_id', 'room_id');
    }

    public function isInUse(): bool
    {
        return $this->schedules()->exists()
            || $this->devices()->where('status', 'Active')->exists()
            || $this->cameras()->where('status', 'Active')->exists()
            || $this->sessions()->whereIn('status', ['scheduled', 'open'])->exists();
    }
}
