<?php

namespace App\Models;

use App\Enums\VerificationResult;
use Illuminate\Database\Eloquent\Model;

class VerificationLog extends Model
{
    protected $primaryKey = 'verification_id';

    protected $fillable = ['session_id', 'user_id', 'device_id', 'verification_type_id', 'result', 'confidence_score', 'failure_reason', 'metadata', 'verified_at'];

    protected $hidden = ['confidence_score', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'verified_at' => 'datetime', 'confidence_score' => 'decimal:4', 'result' => VerificationResult::class];
    }

    public function outcomeLabel(): string
    {
        return match (true) {
            $this->result === VerificationResult::Error => 'Error',
            $this->type?->type_name === 'Face' && $this->failure_reason === 'face_mismatch' => 'Face mismatch',
            $this->result === VerificationResult::Accepted && ! $this->failure_reason => match ($this->type?->type_name) {
                'Barcode' => 'Barcode accepted',
                'Face' => 'Face matched',
                default => 'Accepted',
            },
            default => ucfirst($this->result->value),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function type()
    {
        return $this->belongsTo(VerificationType::class, 'verification_type_id', 'verification_type_id');
    }

    public function session()
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id', 'session_id');
    }

    public function device()
    {
        return $this->belongsTo(Device::class, 'device_id', 'device_id');
    }

    public function evidence()
    {
        return $this->hasOne(VerificationEvidence::class, 'verification_id', 'verification_id');
    }
}
