<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VerificationType extends Model
{
    protected $primaryKey = 'verification_type_id';

    protected $fillable = ['type_name', 'description'];

    public function logs()
    {
        return $this->hasMany(VerificationLog::class, 'verification_type_id', 'verification_type_id');
    }
}
