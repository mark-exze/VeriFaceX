<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademicSection extends Model
{
    protected $primaryKey = 'section_id';

    public $timestamps = true;

    public $incrementing = true;

    protected $fillable = ['program', 'year_level', 'section'];

    public function courseOfferings()
    {
        return $this->hasMany(CourseOffering::class, 'section_id', 'section_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return "{$this->program}-{$this->year_level}{$this->section}";
    }
}
