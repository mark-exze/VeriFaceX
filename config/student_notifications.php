<?php

$keyFile = storage_path('app/private/webpush.json');
$keys = is_file($keyFile) ? (json_decode(file_get_contents($keyFile), true) ?: []) : [];

return [
    'public_key' => env('WEBPUSH_PUBLIC_KEY') ?: ($keys['publicKey'] ?? null),
    'private_key' => env('WEBPUSH_PRIVATE_KEY') ?: ($keys['privateKey'] ?? null),
    'subject' => env('WEBPUSH_SUBJECT', 'mailto:verifacex@example.com'),
    'reminder_minutes' => 15,
];
