<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Device extends Model
{
    protected $primaryKey = 'device_id';

    protected $fillable = ['device_name', 'room_id', 'ip_address', 'status'];

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function sessions()
    {
        return $this->hasMany(AttendanceSession::class, 'device_id', 'device_id');
    }
}
