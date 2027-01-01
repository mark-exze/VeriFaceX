<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ModelEvaluationCommandTest extends TestCase
{
    public function test_labeled_trials_produce_reproducible_metrics(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'vx-eval-');
        try {
            file_put_contents($path, "trial_id,actual,predicted\na,1,1\nb,1,1\nc,1,0\nd,0,1\ne,0,0\n");
            $this->assertSame(0, Artisan::call('verifacex:evaluate-model', ['csv' => $path, '--model' => 'synthetic-test-only', '--threshold' => '0.5']));
            $result = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame(['TP' => 2, 'TN' => 1, 'FP' => 1, 'FN' => 1], $result['confusion_matrix']);
            $this->assertEquals(['accuracy' => 0.6, 'precision' => 0.666667, 'recall' => 0.666667, 'false_acceptance_rate' => 0.5, 'false_rejection_rate' => 0.333333], $result['metrics']);
            $this->assertSame(hash_file('sha256', $path), $result['source_sha256']);
        } finally {
            unlink($path);
        }
    }

    public function test_absent_negative_trials_do_not_fabricate_a_false_acceptance_rate(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'vx-eval-');
        try {
            file_put_contents($path, "trial_id,actual,predicted\na,1,1\n");
            Artisan::call('verifacex:evaluate-model', ['csv' => $path, '--model' => 'synthetic-test-only', '--threshold' => '0.5']);
            $this->assertNull(json_decode(Artisan::output(), true)['metrics']['false_acceptance_rate']);
            file_put_contents($path, "trial_id,actual,predicted\na,1,1\na,0,0\n");
            $this->assertSame(1, Artisan::call('verifacex:evaluate-model', ['csv' => $path, '--model' => 'synthetic-test-only', '--threshold' => '0.5']));
        } finally {
            unlink($path);
        }
    }
}
