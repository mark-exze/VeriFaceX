<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictCloudCapture;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RenderDeploymentTest extends TestCase
{
    public function test_cloud_rejects_all_registered_capture_routes_before_database_access(): void
    {
        config(['deployment.mode' => 'cloud']);
        $checked = 0;
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            $uri = preg_replace('/\{[^}]+\}/', '1', $uri);
            foreach ($route->methods() as $method) {
                $request = Request::create('/'.ltrim($uri, '/'), $method);
                $blocked = $request->is('api/attendance/*', 'api/facial-*', 'api/occupancy/events', 'api/occupancy/entry-evidence', '*/facial-verification', 'admin/evidence/*')
                    || ($method !== 'GET' && $request->is('*/face-enrollment*', '*/face-reenrollment-requests*'));
                if (! $blocked) {
                    continue;
                }
                try {
                    (new RestrictCloudCapture)->handle(Request::create('/'.ltrim($uri, '/'), $method), fn () => response('unexpected'));
                    $this->fail("Capture route was allowed: $method $uri");
                } catch (HttpException $exception) {
                    $this->assertSame(403, $exception->getStatusCode(), $uri);
                    $checked++;
                }
            }
        }
        $this->assertGreaterThan(10, $checked);
    }

    public function test_lab_capture_and_cloud_normal_pages_pass_through(): void
    {
        foreach (['lab' => '/student/face-enrollment', 'cloud' => '/student/dashboard'] as $mode => $path) {
            config(['deployment.mode' => $mode]);
            $response = (new RestrictCloudCapture)->handle(Request::create($path), fn () => response('allowed'));
            $this->assertSame('allowed', $response->getContent());
        }
    }

    public function test_cloud_cannot_generate_ephemeral_push_keys(): void
    {
        config(['deployment.mode' => 'cloud']);
        $this->artisan('students:push-keys')->assertExitCode(1);
    }

    public function test_startup_rejects_missing_tls_without_exposing_secrets(): void
    {
        $process = new Process(
            [PHP_BINARY, base_path('docker/validate-environment.php')],
            base_path(),
            ['DB_PASSWORD' => 'synthetic-test-secret-never-log', 'MYSQL_ATTR_SSL_CA' => '/missing-ca.pem'],
        );
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertStringContainsString('MYSQL_ATTR_SSL_CA', $process->getErrorOutput());
        $this->assertStringNotContainsString('synthetic-test-secret-never-log', $process->getErrorOutput());
    }

    public function test_trusted_render_proxy_preserves_https_and_client_ip(): void
    {
        TrustProxies::at('*');
        $request = Request::create('http://pilot.example/up', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '192.0.2.10',
            'HTTP_X_FORWARDED_PORT' => '443',
        ]);
        try {
            (new TrustProxies)->handle($request, function ($request) {
                $this->assertTrue($request->isSecure());
                $this->assertSame('192.0.2.10', $request->ip());

                return response('ok');
            });
        } finally {
            TrustProxies::flushState();
            Request::setTrustedProxies([], 0);
        }
    }
}
