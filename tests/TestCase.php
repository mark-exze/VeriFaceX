<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function archiveForDeletion(string $type, array $ids): void
    {
        $pending = array_values(array_diff($ids, DB::table('record_archives')->where('entity_type', $type)->whereIn('record_id', $ids)->pluck('record_id')->all()));
        if ($pending) {
            $this->confirmedMutation('POST', route('admin.data.archive', $type), ['record_ids' => $pending], true)->assertOk();
        }
    }

    protected function confirmedMutation(string $method, string $uri, array $data = [], bool $json = false): TestResponse
    {
        if (strtoupper($method) === 'DELETE' && preg_match('#/admin/data-management/([a-z_]+)$#', parse_url($uri, PHP_URL_PATH), $match)) {
            $this->archiveForDeletion($match[1], $data['record_ids']);
        }
        // Explicit opt-in for positive workflow tests, always using isolated fixture accounts.
        $password = 'Synthetic-Confirmation-Only-123!';
        $actor = Auth::user();
        $actor->update(['password' => $password]);
        $preview = $this->postJson(route('safeguards.preview'), [
            'url' => $uri,
            'method' => strtoupper($method),
            'data' => array_intersect_key($data, array_flip(['status', 'student_ids', 'instructor_ids', 'remove_ids', 'offering_id', 'record_ids'])),
        ])->assertOk()->json();
        if ($preview['required']) {
            $data += [
                'deletion_token' => $preview['token'],
                'current_password' => $password,
                'deletion_confirmation' => $preview['plan']['confirmation_phrase'],
            ];
        }

        return $json ? $this->json(strtoupper($method), $uri, $data) : $this->call(strtoupper($method), $uri, $data);
    }

    public function createApplication()
    {
        $app = parent::createApplication();
        $this->assertTrue($app->environment('testing'));
        $this->assertFalse($app->configurationIsCached(), 'Tests must not use cached application configuration.');
        $this->assertSame('sqlite', $app['config']['database.default']);
        $this->assertSame(':memory:', $app['config']['database.connections.sqlite.database']);
        $this->assertEmpty($app['config']['database.connections.sqlite.url']);

        return $app;
    }
}
