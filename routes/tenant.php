<?php

use App\Http\Controllers\Auth\TenantLoginController;
use App\Http\Controllers\Tenant\BranchSwitchController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\PortalController;
use Illuminate\Support\Facades\Route;

/*
| Institution routes: /app/{institution}/...
| The `tenant` middleware resolves the institution and verifies that the
| signed-in user belongs to it (404 otherwise).
*/

Route::middleware('tenant')->group(function () {
    Route::get('/login', [TenantLoginController::class, 'create'])->name('login');
    Route::post('/login', [TenantLoginController::class, 'store'])->name('login.store');

    Route::middleware(['auth', 'active', 'password.fresh', 'verified.required', 'subscription', 'branch'])->group(function () {
        Route::get('/', fn () => redirect(auth()->user()->homeUrl()))->name('home');

        Route::get('/dashboard', DashboardController::class)
            ->middleware('permission:dashboard.view')->name('dashboard');

        Route::get('/portal', PortalController::class)
            ->middleware(['module:portal', 'permission:portal.access'])->name('portal');

        Route::post('/branch', BranchSwitchController::class)
            ->middleware('permission:branches.view|dashboard.view')->name('branch.switch');
    });
});
