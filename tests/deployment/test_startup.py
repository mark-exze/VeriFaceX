"""Exercise the actual entrypoint startup prefix with fake PHP/Apache, no DB access."""
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
BASH = shutil.which("bash") if os.name != "nt" else r"C:\Program Files\Git\bin\bash.exe"


@unittest.skipUnless(BASH and Path(BASH).exists(), "An existing Bash installation is required")
class StartupTest(unittest.TestCase):
    def run_startup(self, flag=None, failure="", repeats=1, diagnostic=False, evidence_migration=False):
        with tempfile.TemporaryDirectory(prefix="verifacex-startup-") as directory:
            work = Path(directory)
            prefix = (ROOT / "docker/entrypoint.sh").read_text().split('railway_port=')[0]
            (work / "startup.sh").write_bytes((prefix + 'exec apache2-foreground\n').encode())
            (work / "php").write_bytes(b'#!/bin/sh\necho "$*" >> "$TRACE"\ncase "$*" in\n *validate-environment*) [ "$FAIL" != validate ] || exit 1;;\n *deployment:bootstrap-admin*) [ "$FAIL" != bootstrap ] || exit 1;;\n *"artisan migrate"*) [ "$FAIL" != migration ] || exit 1;;\nesac\nexit 0\n')
            (work / "apache2-foreground").write_bytes(b'#!/bin/sh\necho apache >> "$TRACE"\n[ -z "${BOOTSTRAP_ADMIN_PASSWORD:-}" ] || echo password-inherited >> "$TRACE"\n')
            (work / "runuser").write_bytes(b'#!/bin/sh\necho "runuser $*" >> "$TRACE"\n[ "$FAIL" != diagnostic ]\n')
            for name in ['php', 'apache2-foreground', 'runuser']:
                (work / name).chmod(0o755)
            env = dict(os.environ, FAIL=failure, TRACE='trace', BOOTSTRAP_ADMIN_PASSWORD='synthetic-secret')
            env.pop('BOOTSTRAP_ADMIN_ENABLED', None)
            env['RENDER_CA_DIAGNOSTIC'] = 'true' if diagnostic else 'false'
            env['RUN_APPROVED_CLOUD_EVIDENCE_MIGRATION'] = 'true' if evidence_migration else 'false'
            if flag is not None:
                env['BOOTSTRAP_ADMIN_ENABLED'] = flag
            results = [subprocess.run([BASH, '-c', 'export PATH="$PWD:$PATH"; sh startup.sh'], cwd=work, env=env, text=True, capture_output=True) for _ in range(repeats)]
            trace = (work / 'trace').read_text().splitlines()
            for result in results:
                self.assertNotIn('synthetic-secret', result.stdout + result.stderr)
            return results, trace

    def test_evidence_migration_is_explicit_and_limited_to_approved_file(self):
        results, trace = self.run_startup(evidence_migration=True)
        self.assertEqual(results[0].returncode, 0)
        command = 'artisan migrate --path=database/migrations/2026_11_09_000002_add_encrypted_cloud_evidence.php --force --no-interaction'
        self.assertIn(command, trace)
        self.assertLess(trace.index('artisan config:cache'), trace.index(command))
        self.assertLess(trace.index(command), trace.index('apache'))
        _, disabled = self.run_startup()
        self.assertFalse(any('artisan migrate' in line for line in disabled))

    def test_failed_approved_migration_stops_apache_without_sensitive_output(self):
        results, trace = self.run_startup(failure='migration', evidence_migration=True)
        self.assertNotEqual(results[0].returncode, 0)
        self.assertNotIn('apache', trace)
        self.assertIn('migration failed', results[0].stderr)

    def test_worker_diagnostic_uses_www_data_before_bootstrap(self):
        results, trace = self.run_startup('true', diagnostic=True)
        self.assertEqual(results[0].returncode, 0)
        self.assertTrue(trace[1].startswith('runuser -u www-data -- php '))
        self.assertIn('docker/check-worker-ca.php', trace[1])
        self.assertEqual(trace[2], 'artisan deployment:bootstrap-admin --confirm')

    def test_failed_worker_diagnostic_blocks_bootstrap_and_apache(self):
        results, trace = self.run_startup('true', failure='diagnostic', diagnostic=True)
        self.assertNotEqual(results[0].returncode, 0)
        self.assertNotIn('apache', trace)
        self.assertNotIn('artisan deployment:bootstrap-admin --confirm', trace)

    def test_enabled_runs_after_validation_before_apache_and_scrubs_password(self):
        results, trace = self.run_startup('true')
        self.assertEqual(results[0].returncode, 0)
        self.assertEqual(trace[:2], ['docker/validate-environment.php', 'artisan deployment:bootstrap-admin --confirm'])
        self.assertEqual(trace[-1], 'apache')
        self.assertNotIn('password-inherited', trace)

    def test_missing_false_and_other_values_do_not_bootstrap(self):
        for flag in [None, 'false', 'TRUE', '1']:
            with self.subTest(flag=flag):
                results, trace = self.run_startup(flag)
                self.assertEqual(results[0].returncode, 0)
                self.assertFalse(any('bootstrap-admin' in line for line in trace))
                self.assertIn('apache', trace)

    def test_failed_bootstrap_stops_before_cache_and_apache(self):
        results, trace = self.run_startup('true', 'bootstrap')
        self.assertNotEqual(results[0].returncode, 0)
        self.assertNotIn('apache', trace)
        self.assertNotIn('artisan config:cache', trace)
        self.assertIn('deployment startup stopped', results[0].stderr)

    def test_invalid_environment_never_attempts_bootstrap(self):
        results, trace = self.run_startup('true', 'validate')
        self.assertNotEqual(results[0].returncode, 0)
        self.assertEqual(trace, ['docker/validate-environment.php'])

    def test_repeated_startup_delegates_once_per_process_to_idempotent_command(self):
        results, trace = self.run_startup('true', repeats=2)
        self.assertTrue(all(result.returncode == 0 for result in results))
        self.assertEqual(trace.count('artisan deployment:bootstrap-admin --confirm'), 2)
        self.assertEqual(trace.count('apache'), 2)


