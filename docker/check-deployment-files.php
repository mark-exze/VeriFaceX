<?php

// Build-only check. Does not boot Laravel, read credentials or connect to a database.
$root = $argv[1] ?? dirname(__DIR__);
$required = [
    'artisan',
    'bootstrap/app.php',
    'docker/entrypoint.sh',
    'docker/validate-environment.php',
    'docker/check-worker-ca.php',
    'docker/php-render.ini',
    'docker/apache-render.conf',
    'config/deployment.php',
    'config/database.php',
    'app/Http/Middleware/RestrictCloudCapture.php',
    'app/Console/Commands/BootstrapProductionAdministrator.php',
    'app/Services/Production/InitialAdministrator.php',
];
foreach ($required as $file) {
    if (! is_file($root.'/'.$file) || ! is_readable($root.'/'.$file) || filesize($root.'/'.$file) === 0) {
        fwrite(STDERR, "Required deployment file missing or empty: $file\n");
        exit(1);
    }
}
fwrite(STDOUT, "Required deployment files verified.\n");
