<?php

namespace App\Models;

use App\Enums\AttendanceMethod;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecord extends Model
{
    protected $table = 'attendance_records';

    protected $primaryKey = 'attendance_id';

    protected $fillable = ['session_id', 'user_id', 'status_id', 'check_in_at', 'check_out_at', 'attendance_method', 'remarks'];

    protected function casts(): array
    {
        return ['check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'attendance_method' => AttendanceMethod::class];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function session()
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id', 'session_id');
    }

    public function status()
    {
        return $this->belongsTo(AttendanceStatus::class, 'status_id', 'status_id');
    }
}