class DeploymentFilesTest(unittest.TestCase):
    def test_diagnostic_rejects_missing_or_invalid_ca_without_disclosing_content(self):
        with tempfile.TemporaryDirectory(prefix='verifacex-ca-') as directory:
            path = Path(directory) / 'invalid.pem'
            path.write_text('synthetic-private-content')
            for candidate, readable in [(path, 'true'), (path.parent / 'missing.pem', 'false')]:
                env = dict(os.environ, MYSQL_ATTR_SSL_CA=str(candidate))
                result = subprocess.run(['php', str(ROOT / 'docker/check-worker-ca.php')], env=env, capture_output=True, text=True)
                self.assertEqual(result.returncode, 1)
                self.assertEqual(result.stdout.splitlines(), ['worker_ca_readable=' + readable, 'worker_ca_parseable=false'])
                self.assertEqual(result.stderr, '')

    def test_complete_checkout_passes(self):
        result = subprocess.run(['php', str(ROOT / 'docker/check-deployment-files.php')], capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)

    def test_missing_validator_fails_before_runtime(self):
        with tempfile.TemporaryDirectory(prefix='verifacex-files-') as directory:
            root = Path(directory)
            for name in ['artisan', 'bootstrap/app.php', 'docker/entrypoint.sh']:
                path = root / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_text('fixture')
            result = subprocess.run(['php', str(ROOT / 'docker/check-deployment-files.php'), str(root)], capture_output=True, text=True)
            self.assertNotEqual(result.returncode, 0)
            self.assertIn('docker/validate-environment.php', result.stderr)


if __name__ == '__main__':
    unittest.main()
