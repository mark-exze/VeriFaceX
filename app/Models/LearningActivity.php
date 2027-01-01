<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningActivity extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted:array', 'is_open' => 'boolean', 'release_review' => 'boolean'];
    }

    public function attempts()
    {
        return $this->hasMany(ActivityAttempt::class, 'activity_id');
    }
}
