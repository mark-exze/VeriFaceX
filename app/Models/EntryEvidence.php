<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EntryEvidence extends Model
{
    protected $table = 'entry_evidences';

    protected $primaryKey = 'entry_evidence_id';

    protected $fillable = [
        'occupancy_log_id', 'expected_user_id', 'recognized_user_id', 'status',
        'capture_status', 'snapshot_path', 'encrypted_snapshot', 'match_distance', 'model_version',
        'face_count', 'captured_at', 'expires_at',
    ];

    protected $hidden = ['snapshot_path', 'encrypted_snapshot', 'match_distance'];

    protected function casts(): array
    {
        return [
            'encrypted_snapshot' => 'encrypted',
            'match_distance' => 'float',
            'captured_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function occupancyLog()
    {
        return $this->belongsTo(OccupancyLog::class, 'occupancy_log_id');
    }

    public function expectedUser()
    {
        return $this->belongsTo(User::class, 'expected_user_id', 'user_id');
    }

    public function recognizedUser()
    {
        return $this->belongsTo(User::class, 'recognized_user_id', 'user_id');
    }
}
