<?php

use App\Http\Controllers\Api\BiometricSyncController;
use App\Http\Controllers\Api\HybridEventController;
use Illuminate\Support\Facades\Route;

// Machine authentication is independent of browser cookies and CSRF exemptions.
Route::post('/hybrid/events', HybridEventController::class)->middleware('throttle:120,1');
Route::post('/hybrid/biometrics', BiometricSyncController::class)->middleware('throttle:120,1');
