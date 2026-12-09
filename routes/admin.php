<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UiKitController;
use Illuminate\Support\Facades\Route;

/*
| Super Admin routes. Group middleware (bootstrap/app.php):
| web, auth, active, password.fresh, platform.
*/

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/ui-kit', UiKitController::class)->name('ui-kit');
