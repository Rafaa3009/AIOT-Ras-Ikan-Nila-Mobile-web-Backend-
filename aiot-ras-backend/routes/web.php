<?php

use App\Http\Controllers\Web\Admin\DeviceAdminController;
use App\Http\Controllers\Web\Admin\PondAdminController;
use App\Http\Controllers\Web\Admin\ThresholdAdminController;
use App\Http\Controllers\Web\Admin\UserAdminController;
use App\Http\Controllers\Web\AlertController;
use App\Http\Controllers\Web\ApiDocumentationController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\FirebaseMessagingServiceWorkerController;
use App\Http\Controllers\Web\GoogleAuthController;
use App\Http\Controllers\Web\HistoryController;
use App\Http\Controllers\Web\PondController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Autentikasi Web
|--------------------------------------------------------------------------
*/
Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:5,1');
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::post('/logout', [AuthController::class, 'destroy'])->name('logout')->middleware('auth');

// Service worker FCM web. Harus berada di root agar cakupannya "/".
Route::get('/firebase-messaging-sw.js', FirebaseMessagingServiceWorkerController::class)
    ->name('web.firebase-messaging-sw');

// Halaman depan (Landing / Welcome)
Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('web.dashboard');
    }

    return view('welcome');
})->name('home');

/*
|--------------------------------------------------------------------------
| Dokumentasi API (khusus admin, dapat dinonaktifkan)
|--------------------------------------------------------------------------
*/
Route::prefix('docs/api')->middleware('api.docs.enabled')->group(function (): void {
    Route::middleware(['auth', 'role.web:admin'])->group(function (): void {
        Route::get('/', [ApiDocumentationController::class, 'index'])->name('web.api-docs');
        Route::get('/openapi.yaml', [ApiDocumentationController::class, 'spec'])->name('web.api-docs.spec');
        Route::get('/assets/{asset}', [ApiDocumentationController::class, 'asset'])->name('web.api-docs.asset');
    });
});

/*
|--------------------------------------------------------------------------
| Rute Aplikasi Web (Auth + Role)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role.web:admin,petugas'])->group(function () {

    // Dasbor utama
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('web.dashboard');

    // Kolam
    Route::get('/ponds', [PondController::class, 'index'])->name('web.ponds.index');
    Route::get('/ponds/{pond}', [PondController::class, 'show'])->name('web.ponds.show');

    // Riwayat
    Route::get('/history', [HistoryController::class, 'index'])->name('web.history');

    // Peringatan
    Route::get('/alerts', [AlertController::class, 'index'])->name('web.alerts.index');
    Route::post('/alerts/{alert}/read', [AlertController::class, 'markAsRead'])->name('web.alerts.read');
});

/*
|--------------------------------------------------------------------------
| Rute Admin (khusus role admin)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role.web:admin'])->group(function () {

    // Manajemen Kolam
    Route::get('/admin/ponds', [PondAdminController::class, 'index'])->name('web.admin.ponds.index');
    Route::get('/admin/ponds/create', [PondAdminController::class, 'create'])->name('web.admin.ponds.create');
    Route::post('/admin/ponds', [PondAdminController::class, 'store'])->name('web.admin.ponds.store');
    Route::get('/admin/ponds/{pond}/edit', [PondAdminController::class, 'edit'])->name('web.admin.ponds.edit');
    Route::put('/admin/ponds/{pond}', [PondAdminController::class, 'update'])->name('web.admin.ponds.update');
    Route::patch('/admin/ponds/{pond}/status', [PondAdminController::class, 'updateStatus'])->name('web.admin.ponds.status');
    Route::delete('/admin/ponds/{pond}', [PondAdminController::class, 'destroy'])->name('web.admin.ponds.destroy');

    // Ambang Batas Global
    Route::get('/admin/thresholds', [ThresholdAdminController::class, 'index'])->name('web.admin.thresholds');
    Route::patch('/admin/thresholds/{parameter}', [ThresholdAdminController::class, 'update'])->name('web.admin.thresholds.update');

    // Manajemen Perangkat
    Route::get('/admin/devices', [DeviceAdminController::class, 'index'])->name('web.admin.devices');
    Route::get('/admin/devices/create', [DeviceAdminController::class, 'create'])->name('web.admin.devices.create');
    Route::post('/admin/devices', [DeviceAdminController::class, 'store'])->name('web.admin.devices.store');
    Route::get('/admin/devices/{device}/edit', [DeviceAdminController::class, 'edit'])->name('web.admin.devices.edit');
    Route::put('/admin/devices/{device}', [DeviceAdminController::class, 'update'])->name('web.admin.devices.update');
    Route::patch('/admin/devices/{device}/status', [DeviceAdminController::class, 'updateStatus'])->name('web.admin.devices.status');
    Route::post('/admin/devices/{device}/rotate-key', [DeviceAdminController::class, 'rotateKey'])->name('web.admin.devices.rotate');
    Route::delete('/admin/devices/{device}', [DeviceAdminController::class, 'destroy'])->name('web.admin.devices.destroy');

    // Manajemen Pengguna
    Route::get('/admin/users', [UserAdminController::class, 'index'])->name('web.admin.users');
    Route::get('/admin/users/create', [UserAdminController::class, 'create'])->name('web.admin.users.create');
    Route::post('/admin/users', [UserAdminController::class, 'store'])->name('web.admin.users.store');
    Route::get('/admin/users/{user}/edit', [UserAdminController::class, 'edit'])->name('web.admin.users.edit');
    Route::put('/admin/users/{user}', [UserAdminController::class, 'update'])->name('web.admin.users.update');
    Route::patch('/admin/users/{user}/status', [UserAdminController::class, 'updateStatus'])->name('web.admin.users.status');
    Route::patch('/admin/users/{user}/password', [UserAdminController::class, 'resetPassword'])->name('web.admin.users.password');
    Route::delete('/admin/users/{user}', [UserAdminController::class, 'destroy'])->name('web.admin.users.destroy');
});
