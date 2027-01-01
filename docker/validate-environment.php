<?php

// No Laravel boot and no database connection: reject unsafe cloud settings first.
$errors = [];
$required = [
    'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'DEPLOYMENT_MODE' => 'cloud',
    'SESSION_DRIVER' => 'database', 'SESSION_ENCRYPT' => 'true',
    'SESSION_SECURE_COOKIE' => 'true', 'SESSION_HTTP_ONLY' => 'true',
    'SESSION_SAME_SITE' => 'lax', 'CACHE_STORE' => 'database',
    'LOG_CHANNEL' => 'stderr', 'QUEUE_CONNECTION' => 'sync',
    'ALLOW_INCREMENT_ONE_LEGACY_DATA_DROP' => 'false',
];
foreach ($required as $name => $value) {
    if (getenv($name) !== $value) {
        $errors[] = "$name must be $value";
    }
}
foreach (['APP_KEY', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'TRUSTED_PROXIES'] as $name) {
    if (! getenv($name)) {
        $errors[] = "$name is required";
    }
}
$key = getenv('APP_KEY') ?: '';
if (! str_starts_with($key, 'base64:') || strlen(base64_decode(substr($key, 7), true) ?: '') !== 32) {
    $errors[] = 'APP_KEY must be a base64-encoded 32-byte key';
}
if (! filter_var(getenv('APP_URL'), FILTER_VALIDATE_URL) || parse_url(getenv('APP_URL') ?: '', PHP_URL_SCHEME) !== 'https') {
    $errors[] = 'APP_URL must be an HTTPS URL';
}
if (! in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true) || getenv('DB_URL') || getenv('DB_SOCKET')) {
    $errors[] = 'Use explicit external MySQL/MariaDB connection fields, without DB_URL or DB_SOCKET';
}
if (in_array(strtolower(getenv('DB_HOST') ?: ''), ['localhost', '127.0.0.1', '::1', 'host.docker.internal'], true)) {
    $errors[] = 'DB_HOST must identify the dedicated cloud database';
}
$ca = getenv('MYSQL_ATTR_SSL_CA');
if (! $ca || ! is_readable($ca) || ! openssl_x509_read(file_get_contents($ca))) {
    $errors[] = 'MYSQL_ATTR_SSL_CA must point to a readable PEM CA certificate';
}
if ($errors) {
    fwrite(STDERR, "Unsafe or incomplete cloud configuration:\n- ".implode("\n- ", $errors)."\n");
    exit(1);
}
