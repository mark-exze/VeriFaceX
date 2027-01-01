<?php

namespace Tests\Feature;

use App\Services\Production\InitialAdministrator;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class BootstrapConnectionGuardTest extends TestCase
{
    private function runScenario(string $cipher, bool $existing = false, bool $fail = false): void
    {
        $values = ['BOOTSTRAP_ADMIN_ENABLED' => 'true', 'BOOTSTRAP_EXPECTED_DB_HOST' => 'synthetic.aivencloud.com',
            'BOOTSTRAP_EXPECTED_DB_DATABASE' => 'synthetic', 'BOOTSTRAP_ADMIN_PASSWORD' => 'Synthetic-Only-Password!42'];
        $old = [];
        foreach ($values as $key => $value) {
            $old[$key] = getenv($key);
            putenv("$key=$value");
        }
        app()->instance('env', 'production');
        config(['deployment.mode' => 'cloud']);
        try {
            $connection = Mockery::mock();
            DB::shouldReceive('connection')->once()->andReturn($connection);
            $connection->shouldReceive('getConfig')->andReturn(['driver' => 'mysql', 'host' => 'synthetic.aivencloud.com', 'database' => 'synthetic',
                'options' => [\PDO::MYSQL_ATTR_SSL_CA => __FILE__, \PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true]]);
            $connection->shouldReceive('disableQueryLog')->once();
            $connection->shouldReceive('selectOne')->with("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->once()->andReturn((object) ['Value' => $cipher]);
            $connection->shouldReceive('selectOne')->with('SELECT DATABASE() AS database_name')->once()->andReturn((object) ['database_name' => 'synthetic']);
            $service = Mockery::mock(InitialAdministrator::class);
            app()->instance(InitialAdministrator::class, $service);
            if ($cipher === '') {
                $service->shouldNotReceive('create');
                $this->artisan('deployment:bootstrap-admin --confirm')->assertExitCode(1);
            } else {
                $connection->shouldReceive('selectOne')->with('SELECT GET_LOCK(?, 0) AS acquired', Mockery::type('array'))->once()->andReturn((object) ['acquired' => 1]);
                $connection->shouldReceive('selectOne')->with('SELECT RELEASE_LOCK(?)', Mockery::type('array'))->once()->andReturn((object) ['released' => 1]);
                $expectation = $service->shouldReceive('create')->once();
                if ($fail) {
                    $expectation->andThrow(new \RuntimeException('Synthetic-Only-Password!42'));
                    $this->artisan('deployment:bootstrap-admin --confirm')
                        ->expectsOutputToContain('Bootstrap failed safely')
                        ->doesntExpectOutputToContain('Synthetic-Only-Password!42')->assertExitCode(1);
                } else {
                    $expectation->andReturn(! $existing);
                    $this->artisan('deployment:bootstrap-admin --confirm')
                        ->expectsOutputToContain($existing ? 'Administrator already exists' : 'Initial administrator created')->assertExitCode(0);
                }
            }
        } finally {
            app()->instance('env', 'testing');
            foreach ($old as $key => $value) {
                putenv($value === false ? $key : "$key=$value");
            }
        }
    }

    public function test_unencrypted_connection_is_rejected_before_lock_or_creation(): void
    {
        $this->runScenario('');
    }

    public function test_existing_administrator_releases_lock_and_allows_startup(): void
    {
        $this->runScenario('TLS-test-cipher', existing: true);
    }

    public function test_failure_releases_lock_and_redacts_exception(): void
    {
        $this->runScenario('TLS-test-cipher', fail: true);
    }
}
