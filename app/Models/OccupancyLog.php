<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OccupancyLog extends Model
{
    protected $fillable = [
        'session_id',
        'camera_id',
        'direction',
        'enter_count',
        'exit_count',
        'resulting_occupancy',
        'observed_at',
    ];

    protected function casts(): array
    {
        return [
            'enter_count' => 'integer',
            'exit_count' => 'integer',
            'resulting_occupancy' => 'integer',
            'observed_at' => 'datetime',
        ];
    }

    public function session()
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id', 'session_id');
    }

    public function camera()
    {
        return $this->belongsTo(Camera::class, 'camera_id', 'camera_id');
    }

    public function entryEvidence()
    {
        return $this->hasOne(EntryEvidence::class, 'occupancy_log_id');
    }
}
