<?php

use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InstitutionController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UiKitController;
use Illuminate\Support\Facades\Route;

/*
| Super Admin routes. Group middleware (bootstrap/app.php):
| web, auth, active, password.fresh, platform.
*/

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/ui-kit', UiKitController::class)->name('ui-kit');

Route::middleware('permission:platform.applications.manage')->group(function () {
    Route::get('/applications', [ApplicationController::class, 'index'])->name('applications.index');
    Route::get('/applications/{application}', [ApplicationController::class, 'show'])->name('applications.show');
    Route::post('/applications/{application}/approve', [ApplicationController::class, 'approve'])->name('applications.approve');
    Route::post('/applications/{application}/reject', [ApplicationController::class, 'reject'])->name('applications.reject');
});

Route::middleware('permission:platform.institutions.manage')->group(function () {
    Route::get('/institutions', [InstitutionController::class, 'index'])->name('institutions.index');
    Route::get('/institutions/{institution}', [InstitutionController::class, 'show'])->name('institutions.show');
    Route::put('/institutions/{institution}', [InstitutionController::class, 'update'])->name('institutions.update');
    Route::post('/institutions/{institution}/suspend', [InstitutionController::class, 'suspend'])->name('institutions.suspend');
    Route::post('/institutions/{institution}/reactivate', [InstitutionController::class, 'reactivate'])->name('institutions.reactivate');
    Route::post('/institutions/{institution}/extend', [InstitutionController::class, 'extend'])->name('institutions.extend');
    Route::post('/institutions/{institution}/plan', [InstitutionController::class, 'changePlan'])->name('institutions.plan');
    Route::post('/institutions/{institution}/branches', [InstitutionController::class, 'storeBranch'])->name('institutions.branches.store');
    Route::post('/institutions/{institution}/owner-link', [InstitutionController::class, 'ownerLink'])->name('institutions.owner-link');
    Route::post('/institutions/{institution}/impersonate', [InstitutionController::class, 'impersonate'])
        ->middleware('permission:platform.impersonate')->name('institutions.impersonate');
});

Route::middleware('permission:platform.plans.manage')->group(function () {
    Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
    Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
});

Route::middleware('permission:platform.payments.manage')->group(function () {
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{payment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
    Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
});

Route::middleware('permission:platform.quotations.manage')->group(function () {
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
});

Route::middleware('permission:platform.settings.edit')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/test-mail', [SettingsController::class, 'testMail'])->middleware('throttle:3,1')->name('settings.test-mail');
});
