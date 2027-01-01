<?php

return [
    'enabled' => env('CAMERA_STREAMING_ENABLED', true),
    // Empty ICE configuration supports direct connections on reachable networks.
    'stun_url' => env('CAMERA_STREAMING_STUN_URL'),
    'turn_url' => env('CAMERA_STREAMING_TURN_URL'),
    'turn_secret' => env('CAMERA_STREAMING_TURN_SECRET'),
];
