<?php

return [
    'enabled' => env('HYBRID_ENABLED', false),
    // Separate privileged credential: attendance event credentials cannot read templates.
    'biometric_enabled' => env('HYBRID_BIOMETRIC_SYNC_ENABLED', false),
    'biometric_secret' => env('HYBRID_BIOMETRIC_SECRET'),
    'biometric_state_path' => storage_path('app/private/hybrid/biometrics.enc'),
    // Room-scoped workstation credential. Never expose it in views.
    'station_id' => env('HYBRID_STATION_ID'),
    'secret' => env('HYBRID_STATION_SECRET'),
    'room_id' => (int) env('HYBRID_ROOM_ID', 0),
    'local_room_id' => (int) env('HYBRID_LOCAL_ROOM_ID', 0),
    'room_ids' => array_map('intval', explode(',', env('HYBRID_ROOM_IDS', env('HYBRID_ROOM_ID', '0')))),
    'local_room_ids' => array_map('intval', explode(',', env('HYBRID_LOCAL_ROOM_IDS', env('HYBRID_LOCAL_ROOM_ID', '0')))),
    // Legacy queued events only. New events never use an operator or session map.
    'operator_email' => env('HYBRID_OPERATOR_EMAIL'),
    'cloud_url' => env('HYBRID_CLOUD_URL'),
    'session_map' => json_decode(env('HYBRID_SESSION_MAP', '{}'), true) ?: [],
    'max_age' => 900,
    'queue_limit' => 2000,
    'queue_path' => storage_path('app/private/hybrid/outbox.enc'),
];
