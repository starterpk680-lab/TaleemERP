<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\ForcedPasswordChangeController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\WelcomeController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\DownloadController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\QuotationController;
use App\Http\Controllers\Public\RegistrationController;
use App\Http\Controllers\Public\UnsubscribeController;
use App\Modules\Cms\IndexNow;
use App\Modules\Platform\Services\AppReleases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('sitemap');
// Opened when a normal phone camera scans the "Connect a phone" QR. Shows help only; the code is used by the app.
Route::get('/sms-pair', fn (Request $r) => response()->view('sms-pair', [
    'code' => preg_match('/^\d{8}$/', (string) $r->query('c')) ? $r->query('c') : null,
    'appUrl' => app(AppReleases::class)->latest('sms') ? url('/download') : config('taleem.sms_app_url'),
])->header('X-Robots-Tag', 'noindex'))->middleware('throttle:30,1')->name('sms-pair');
Route::get('/robots.txt', [PageController::class, 'robots'])->name('robots');
Route::get('/llms.txt', [PageController::class, 'llms'])->name('llms');
// Marketing emails: unsubscribe page, and Gmail's one-click unsubscribe (POST, no session).
Route::get('/unsubscribe/{token}', [UnsubscribeController::class, 'show'])->middleware('throttle:30,1')->name('marketing.unsubscribe');
Route::post('/unsubscribe/{token}', [UnsubscribeController::class, 'store'])->middleware('throttle:30,1')->name('marketing.unsubscribe.store');
// IndexNow ownership check: search engines read the (public) key here.
Route::get('/indexnow-key.txt', fn (IndexNow $i) => response($i->key(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('indexnow.key');
Route::get('/health/{token}', HealthController::class)->where('token', '[A-Za-z0-9_-]{16,128}')->middleware('throttle:30,1')->name('health');
Route::get('/media/{uuid}', [MediaController::class, 'show'])->where('uuid', '[0-9a-z]{26}')->name('media.show');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:public-forms')->name('contact.store');

Route::get('/media/institutions/{institution}/logo', [BrandingController::class, 'institutionLogo'])
    ->where('institution', '[a-z0-9-]+')
    ->name('branding.institution-logo');

// Public forms (Phase 2)
Route::get('/register', [RegistrationController::class, 'create'])->name('register');
Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:public-forms')->name('register.store');
Route::get('/register/done', [RegistrationController::class, 'done'])->name('register.done');
Route::get('/download', [DownloadController::class, 'page'])->name('download');
Route::get('/register/status', [RegistrationController::class, 'status'])->name('register.status');
Route::post('/register/status', [RegistrationController::class, 'lookup'])->middleware('throttle:10,1')->name('register.status.lookup');
Route::get('/register/slug-check', [RegistrationController::class, 'slugCheck'])->middleware('throttle:60,1')->name('register.slug-check');
Route::get('/request-quote', [QuotationController::class, 'create'])->name('quote');
Route::post('/request-quote', [QuotationController::class, 'store'])->middleware('throttle:public-forms')->name('quote.store');
Route::get('/request-quote/done', [QuotationController::class, 'done'])->name('quote.done');

Route::middleware('guest')->group(function () {
    Route::get('/welcome/{token}', [WelcomeController::class, 'show'])->name('welcome.show');
    Route::post('/welcome', [WelcomeController::class, 'store'])->middleware('throttle:public-forms')->name('welcome.store');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    // The password was right in several schools: "Which school?"
    Route::get('/login/school', [LoginController::class, 'chooseSchool'])->name('login.school');
    Route::post('/login/school', [LoginController::class, 'storeSchool'])->middleware('throttle:20,1')->name('login.school.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-email')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:public-forms')->name('password.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::post('/impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');

    Route::get('/password/change', [ForcedPasswordChangeController::class, 'show'])->name('password.change');
    Route::put('/password/change', [ForcedPasswordChangeController::class, 'update'])->name('password.change.update');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');

    Route::middleware(['password.fresh', 'verified.required'])->group(function () {
        Route::get('/dashboard', [HomeController::class, 'dashboard'])->name('dashboard');

        Route::get('/account', [AccountController::class, 'show'])->name('account');
        Route::put('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
        Route::put('/account/preferences', [AccountController::class, 'updatePreferences'])->middleware('throttle:30,1')->name('account.preferences');
        Route::put('/account/password', [AccountController::class, 'updatePassword'])
            ->middleware('throttle:6,1')->name('account.password');
        Route::delete('/account/devices/{device}', [AccountController::class, 'destroyDevice'])->whereNumber('device')->middleware('throttle:20,1')->name('account.devices.destroy');
        Route::post('/account/logout-other-devices', [AccountController::class, 'logoutOtherDevices'])
            ->middleware('throttle:6,1')->name('account.logout-others');

        Route::get('/files/{uuid}', [FileController::class, 'show'])->name('files.show');
    });
});

/*
| CMS pages (/features, /pricing, /privacy, …). Registered last so every
| application route above takes priority. Reserved words are never pages.
*/
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '(?!(?:admin|app|api|login|logout|register|account|files|media|welcome|password|email|dashboard|request-quote|impersonation|build|storage|up|warm|download|downloads)$)[a-z0-9][a-z0-9-]{0,78}')
    ->name('page');
