<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraEvaluationTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_submission_is_scored_once_and_visible_to_the_administrator(): void
    {
        config(['learning.enabled' => true]);
        $student = User::factory()->create();
        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Administrator'])->role_id,
        ]);

        $this->actingAs($student)->get(route('activity.index'))->assertOk()->assertSee('Open Camera Evaluation');
        $this->get(route('student.camera-evaluation.show'))->assertOk()->assertSee('Back to Learning Activity');
        $this->get(route('admin.camera-evaluation.results'))->assertForbidden();
        $this->post(route('student.camera-evaluation.store'), [])->assertSessionHasErrors('answers.sort1');

        $data = [
            'answers' => array_combine(
                [...array_map(fn ($i) => 'sort'.$i, range(1, 10)), ...array_map(fn ($i) => 'sequence'.$i, range(1, 5)), ...array_map(fn ($i) => 'match'.$i, range(1, 5))],
                [1, 1, 2, 0, 1, 2, 0, 1, 2, 0, 4, 2, 0, 3, 1, 3, 0, 2, 4, 1],
            ),
            'score' => 20,
        ];
        $this->post(route('student.camera-evaluation.tab-exit'))->assertNoContent();
        $this->post(route('student.camera-evaluation.store'), $data)->assertRedirect(route('student.camera-evaluation.show'));
        $this->get(route('student.camera-evaluation.show'))->assertOk()->assertSee('Activity submitted')->assertSee('18 / 20');

        $this->post(route('student.camera-evaluation.store'), array_replace($data, ['justification' => 'Second submission']));
        $this->assertDatabaseCount('camera_evaluation_submissions', 1);
        $this->assertDatabaseHas('camera_evaluation_submissions', [
            'user_id' => $student->user_id,
            'score' => 18,
            'raw_score' => 19,
            'tab_exits' => 1,
            'justification' => '',
        ]);

        $this->actingAs($admin)->get(route('student.camera-evaluation.show'))->assertForbidden();
        $this->get(route('admin.camera-evaluation.results'))->assertOk()->assertSee('18 / 20')->assertDontSee('Written recommendation');
    }
}
