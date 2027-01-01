<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Camera extends Model
{
    protected $primaryKey = 'camera_id';

    protected $fillable = ['room_id', 'camera_name', 'camera_type', 'ip_address', 'status'];

    public function room()
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    public function occupancyLogs()
    {
        return $this->hasMany(OccupancyLog::class, 'camera_id', 'camera_id');
    }
}
