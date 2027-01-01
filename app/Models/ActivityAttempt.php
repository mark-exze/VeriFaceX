<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityAttempt extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'completed_at' => 'immutable_datetime'];
    }

    public function stages()
    {
        return $this->hasMany(ActivityStage::class, 'attempt_id')->orderBy('number');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function activity()
    {
        return $this->belongsTo(LearningActivity::class, 'activity_id');
    }
}
