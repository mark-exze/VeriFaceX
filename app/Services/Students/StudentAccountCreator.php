<?php

namespace App\Services\Students;

use App\Models\Role;
use App\Models\User;
use App\Services\Academics\AcademicSectionResolver;

class StudentAccountCreator
{
    public function __construct(
        private readonly AcademicSectionResolver $sections,
        private readonly TemporaryPasswordGenerator $passwords,
    ) {}

    /** @return array{student: User, temporary_password: string} */
    public function create(array $attributes): array
    {
        $attributes = StudentDataSanitizer::sanitize($attributes);
        $temporaryPassword = $this->passwords->generate();
        $academicSection = $this->sections->resolve($attributes['program'], (int) $attributes['year_level'], $attributes['section']);
        unset($attributes['program'], $attributes['year_level'], $attributes['section']);

        $student = User::create([
            ...$attributes,
            'password' => $temporaryPassword,
            'role_id' => Role::firstOrCreate(['role_name' => 'Student'])->role_id,
            'academic_section_id' => $academicSection->section_id,
            'status' => 'Active',
            'must_change_password' => true,
        ]);

        return ['student' => $student, 'temporary_password' => $temporaryPassword];
    }
}
