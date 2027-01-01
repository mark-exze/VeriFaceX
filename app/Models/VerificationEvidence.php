<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationEvidence extends Model
{
    protected $table = 'verification_evidences';

    protected $primaryKey = 'verification_evidence_id';

    protected $fillable = ['verification_id', 'snapshot_path', 'encrypted_snapshot', 'captured_at', 'expires_at'];

    protected $hidden = ['snapshot_path', 'encrypted_snapshot'];

    protected function casts(): array
    {
        return ['encrypted_snapshot' => 'encrypted', 'captured_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function verificationLog()
    {
        return $this->belongsTo(VerificationLog::class, 'verification_id', 'verification_id');
    }
}
