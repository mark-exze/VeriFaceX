<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaceReenrollmentRequest extends Model
{
    protected $primaryKey = 'request_id';

    protected $fillable = [
        'student_id', 'encrypted_descriptors', 'encrypted_reference_image', 'model_version', 'status',
        'reviewed_by', 'requested_at', 'reviewed_at',
    ];

    protected $hidden = ['encrypted_descriptors', 'encrypted_reference_image'];

    protected function casts(): array
    {
        return [
            'encrypted_descriptors' => 'encrypted:array',
            'encrypted_reference_image' => 'encrypted',
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id', 'user_id');
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'user_id');
    }
}
