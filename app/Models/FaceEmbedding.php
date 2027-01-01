<?php

namespace App\Models;

use App\Casts\LocalFaceTemplate;
use App\Services\Security\RecordArchiveService;
use Illuminate\Database\Eloquent\Model;

class FaceEmbedding extends Model
{
    protected $primaryKey = 'embedding_id';

    protected $guarded = ['embedding_id', 'user_id', 'embedding_vector', 'model_version'];

    protected $hidden = ['embedding_vector'];

    protected $casts = [
        'embedding_vector' => LocalFaceTemplate::class,
    ];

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
