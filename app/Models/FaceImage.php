<?php

namespace App\Models;

use App\Services\Security\RecordArchiveService;
use Illuminate\Database\Eloquent\Model;

class FaceImage extends Model
{
    protected $primaryKey = 'image_id';

    public $timestamps = false;

    protected $fillable = ['user_id', 'image_path', 'captured_at', 'expires_at'];

    protected $hidden = ['image_path'];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('unarchived', function ($query): void {
            RecordArchiveService::exclude($query, $query->getModel()->getTable(), $query->getModel()->getKeyName());
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
