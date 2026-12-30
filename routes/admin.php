<?php

use App\Http\Controllers\Admin\AppearanceController;
use App\Http\Controllers\Admin\ApplicationController;
use App\Http\Controllers\Admin\Cms\FaqController as CmsFaqController;
use App\Http\Controllers\Admin\Cms\MediaController as CmsMediaController;
use App\Http\Controllers\Admin\Cms\MenuController as CmsMenuController;
use App\Http\Controllers\Admin\Cms\MessageController as CmsMessageController;
use App\Http\Controllers\Admin\Cms\PageController as CmsPageController;
use App\Http\Controllers\Admin\Cms\SectionController as CmsSectionController;
use App\Http\Controllers\Admin\Cms\TestimonialController as CmsTestimonialController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmailTemplateController;
use App\Http\Controllers\Admin\InstitutionController;
use App\Http\Controllers\Admin\MarketingController;
use App\Http\Controllers\Admin\MarketingPhoneController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlanController;
use App\Http\Controllers\Admin\QuestionBankController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\SchoolArchiveController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SystemController;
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

// Close / reopen / delete / erase schools, and school backup files with restore.
Route::middleware('permission:platform.institutions.delete')->group(function () {
    Route::post('/institutions/{institution}/close', [SchoolArchiveController::class, 'close'])->middleware('throttle:10,1')->name('institutions.close');
    Route::post('/institutions/{institution}/reopen', [SchoolArchiveController::class, 'reopen'])->name('institutions.reopen');
    Route::post('/institutions/{institution}/delete', [SchoolArchiveController::class, 'destroy'])->middleware('throttle:5,1')->name('institutions.delete');
    Route::post('/institutions/{institution}/backup', [SchoolArchiveController::class, 'backup'])->middleware('throttle:5,1')->name('institutions.backup');
    Route::get('/school-backups', [SchoolArchiveController::class, 'index'])->name('school-backups.index');
    Route::post('/school-backups/upload', [SchoolArchiveController::class, 'upload'])->middleware('throttle:5,1')->name('school-backups.upload');
    Route::get('/school-backups/{archive}/download', [SchoolArchiveController::class, 'download'])->whereNumber('archive')->name('school-backups.download');
    Route::get('/school-backups/{archive}/status', [SchoolArchiveController::class, 'status'])->whereNumber('archive')->name('school-backups.status');
    Route::post('/school-backups/{archive}/check', [SchoolArchiveController::class, 'check'])->whereNumber('archive')->name('school-backups.check');
    Route::post('/school-backups/{archive}/restore', [SchoolArchiveController::class, 'restore'])->middleware('throttle:5,1')->whereNumber('archive')->name('school-backups.restore');
    Route::delete('/school-backups/{archive}', [SchoolArchiveController::class, 'remove'])->whereNumber('archive')->name('school-backups.destroy');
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

Route::middleware('permission:platform.marketing.manage')->prefix('marketing')->name('marketing.')->group(function () {
    Route::get('/', [MarketingController::class, 'index'])->name('index');
    Route::post('/prospects', [MarketingController::class, 'store'])->name('store');
    Route::post('/prospects/import', [MarketingController::class, 'import'])->middleware('throttle:10,1')->name('import');
    Route::get('/prospects/{prospect}', [MarketingController::class, 'show'])->name('show');
    Route::put('/prospects/{prospect}', [MarketingController::class, 'update'])->name('update');
    Route::delete('/prospects/{prospect}', [MarketingController::class, 'destroy'])->name('destroy');
    Route::post('/prospects/{prospect}/reply', [MarketingController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
    Route::post('/prospects/{prospect}/sms', [MarketingController::class, 'text'])->middleware('throttle:20,1')->name('sms');
    Route::post('/prospects/{prospect}/opened', [MarketingController::class, 'opened'])->middleware('throttle:30,1')->name('opened');
    Route::put('/prospects/{prospect}/whatsapp', [MarketingController::class, 'whatsapp'])->name('whatsapp');
    Route::post('/send', [MarketingController::class, 'send'])->middleware('throttle:20,1')->name('send');
    Route::post('/messages/{message}/cancel', [MarketingController::class, 'cancel'])->name('cancel');
    Route::post('/templates', [MarketingController::class, 'saveTemplate'])->name('templates.store');
    Route::put('/templates/{template}', [MarketingController::class, 'saveTemplate'])->name('templates.update');
    Route::delete('/templates/{template}', [MarketingController::class, 'deleteTemplate'])->name('templates.destroy');
    Route::put('/settings', [MarketingController::class, 'saveSettings'])->name('settings');
    Route::post('/phone/pair', [MarketingPhoneController::class, 'pair'])->middleware('throttle:10,1')->name('phone.pair');
    Route::post('/phone/test', [MarketingPhoneController::class, 'test'])->middleware('throttle:5,1')->name('phone.test');
    Route::put('/phone/{phone}', [MarketingPhoneController::class, 'update'])->whereNumber('phone')->name('phone.update');
    Route::delete('/phone/{phone}', [MarketingPhoneController::class, 'destroy'])->whereNumber('phone')->name('phone.destroy');
    Route::post('/inbox/check', [MarketingController::class, 'checkInbox'])->middleware('throttle:6,1')->name('inbox');
});

Route::middleware('permission:platform.quotations.manage')->group(function () {
    Route::get('/quotations', [QuotationController::class, 'index'])->name('quotations.index');
    Route::put('/quotations/{quotation}', [QuotationController::class, 'update'])->name('quotations.update');
});

Route::middleware('permission:platform.question_bank.manage')->prefix('question-bank')->name('question-bank.')->group(function () {
    Route::get('/', [QuestionBankController::class, 'index'])->name('index');
    Route::get('/reports', [QuestionBankController::class, 'reports'])->name('reports');
    Route::get('/chapters', [QuestionBankController::class, 'chapters'])->name('chapters');
    Route::post('/check', [QuestionBankController::class, 'check'])->middleware('throttle:120,1')->name('check');
    Route::post('/', [QuestionBankController::class, 'store'])->name('store');
    Route::put('/{question}', [QuestionBankController::class, 'update'])->whereNumber('question')->name('update');
    Route::delete('/{question}', [QuestionBankController::class, 'destroy'])->whereNumber('question')->name('destroy');
    Route::post('/requests/{question}', [QuestionBankController::class, 'decide'])->whereNumber('question')->name('decide');
    Route::post('/subjects', [QuestionBankController::class, 'storeSubject'])->name('subjects.store');
    Route::get('/import', [QuestionBankController::class, 'importForm'])->name('import');
    Route::get('/import/template', [QuestionBankController::class, 'importTemplate'])->name('import.template');
    Route::post('/import/preview', [QuestionBankController::class, 'importPreview'])->middleware('throttle:30,1')->name('import.preview');
    Route::post('/import', [QuestionBankController::class, 'importStore'])->middleware('throttle:10,1')->name('import.store');
    Route::post('/chapters', [QuestionBankController::class, 'storeChapter'])->name('chapters.store');
    Route::put('/chapters/{chapter}', [QuestionBankController::class, 'updateChapter'])->whereNumber('chapter')->name('chapters.update');
    Route::delete('/chapters/{chapter}', [QuestionBankController::class, 'destroyChapter'])->whereNumber('chapter')->name('chapters.destroy');
    Route::post('/topics', [QuestionBankController::class, 'storeTopic'])->name('topics.store');
    Route::delete('/topics/{topic}', [QuestionBankController::class, 'destroyTopic'])->whereNumber('topic')->name('topics.destroy');
});

Route::middleware('permission:platform.settings.edit')->group(function () {
    Route::get('/emails', [EmailTemplateController::class, 'index'])->name('emails');
    Route::put('/emails/{key}', [EmailTemplateController::class, 'toggle'])->where('key', '[a-z_]+')->name('emails.toggle');
    Route::get('/emails/{key}/preview', [EmailTemplateController::class, 'preview'])->where('key', '[a-z_]+')->name('emails.preview');
    Route::post('/emails/{key}/test', [EmailTemplateController::class, 'test'])->where('key', '[a-z_]+')->middleware('throttle:6,1')->name('emails.test');
});

Route::middleware('permission:platform.settings.edit')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/indexnow', [SettingsController::class, 'indexNow'])->middleware('throttle:5,10')->name('settings.indexnow');
    Route::post('/settings/test-mail', [SettingsController::class, 'testMail'])->middleware('throttle:3,1')->name('settings.test-mail');
});

Route::middleware('permission:platform.settings.edit')->group(function () {
    Route::get('/system', [SystemController::class, 'index'])->name('system');
    Route::post('/system/backup', [SystemController::class, 'backup'])->middleware('throttle:3,10')->name('system.backup');
    Route::put('/system/offsite', [SystemController::class, 'saveOffsite'])->name('system.offsite');
    Route::post('/system/offsite/send', [SystemController::class, 'sendOffsite'])->middleware('throttle:3,10')->name('system.offsite.send');
    Route::delete('/system/offsite', [SystemController::class, 'disableOffsite'])->name('system.offsite.disable');
    Route::get('/security', [SecurityController::class, 'index'])->name('security');
    Route::post('/security/{user}/reset-link', [SecurityController::class, 'sendResetLink'])->middleware('throttle:10,1')->name('security.reset-link');
    Route::post('/security/{user}/unlock', [SecurityController::class, 'unlock'])->name('security.unlock');
    Route::get('/system/backups/{file}', [SystemController::class, 'download'])->where('file', '[A-Za-z0-9_.-]+')->name('system.backups.download');
});

Route::middleware('permission:platform.cms.manage')->prefix('website')->name('cms.')->group(function () {
    Route::get('/pages', [CmsPageController::class, 'index'])->name('pages.index');
    Route::post('/pages', [CmsPageController::class, 'store'])->name('pages.store');
    Route::get('/pages/{page}', [CmsPageController::class, 'edit'])->name('pages.edit');
    Route::put('/pages/{page}', [CmsPageController::class, 'update'])->name('pages.update');
    Route::delete('/pages/{page}', [CmsPageController::class, 'destroy'])->name('pages.destroy');

    Route::post('/pages/{page}/sections', [CmsSectionController::class, 'store'])->name('sections.store');
    Route::put('/pages/{page}/sections/order', [CmsSectionController::class, 'reorder'])->name('sections.reorder');
    Route::put('/sections/{section}', [CmsSectionController::class, 'update'])->name('sections.update');
    Route::post('/sections/{section}/toggle', [CmsSectionController::class, 'toggle'])->name('sections.toggle');
    Route::post('/sections/{section}/duplicate', [CmsSectionController::class, 'duplicate'])->name('sections.duplicate');
    Route::delete('/sections/{section}', [CmsSectionController::class, 'destroy'])->name('sections.destroy');

    Route::post('/media', [CmsMediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');

    Route::get('/testimonials', [CmsTestimonialController::class, 'index'])->name('testimonials.index');
    Route::post('/testimonials', [CmsTestimonialController::class, 'store'])->name('testimonials.store');
    Route::put('/testimonials/{testimonial}', [CmsTestimonialController::class, 'update'])->name('testimonials.update');
    Route::delete('/testimonials/{testimonial}', [CmsTestimonialController::class, 'destroy'])->name('testimonials.destroy');

    Route::get('/faqs', [CmsFaqController::class, 'index'])->name('faqs.index');
    Route::post('/faqs', [CmsFaqController::class, 'store'])->name('faqs.store');
    Route::put('/faqs/order', [CmsFaqController::class, 'reorder'])->name('faqs.reorder');
    Route::put('/faqs/{faq}', [CmsFaqController::class, 'update'])->name('faqs.update');
    Route::delete('/faqs/{faq}', [CmsFaqController::class, 'destroy'])->name('faqs.destroy');

    Route::get('/menus', [CmsMenuController::class, 'index'])->name('menus.index');
    Route::post('/menus', [CmsMenuController::class, 'store'])->name('menus.store');
    Route::put('/menus/order', [CmsMenuController::class, 'reorder'])->name('menus.reorder');
    Route::put('/menus/{menuItem}', [CmsMenuController::class, 'update'])->name('menus.update');
    Route::delete('/menus/{menuItem}', [CmsMenuController::class, 'destroy'])->name('menus.destroy');

    Route::get('/messages', [CmsMessageController::class, 'index'])->name('messages.index');
    Route::put('/messages/{message}', [CmsMessageController::class, 'update'])->name('messages.update');
});

Route::middleware('permission:platform.appearance.edit')->prefix('appearance')->name('appearance.')->group(function () {
    Route::get('/', [AppearanceController::class, 'show'])->name('show');
    Route::get('/frame', [AppearanceController::class, 'frame'])->name('frame');
    Route::post('/css', [AppearanceController::class, 'css'])->middleware('throttle:240,1')->name('css');
    Route::put('/', [AppearanceController::class, 'update'])->name('update');
    Route::post('/preview', [AppearanceController::class, 'preview'])->name('preview');
    Route::delete('/preview', [AppearanceController::class, 'stopPreview'])->name('preview.stop');
    Route::post('/reset', [AppearanceController::class, 'reset'])->name('reset');
    Route::post('/versions/{version}/restore', [AppearanceController::class, 'restore'])->name('restore');
    Route::post('/branding/{kind}', [AppearanceController::class, 'uploadBrand'])->name('branding.upload');
    Route::delete('/branding/{kind}', [AppearanceController::class, 'removeBrand'])->name('branding.remove');
    Route::post('/fonts', [AppearanceController::class, 'uploadFont'])->name('fonts.store');
    Route::delete('/fonts/{key}', [AppearanceController::class, 'removeFont'])->name('fonts.destroy');
});
