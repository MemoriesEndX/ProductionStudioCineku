<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::get('v1/health', HealthController::class);
Route::get('v1/version', fn () => ['data' => [
    'name' => config('app.name'),
    'version' => config('app.version'),
]]);
