<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $primaryKey = 'report_id';

    public $timestamps = false;

    protected $fillable = ['generated_by', 'report_type', 'file_path', 'generated_at'];

    public function author()
    {
        return $this->belongsTo(User::class, 'generated_by', 'user_id');
    }
}
