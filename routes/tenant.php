<?php

use App\Http\Controllers\Auth\TenantLoginController;
use App\Http\Controllers\Tenant\Academics\ClassController;
use App\Http\Controllers\Tenant\Academics\ClassSubjectController;
use App\Http\Controllers\Tenant\Academics\PeriodController;
use App\Http\Controllers\Tenant\Academics\SectionController;
use App\Http\Controllers\Tenant\Academics\SessionController;
use App\Http\Controllers\Tenant\Academics\SubjectController;
use App\Http\Controllers\Tenant\Academics\TimetableController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\BranchSwitchController;
use App\Http\Controllers\Tenant\BrandingController as TenantBrandingController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\PortalController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SettingsController;
use App\Http\Controllers\Tenant\UserController;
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

        // Billing stays reachable in grace / locked / suspended states (see SubscriptionGate).
        Route::get('/billing', [BillingController::class, 'show'])->middleware('permission:billing.view')->name('billing');
        Route::post('/billing/payments', [BillingController::class, 'storePayment'])
            ->middleware(['permission:billing.pay', 'throttle:10,1'])->name('billing.payments.store');

        Route::get('/settings/branding', [TenantBrandingController::class, 'show'])->middleware('permission:settings.view|settings.edit')->name('branding');
        Route::post('/settings/branding', [TenantBrandingController::class, 'update'])->middleware('permission:settings.edit')->name('branding.update');
        Route::delete('/settings/branding', [TenantBrandingController::class, 'destroy'])->middleware('permission:settings.edit')->name('branding.destroy');
        // ---- Phase 4: institution setup, academics, staff, users
        Route::get('/settings', [SettingsController::class, 'show'])->middleware('permission:settings.view|settings.edit')->name('settings');
        Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->middleware('permission:settings.edit')->name('settings.profile');
        Route::put('/settings/{group}', [SettingsController::class, 'updateGroup'])->middleware('permission:settings.edit')->where('group', '[a-z]+')->name('settings.group');

        Route::get('/branches', [BranchController::class, 'index'])->middleware('permission:branches.view|branches.edit')->name('branches');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware('permission:branches.edit')->name('branches.update');

        Route::prefix('academics')->name('academics.')->group(function () {
            Route::get('/sessions', [SessionController::class, 'index'])->middleware('permission:sessions.view')->name('sessions');
            Route::post('/sessions', [SessionController::class, 'store'])->middleware('permission:sessions.create')->name('sessions.store');
            Route::put('/sessions/{session}', [SessionController::class, 'update'])->middleware('permission:sessions.edit')->name('sessions.update');
            Route::post('/sessions/{session}/current', [SessionController::class, 'makeCurrent'])->middleware('permission:sessions.edit')->name('sessions.current');
            Route::delete('/sessions/{session}', [SessionController::class, 'destroy'])->middleware('permission:sessions.delete')->name('sessions.destroy');

            Route::get('/classes', [ClassController::class, 'index'])->middleware('permission:classes.view')->name('classes');
            Route::post('/classes', [ClassController::class, 'store'])->middleware('permission:classes.create')->name('classes.store');
            Route::put('/classes/{class}', [ClassController::class, 'update'])->middleware('permission:classes.edit')->name('classes.update');
            Route::delete('/classes/{class}', [ClassController::class, 'destroy'])->middleware('permission:classes.delete')->name('classes.destroy');
            Route::post('/classes/{class}/sections', [SectionController::class, 'store'])->middleware('permission:sections.create')->name('sections.store');
            Route::put('/sections/{section}', [SectionController::class, 'update'])->middleware('permission:sections.edit')->name('sections.update');
            Route::delete('/sections/{section}', [SectionController::class, 'destroy'])->middleware('permission:sections.delete')->name('sections.destroy');

            Route::get('/subjects', [SubjectController::class, 'index'])->middleware('permission:subjects.view')->name('subjects');
            Route::post('/subjects', [SubjectController::class, 'store'])->middleware('permission:subjects.create')->name('subjects.store');
            Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->middleware('permission:subjects.edit')->name('subjects.update');
            Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->middleware('permission:subjects.delete')->name('subjects.destroy');

            Route::get('/class-subjects', [ClassSubjectController::class, 'index'])->middleware('permission:subjects.view')->name('class-subjects');
            Route::put('/class-subjects', [ClassSubjectController::class, 'sync'])->middleware('permission:subjects.edit')->name('class-subjects.sync');
            Route::post('/class-subjects/copy', [ClassSubjectController::class, 'copy'])->middleware('permission:subjects.edit')->name('class-subjects.copy');

            Route::get('/periods', [PeriodController::class, 'index'])->middleware('permission:timetable.view')->name('periods');
            Route::post('/periods', [PeriodController::class, 'store'])->middleware('permission:timetable.edit')->name('periods.store');
            Route::post('/periods/generate', [PeriodController::class, 'generate'])->middleware('permission:timetable.edit')->name('periods.generate');
            Route::put('/periods/{period}', [PeriodController::class, 'update'])->middleware('permission:timetable.edit')->name('periods.update');
            Route::delete('/periods/{period}', [PeriodController::class, 'destroy'])->middleware('permission:timetable.edit')->name('periods.destroy');

            Route::get('/timetable', [TimetableController::class, 'show'])->middleware('permission:timetable.view')->name('timetable');
            Route::get('/timetable/print', [TimetableController::class, 'print'])->middleware('permission:timetable.view')->name('timetable.print');
            Route::put('/timetable', [TimetableController::class, 'save'])->middleware('permission:timetable.edit')->name('timetable.save');
            Route::post('/timetable/clear', [TimetableController::class, 'clear'])->middleware('permission:timetable.edit')->name('timetable.clear');
        });

        Route::get('/staff', [EmployeeController::class, 'index'])->middleware('permission:employees.view')->name('staff');
        Route::post('/staff', [EmployeeController::class, 'store'])->middleware('permission:employees.create')->name('staff.store');
        Route::put('/staff/{employee}', [EmployeeController::class, 'update'])->middleware('permission:employees.edit')->name('staff.update');
        Route::delete('/staff/{employee}', [EmployeeController::class, 'destroy'])->middleware('permission:employees.delete')->name('staff.destroy');

        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->middleware('permission:users.create')->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.edit')->whereNumber('user')->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->whereNumber('user')->name('users.update');
        Route::post('/users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('permission:users.edit')->whereNumber('user')->name('users.status');
        Route::post('/users/{user}/password', [UserController::class, 'resetPassword'])->middleware(['permission:users.edit', 'throttle:10,1'])->whereNumber('user')->name('users.password');
        Route::get('/users/{user}/permissions', [UserController::class, 'permissions'])->middleware('permission:users.permissions')->whereNumber('user')->name('users.permissions');
        Route::put('/users/{user}/permissions', [UserController::class, 'updatePermissions'])->middleware('permission:users.permissions')->whereNumber('user')->name('users.permissions.update');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->whereNumber('role')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->whereNumber('role')->name('roles.destroy');

        Route::post('/branch', BranchSwitchController::class)
            ->middleware('permission:branches.view|dashboard.view')->name('branch.switch');
    });
});
