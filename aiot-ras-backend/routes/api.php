<?php

use App\Http\Controllers\Api\Admin\AdminSummaryController;
use App\Http\Controllers\Api\Admin\DeviceAdminController;
use App\Http\Controllers\Api\Admin\PondAdminController;
use App\Http\Controllers\Api\Admin\PushTestController;
use App\Http\Controllers\Api\Admin\ThresholdAdminController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceDetectionController;
use App\Http\Controllers\Api\DeviceReadingController;
use App\Http\Controllers\Api\ForecastController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\PondController;
use App\Http\Controllers\Api\PondDetectionController;
use App\Http\Controllers\Api\PondReadingController;
use App\Http\Controllers\Api\PushTokenController;
use App\Http\Controllers\Api\ThresholdController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/health', HealthController::class)->middleware('auth:sanctum');
Route::post('/v1/auth/google', [AuthController::class, 'googleLogin'])->middleware('throttle:api-login');

$registerApiRoutes = function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api-login');

    Route::post('/device/readings', [DeviceReadingController::class, 'store'])
        ->middleware(['auth.device', 'throttle:device-ingest']);

    Route::post('/device/detections', [DeviceDetectionController::class, 'store'])
        ->middleware(['auth.device', 'throttle:device-ingest']);

    Route::middleware(['auth:sanctum', 'throttle:api-user'])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::middleware('role:admin,petugas')->group(function (): void {
            Route::get('/ponds', [PondController::class, 'index']);
            Route::get('/ponds/{pond}', [PondController::class, 'show']);
            Route::get('/ponds/{pond}/readings/latest', [PondReadingController::class, 'latest']);
            Route::get('/ponds/{pond}/readings', [PondReadingController::class, 'index']);
            Route::get('/ponds/{pond}/readings/series', [PondReadingController::class, 'series']);
            Route::get('/ponds/{pond}/summary', [PondReadingController::class, 'summary']);
            Route::get('/ponds/{pond}/forecast', [ForecastController::class, 'show']);
            Route::get('/ponds/{pond}/detections/latest', [PondDetectionController::class, 'latest']);
            Route::get('/ponds/{pond}/detections/{event}/snapshot', [PondDetectionController::class, 'snapshot']);
            Route::get('/ponds/{pond}/detections', [PondDetectionController::class, 'index']);
            Route::get('/thresholds', [ThresholdController::class, 'index']);
            Route::get('/alerts', [AlertController::class, 'index']);
            Route::patch('/alerts/{alert}/read', [AlertController::class, 'markAsRead']);

            Route::post('/push-tokens', [PushTokenController::class, 'store']);
            Route::delete('/push-tokens', [PushTokenController::class, 'destroy']);
        });

        Route::middleware('role:admin')->group(function (): void {
            Route::post('admin/push/test', PushTestController::class);

            Route::apiResource('users', UserController::class);
            Route::apiResource('admin/ponds', PondAdminController::class);
            Route::apiResource('admin/devices', DeviceAdminController::class);
            Route::post('admin/devices/{device}/rotate-key', [DeviceAdminController::class, 'rotateKey']);
            Route::get('admin/thresholds', [ThresholdAdminController::class, 'index']);
            Route::post('admin/thresholds', [ThresholdAdminController::class, 'store']);
            Route::get('admin/thresholds/{parameter}', [ThresholdAdminController::class, 'show']);
            Route::match(['put', 'patch'], 'admin/thresholds/{parameter}', [ThresholdAdminController::class, 'update']);
            Route::delete('admin/thresholds/{parameter}', [ThresholdAdminController::class, 'destroy']);
        });
    });
};

Route::middleware('api.deprecated')->group($registerApiRoutes);
Route::prefix('v1')->group($registerApiRoutes);

Route::middleware(['auth:sanctum', 'throttle:api-user', 'role:admin'])
    ->get('v1/admin/summary', AdminSummaryController::class);

Route::middleware(['auth:sanctum', 'throttle:api-user', 'role:admin,petugas'])
    ->get('v1/alerts/recent', [AlertController::class, 'recent']);
