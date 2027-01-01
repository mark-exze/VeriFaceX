<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfferingSectionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_section_is_hidden_without_deletion_and_appears_with_first_offering(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $section = AcademicSection::create(['program' => 'VISIBILITY', 'year_level' => 4, 'section' => 'B']);
        $this->actingAs($admin)->get(route('admin.course-offerings'))->assertOk()->assertDontSee('VISIBILITY-4B')
            ->assertViewHas('sections', fn ($sections) => $sections->every(fn ($item) => $item->courseOfferings()->exists()));
        $this->assertDatabaseHas('academic_sections', ['section_id' => $section->section_id]);
        $offering = CourseOffering::firstOrFail()->replicate();
        $offering->section_id = $section->section_id;
        $offering->save();
        $this->get(route('admin.course-offerings'))->assertOk()->assertSee('VISIBILITY-4B')
            ->assertViewHas('sectionCounts', fn ($counts) => (int) $counts[$section->section_id] === 1);
        $this->assertDatabaseHas('academic_sections', ['section_id' => $section->section_id, 'program' => 'VISIBILITY']);
    }
}
