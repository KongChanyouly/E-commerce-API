<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'E-Commerce API Server (API-only, no UI)',
        'health_url' => url('/api/health'),
    ]);
});
