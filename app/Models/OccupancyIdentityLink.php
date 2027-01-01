<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OccupancyIdentityLink extends Model
{
    protected $fillable = [
        'session_id', 'occupancy_log_id', 'user_id', 'attendance_id',
        'verification_id', 'reviewed_by', 'basis', 'confirmed_at',
    ];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function occupancyLog()
    {
        return $this->belongsTo(OccupancyLog::class, 'occupancy_log_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
