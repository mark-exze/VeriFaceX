<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoftwareEvaluation extends Model
{
    protected $primaryKey = 'evaluation_id';

    protected $fillable = [
        'user_id',
        'functional_suitability',
        'performance_efficiency',
        'compatibility',
        'usability',
        'reliability',
        'security',
        'maintainability',
        'portability',
        'comments',
        'instrument_response',
    ];

    protected $casts = ['instrument_response' => 'array'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
