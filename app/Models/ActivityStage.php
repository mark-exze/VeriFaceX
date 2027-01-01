<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivityStage extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['lease_hash'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'scrambles' => 'array', 'started_at' => 'immutable_datetime', 'deadline' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'lease_until' => 'immutable_datetime', 'cooldown_until' => 'immutable_datetime'];
    }

    public function events()
    {
        return $this->hasMany(ActivityEvent::class, 'stage_id');
    }
}
