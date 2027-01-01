<?php

// No Laravel boot, database calls, file changes, certificate or path output.
$ca = getenv('MYSQL_ATTR_SSL_CA');
$readable = is_string($ca) && $ca !== '' && is_file($ca) && is_readable($ca);
$bytes = $readable ? @file_get_contents($ca) : false;
$parsed = $bytes !== false && @openssl_x509_read($bytes) !== false;
fwrite(STDOUT, 'worker_ca_readable='.($bytes !== false ? 'true' : 'false').PHP_EOL);
fwrite(STDOUT, 'worker_ca_parseable='.($parsed ? 'true' : 'false').PHP_EOL);
exit($parsed ? 0 : 1);
