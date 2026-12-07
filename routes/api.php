<?php

use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\QcoApiController;
use App\Http\Controllers\WhatsappController;
use Illuminate\Support\Facades\Route;

// Webhook dari server.js WA Gateway
Route::post('/wa/save-group', [WhatsappController::class, 'saveGroupWebhook']);

// Auth Flutter (Sanctum Bearer Token)
Route::post('/login', [AuthApiController::class, 'login']);

// Read-only Dashboard QCO (mendukung guest maupun Bearer token untuk filter department)
Route::get('/qco', [QcoApiController::class, 'index']);
Route::get('/qco/{id}', [QcoApiController::class, 'show'])->whereNumber('id');

// Endpoint terproteksi Bearer Token (auth:sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthApiController::class, 'me']);
    Route::post('/logout', [AuthApiController::class, 'logout']);

    // Halaman & aksi QCO Form
    Route::get('/qco-form', [QcoApiController::class, 'form']);
    Route::post('/qco', [QcoApiController::class, 'store']);
    Route::post('/qco/{id}/preparations', [QcoApiController::class, 'storePreparation'])->whereNumber('id');
    Route::delete('/qco/{id}/preparations/{idList}', [QcoApiController::class, 'destroyPreparation'])
        ->whereNumber(['id', 'idList']);

    // Aksi QCO Dashboard
    Route::post('/qco/{id}/actual-co', [QcoApiController::class, 'updateActualCo'])->whereNumber('id');
    Route::post('/qco/{id}/cancel', [QcoApiController::class, 'cancelQco'])->whereNumber('id');
    Route::post('/qco/{id}/restore-status', [QcoApiController::class, 'restoreStatus'])->whereNumber('id');
    Route::post('/qco/{id}/reschedule', [QcoApiController::class, 'reschedule'])->whereNumber('id');
    Route::post('/qco-preparation/{id}/validation', [QcoApiController::class, 'updateValidation'])->whereNumber('id');

    // Akses file lampiran preparation
    Route::get('/qco/preparation-file/{id}/view', [QcoApiController::class, 'viewPreparationFile'])->whereNumber('id');
    Route::get('/qco/preparation-file/{id}/download', [QcoApiController::class, 'downloadPreparationFile'])->whereNumber('id');

    // FCM Token & Riwayat Notifikasi Android Flutter
    Route::post('/fcm-token', [NotificationApiController::class, 'registerToken']);
    Route::delete('/fcm-token', [NotificationApiController::class, 'removeToken']);
    Route::get('/notifications', [NotificationApiController::class, 'index']);
    Route::post('/notifications/read-all', [NotificationApiController::class, 'markAllAsRead']);
    Route::post('/notifications/{id}/read', [NotificationApiController::class, 'markAsRead'])->whereNumber('id');
    Route::post('/notifications/test', [NotificationApiController::class, 'sendTest']);
});
