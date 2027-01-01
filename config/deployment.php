<?php

return [
    // Local XAMPP keeps existing behavior. The Docker image defaults to cloud.
    'mode' => env('DEPLOYMENT_MODE', 'lab'),
    'browser_monitoring' => env('CLOUD_BROWSER_MONITORING_ENABLED', false),
];
