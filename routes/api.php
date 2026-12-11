<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PortalController;
use App\Http\Controllers\Api\V1\SchoolController;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\FileController;
use Illuminate\Support\Facades\Route;

/*
| TaleemERP mobile API, version 1 (prefix /api/v1).
| Token sign-in (Laravel Sanctum). The school always comes from the token's
| user (ApiTenant), never from the request. Permission names are the same as
| the website's.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // Public
    Route::get('/schools', [SchoolController::class, 'search'])->middleware('throttle:30,1')->name('schools.search');
    Route::get('/schools/{slug}', [SchoolController::class, 'show'])->where('slug', '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]')->middleware('throttle:30,1')->name('schools.show');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('auth.login');

    // Signed in
    Route::middleware(['auth:sanctum', 'api.tenant', 'throttle:mobile'])->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::put('/me/preferences', [MeController::class, 'preferences'])->middleware('throttle:30,1')->name('me.preferences');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1')->name('auth.password');
        Route::get('/devices', [DeviceController::class, 'index'])->name('devices');
        Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('devices.destroy');
        Route::put('/devices/current/push-token', [DeviceController::class, 'pushToken'])->middleware('throttle:20,1')->name('devices.push-token');
        Route::delete('/devices/current/push-token', [DeviceController::class, 'forgetPushToken'])->name('devices.push-token.forget');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
        Route::get('/files/{uuid}', [FileController::class, 'show'])->name('files.show');

        // Everything that reads or changes school data also passes the subscription gate.
        Route::middleware('api.subscription')->group(function () {
            // Parent / student app: own children only (404 for anyone else's).
            Route::middleware(['module:portal', 'permission:portal.access'])->prefix('portal')->name('portal.')->group(function () {
                Route::get('/notices', [PortalController::class, 'notices'])->name('notices');
                Route::prefix('children/{child}')->whereNumber('child')->group(function () {
                    Route::get('/summary', [PortalController::class, 'summary'])->name('summary');
                    Route::get('/diary', [PortalController::class, 'diary'])->name('diary');
                    Route::get('/homework', [PortalController::class, 'homework'])->name('homework');
                    Route::get('/homework/{homework}/submission', [SubmissionController::class, 'show'])->whereNumber('homework')->name('submission.show');
                    Route::post('/homework/{homework}/submission', [SubmissionController::class, 'store'])->whereNumber('homework')->middleware(['api.idempotent', 'throttle:20,1'])->name('submission.store');
                    Route::get('/attendance', [PortalController::class, 'attendance'])->name('attendance');
                    Route::get('/results', [PortalController::class, 'results'])->name('results');
                    Route::get('/fees', [PortalController::class, 'fees'])->name('fees');
                    Route::get('/timetable', [PortalController::class, 'timetable'])->name('timetable');
                });
            });
        });
    });
});
