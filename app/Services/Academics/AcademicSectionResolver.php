<?php

namespace App\Services\Academics;

use App\Models\AcademicSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AcademicSectionResolver
{
    public function resolve(string $program, int $yearLevel, string $section): AcademicSection
    {
        $program = preg_replace('/\s+/', ' ', trim($program));
        $section = preg_replace('/\s+/', ' ', trim($section));

        $existing = AcademicSection::query()
            ->whereRaw('LOWER(program) = ?', [mb_strtolower($program)])
            ->where('year_level', $yearLevel)
            ->whereRaw('LOWER(section) = ?', [mb_strtolower($section)])
            ->first();

        if ($existing && Schema::hasTable('record_archives') && DB::table('record_archives')->where('entity_type', 'academic_sections')->where('record_id', $existing->getKey())->exists()) {
            throw ValidationException::withMessages(['section' => 'Restore this section from Archive before assigning it.']);
        }

        return $existing ?? AcademicSection::create([
            'program' => mb_strtoupper($program),
            'year_level' => $yearLevel,
            'section' => mb_strtoupper($section),
        ]);
    }
}
