<?php

namespace App\Console\Commands;

use App\Services\Production\InitialAdministrator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class BootstrapProductionAdministrator extends Command
{
    protected $signature = 'deployment:bootstrap-admin {--confirm : Explicitly authorize this one-time command}';

    protected $description = 'Create the first cloud administrator without altering existing accounts';

    public function handle(InitialAdministrator $bootstrap): int
    {
        $locked = false;
        $connection = null;
        $lockName = null;
        try {
            if (! $this->option('confirm') || getenv('BOOTSTRAP_ADMIN_ENABLED') !== 'true'
                || ! app()->environment('production') || config('deployment.mode') !== 'cloud') {
                $this->error('Bootstrap refused: requires production cloud mode, explicit enablement and --confirm.');

                return self::FAILURE;
            }
            $connection = DB::connection();
            $configuration = $connection->getConfig();
            $ca = $configuration['options'][\PDO::MYSQL_ATTR_SSL_CA] ?? null;
            if (! in_array($configuration['driver'], ['mysql', 'mariadb'], true)
                || ! str_ends_with(strtolower($configuration['host'] ?? ''), '.aivencloud.com')
                || ! getenv('BOOTSTRAP_EXPECTED_DB_HOST') || ! getenv('BOOTSTRAP_EXPECTED_DB_DATABASE')
                || $configuration['host'] !== getenv('BOOTSTRAP_EXPECTED_DB_HOST')
                || $configuration['database'] !== getenv('BOOTSTRAP_EXPECTED_DB_DATABASE')
                || ! $ca || ! is_readable($ca)
                || ($configuration['options'][\PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] ?? false) !== true) {
                $this->error('Bootstrap refused: expected Aiven database and verified TLS configuration are required.');

                return self::FAILURE;
            }
            $connection->disableQueryLog();
            $tls = $connection->selectOne("SHOW SESSION STATUS LIKE 'Ssl_cipher'");
            $identity = $connection->selectOne('SELECT DATABASE() AS database_name');
            if (empty($tls->Value) || $identity->database_name !== getenv('BOOTSTRAP_EXPECTED_DB_DATABASE')) {
                $this->error('Bootstrap refused: encrypted connection and actual database identity could not be verified.');

                return self::FAILURE;
            }
            $lockName = 'verifacex-admin-'.substr(hash('sha256', $configuration['database']), 0, 40);
            $locked = (int) $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lockName])->acquired === 1;
            if (! $locked) {
                $this->error('Bootstrap refused: another bootstrap is running.');

                return self::FAILURE;
            }
            $created = $bootstrap->create([
                'email' => trim(getenv('BOOTSTRAP_ADMIN_EMAIL') ?: ''),
                'university_id' => trim(getenv('BOOTSTRAP_ADMIN_UNIVERSITY_ID') ?: ''),
                'first_name' => trim(getenv('BOOTSTRAP_ADMIN_FIRST_NAME') ?: ''),
                'last_name' => trim(getenv('BOOTSTRAP_ADMIN_LAST_NAME') ?: ''),
                'password_plain' => getenv('BOOTSTRAP_ADMIN_PASSWORD') ?: '',
            ]);
            $this->info($created
                ? 'Initial administrator created. Verify sign-in, then remove all bootstrap secrets and the trigger.'
                : 'Administrator already exists. No account, role or password changed. Remove bootstrap secrets and the trigger.');

            return self::SUCCESS;
        } catch (Throwable) {
            // Never render/report database exceptions: query bindings may contain credentials.
            $this->error('Bootstrap failed safely. Check configuration, schema and account conflicts privately. No credentials are printed.');

            return self::FAILURE;
        } finally {
            if ($locked) {
                try {
                    $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lockName]);
                } catch (Throwable) {
                    // Disconnect releases the connection-scoped lock without exposing errors.
                    $connection->disconnect();
                }
            }
        }
    }
}
