<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MonitoringApiResponseTest extends TestCase
{
    public function test_api_errors_remain_json_even_when_a_browser_requests_html(): void
    {
        foreach ([419, 503] as $status) {
            Route::get('/api/monitoring-test-'.$status, fn () => abort($status));
            $this->get('/api/monitoring-test-'.$status, ['Accept' => 'text/html'])
                ->assertStatus($status)->assertHeader('Content-Type', 'application/json');
        }
    }
}
