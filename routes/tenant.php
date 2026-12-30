<?php

use App\Http\Controllers\Auth\AppHandoffController;
use App\Http\Controllers\Auth\TenantLoginController;
use App\Http\Controllers\Tenant\Academics\ClassController;
use App\Http\Controllers\Tenant\Academics\ClassSubjectController;
use App\Http\Controllers\Tenant\Academics\PeriodController;
use App\Http\Controllers\Tenant\Academics\SectionController;
use App\Http\Controllers\Tenant\Academics\SessionController;
use App\Http\Controllers\Tenant\Academics\SubjectController;
use App\Http\Controllers\Tenant\Academics\TimetableController;
use App\Http\Controllers\Tenant\Accounts\ExpenseController;
use App\Http\Controllers\Tenant\Accounts\FinanceReportController;
use App\Http\Controllers\Tenant\Accounts\IncomeController;
use App\Http\Controllers\Tenant\Attendance\AttendanceController;
use App\Http\Controllers\Tenant\Attendance\AttendanceReportController;
use App\Http\Controllers\Tenant\Attendance\PeriodAttendanceController;
use App\Http\Controllers\Tenant\Attendance\StaffAttendanceController;
use App\Http\Controllers\Tenant\BillingController;
use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\BranchSwitchController;
use App\Http\Controllers\Tenant\BrandingController as TenantBrandingController;
use App\Http\Controllers\Tenant\Communication\ChatController;
use App\Http\Controllers\Tenant\Communication\MessageController;
use App\Http\Controllers\Tenant\Communication\NoticeController;
use App\Http\Controllers\Tenant\Communication\NotificationController;
use App\Http\Controllers\Tenant\Communication\SmsSettingsController;
use App\Http\Controllers\Tenant\Communication\TemplateController;
use App\Http\Controllers\Tenant\DashboardController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\Exams\ExamController;
use App\Http\Controllers\Tenant\Exams\MarksController;
use App\Http\Controllers\Tenant\Exams\PaperGeneratorController;
use App\Http\Controllers\Tenant\Exams\QuestionBankController;
use App\Http\Controllers\Tenant\Exams\QuestionPaperController;
use App\Http\Controllers\Tenant\Exams\ResultController;
use App\Http\Controllers\Tenant\Extras\CertificateController;
use App\Http\Controllers\Tenant\Extras\DiaryController;
use App\Http\Controllers\Tenant\Extras\EventController;
use App\Http\Controllers\Tenant\Extras\HomeworkController;
use App\Http\Controllers\Tenant\Extras\InventoryController;
use App\Http\Controllers\Tenant\Extras\LibraryController;
use App\Http\Controllers\Tenant\Fees\CollectionController;
use App\Http\Controllers\Tenant\Fees\FeeIncreaseController;
use App\Http\Controllers\Tenant\Fees\InvoiceController;
use App\Http\Controllers\Tenant\Fees\ScholarshipController;
use App\Http\Controllers\Tenant\Hr\LeaveController;
use App\Http\Controllers\Tenant\Hr\PayrollController;
use App\Http\Controllers\Tenant\Hr\SalaryController;
use App\Http\Controllers\Tenant\Hr\StaffProfileController;
use App\Http\Controllers\Tenant\PasswordRequestController;
use App\Http\Controllers\Tenant\Portal\PortalController;
use App\Http\Controllers\Tenant\Reports\ReportController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SettingsController;
use App\Http\Controllers\Tenant\Students\ClassLoginsController;
use App\Http\Controllers\Tenant\Students\DocumentController as StudentDocumentController;
use App\Http\Controllers\Tenant\Students\FeeProfileController;
use App\Http\Controllers\Tenant\Students\FeeStructureController;
use App\Http\Controllers\Tenant\Students\GuardianController;
use App\Http\Controllers\Tenant\Students\IdCardController;
use App\Http\Controllers\Tenant\Students\ImportExportController;
use App\Http\Controllers\Tenant\Students\PromotionController;
use App\Http\Controllers\Tenant\Students\StatusController as StudentStatusController;
use App\Http\Controllers\Tenant\Students\StudentController;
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
    // "Open on website" from the app: a one-time link signs the person in on this browser.
    Route::get('/from-app/{token}', AppHandoffController::class)
        ->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:20,1')->name('login.from-app');

    Route::middleware(['auth', 'active', 'password.fresh', 'verified.required', 'subscription', 'branch'])->group(function () {
        Route::get('/', fn () => redirect(auth()->user()->homeUrl()))->name('home');

        Route::get('/dashboard', DashboardController::class)
            ->middleware('permission:dashboard.view')->name('dashboard');

        // Student & parent portal (one child at a time, chosen from the user's own children).
        Route::middleware(['module:portal', 'permission:portal.access'])->group(function () {
            Route::get('/portal', [PortalController::class, 'home'])->name('portal');
            Route::prefix('portal')->name('portal.')->group(function () {
                Route::get('/timetable', [PortalController::class, 'timetablePage'])->name('timetable');
                Route::get('/attendance', [PortalController::class, 'attendance'])->name('attendance');
                Route::get('/homework', [PortalController::class, 'homework'])->name('homework');
                Route::post('/homework/{homework}/submission', [PortalController::class, 'submitHomework'])->whereNumber('homework')->middleware('throttle:20,1')->name('homework.submit');
                Route::get('/diary', [PortalController::class, 'diary'])->name('diary');
                Route::get('/results', [PortalController::class, 'results'])->name('results');
                Route::get('/results/{exam}/report-card', [PortalController::class, 'reportCard'])->whereNumber('exam')->middleware('throttle:30,1')->name('report-card');
                Route::get('/fees', [PortalController::class, 'fees'])->name('fees');
                Route::get('/receipts/{group}', [PortalController::class, 'receipt'])->where('group', '[A-Za-z0-9-]{1,60}')->middleware('throttle:30,1')->name('receipt');
                Route::get('/notices', [PortalController::class, 'notices'])->name('notices');
                Route::get('/chat', [ChatController::class, 'portalPage'])->middleware('chat.on')->name('chat');
                Route::get('/profile', [PortalController::class, 'profile'])->name('profile');
            });
        });

        // Parent ↔ teacher chat (website). Same JSON as the app; the service checks who may see and write.
        Route::middleware(['chat.on', 'permission:chat.use|chat.monitor|portal.access'])->prefix('chat')->name('chat.')->group(function () {
            Route::get('/', [ChatController::class, 'page'])->middleware('permission:chat.use|chat.monitor')->name('index');
            Route::get('/threads', [ChatController::class, 'threads'])->middleware('throttle:120,1')->name('threads');
            Route::get('/contacts', [ChatController::class, 'contacts'])->middleware('throttle:60,1')->name('contacts');
            Route::post('/threads', [ChatController::class, 'start'])->middleware('throttle:30,1')->name('start');
            Route::get('/threads/{thread}', [ChatController::class, 'show'])->middleware('throttle:240,1')->whereNumber('thread')->name('show');
            Route::post('/threads/{thread}/messages', [ChatController::class, 'send'])->middleware('throttle:30,1')->whereNumber('thread')->name('send');
            Route::post('/threads/{thread}/read', [ChatController::class, 'read'])->middleware('throttle:120,1')->whereNumber('thread')->name('read');
        });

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
        Route::put('/settings/admission-prefix', [SettingsController::class, 'updateAdmissionPrefix'])->middleware('permission:settings.edit')->name('settings.admission-prefix');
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
        Route::get('/staff/{employee}', [StaffProfileController::class, 'show'])->middleware('permission:employees.view')->whereNumber('employee')->name('staff.show');
        Route::post('/staff/{employee}/photo', [StaffProfileController::class, 'photo'])->middleware('permission:employees.edit')->whereNumber('employee')->name('staff.photo');
        Route::post('/staff/{employee}/documents', [StaffProfileController::class, 'storeDocument'])->middleware('permission:employees.edit')->whereNumber('employee')->name('staff.documents.store');
        Route::delete('/staff/{employee}/documents/{document}', [StaffProfileController::class, 'destroyDocument'])->middleware('permission:employees.edit')->whereNumber(['employee', 'document'])->name('staff.documents.destroy');

        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
        // Who asked for a new password (Forgot password) or is locked out.
        Route::middleware('permission:users.edit|users.reset_password')->group(function () {
            Route::get('/users/password-requests', [PasswordRequestController::class, 'index'])->name('users.password-requests');
            Route::post('/users/password-requests/{user}', [PasswordRequestController::class, 'reset'])->middleware('throttle:60,1')->whereNumber('user')->name('users.password-requests.reset');
            Route::delete('/users/password-requests/{user}', [PasswordRequestController::class, 'dismiss'])->whereNumber('user')->name('users.password-requests.dismiss');
        });
        Route::get('/users/username', [UserController::class, 'suggestUsername'])->middleware(['permission:users.create|users.edit', 'throttle:120,1'])->name('users.username');
        Route::get('/users/create', [UserController::class, 'create'])->middleware('permission:users.create')->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.edit')->whereNumber('user')->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.edit')->whereNumber('user')->name('users.update');
        Route::post('/users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('permission:users.edit')->whereNumber('user')->name('users.status');
        Route::post('/users/{user}/password', [UserController::class, 'resetPassword'])->middleware(['permission:users.edit|users.reset_password', 'throttle:10,1'])->whereNumber('user')->name('users.password');
        Route::put('/users/default-password', [UserController::class, 'defaultPassword'])->middleware(['permission:users.edit|users.reset_password', 'throttle:10,1'])->name('users.default-password');
        Route::get('/users/{user}/permissions', [UserController::class, 'permissions'])->middleware('permission:users.permissions')->whereNumber('user')->name('users.permissions');
        Route::put('/users/{user}/permissions', [UserController::class, 'updatePermissions'])->middleware('permission:users.permissions')->whereNumber('user')->name('users.permissions.update');

        Route::get('/roles', [RoleController::class, 'index'])->middleware('permission:roles.view')->name('roles');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('permission:roles.create')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('permission:roles.edit')->whereNumber('role')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('permission:roles.delete')->whereNumber('role')->name('roles.destroy');

        // ---- Phase 5: students, families (siblings share guardians), fee profiles
        Route::prefix('students')->name('students.')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->middleware('permission:students.view')->name('index');
            Route::get('/create', [StudentController::class, 'create'])->middleware('permission:students.create')->name('create');
            Route::post('/', [StudentController::class, 'store'])->middleware(['permission:students.create', 'throttle:60,1'])->name('store');
            Route::get('/family-search', [StudentController::class, 'familySearch'])->middleware('permission:students.create|students.edit')->name('family-search');
            Route::get('/next-roll', [StudentController::class, 'nextRoll'])->middleware('permission:students.create|students.edit')->name('next-roll');

            // Parent and student logins for a whole class (the page sends 10 people per call).
            Route::get('/logins', [ClassLoginsController::class, 'show'])->middleware(['module:portal', 'permission:users.create'])->name('logins');
            Route::post('/logins', [ClassLoginsController::class, 'store'])->middleware(['module:portal', 'permission:users.create', 'throttle:120,1'])->name('logins.store');

            Route::get('/import', [ImportExportController::class, 'page'])->middleware('permission:students.import')->name('import');
            Route::get('/import/template', [ImportExportController::class, 'template'])->middleware('permission:students.import')->name('import.template');
            Route::post('/import', [ImportExportController::class, 'upload'])->middleware(['permission:students.import', 'throttle:10,1'])->name('import.upload');
            Route::post('/import/confirm', [ImportExportController::class, 'confirm'])->middleware(['permission:students.import', 'throttle:10,1'])->name('import.confirm');
            Route::get('/export', [ImportExportController::class, 'export'])->middleware('permission:students.export')->name('export');
            Route::get('/id-cards', IdCardController::class)->middleware('permission:students.id_cards')->name('id-cards');

            Route::get('/promotion', [PromotionController::class, 'index'])->middleware('permission:students.promote')->name('promotion');
            Route::post('/promotion', [PromotionController::class, 'store'])->middleware('permission:students.promote')->name('promotion.store');

            Route::whereNumber('student')->group(function () {
                Route::get('/{student}', [StudentController::class, 'show'])->middleware('permission:students.view')->name('show');
                Route::get('/{student}/edit', [StudentController::class, 'edit'])->middleware('permission:students.edit')->name('edit');
                Route::put('/{student}', [StudentController::class, 'update'])->middleware('permission:students.edit')->name('update');
                Route::delete('/{student}', [StudentController::class, 'destroy'])->middleware('permission:students.delete')->name('destroy');
                Route::post('/{student}/photo', [StudentController::class, 'photo'])->middleware('permission:students.edit')->name('photo');
                Route::post('/{student}/readmit', [StudentController::class, 'readmit'])->middleware('permission:students.create|students.withdraw')->name('readmit');
                Route::post('/{student}/class', [StudentController::class, 'changeClass'])->middleware('permission:students.edit')->name('class');
                Route::post('/{student}/status', [StudentStatusController::class, 'update'])->middleware('permission:students.withdraw|students.transfer')->name('status');

                Route::post('/{student}/documents', [StudentDocumentController::class, 'store'])->middleware('permission:students.documents')->name('documents.store');
                Route::delete('/{student}/documents/{document}', [StudentDocumentController::class, 'destroy'])->middleware('permission:students.documents')->whereNumber('document')->name('documents.destroy');

                Route::put('/{student}/fees', [FeeProfileController::class, 'update'])->middleware('permission:students.fee_profile.edit')->name('fees.update');
                Route::delete('/{student}/fees/{profile}', [FeeProfileController::class, 'destroy'])->middleware('permission:students.fee_profile.edit')->whereNumber('profile')->name('fees.destroy');

                Route::post('/{student}/family/link', [GuardianController::class, 'link'])->middleware('permission:students.edit')->name('family.link');
                Route::put('/{student}/guardians/{guardian}', [GuardianController::class, 'update'])->middleware('permission:students.edit')->whereNumber('guardian')->name('guardians.update');
                Route::post('/{student}/guardians/{guardian}/primary', [GuardianController::class, 'primary'])->middleware('permission:students.edit')->whereNumber('guardian')->name('guardians.primary');
                Route::delete('/{student}/guardians/{guardian}', [GuardianController::class, 'unlink'])->middleware('permission:students.edit')->whereNumber('guardian')->name('guardians.unlink');
                Route::post('/{student}/guardians/{guardian}/login', [GuardianController::class, 'createParentLogin'])->middleware(['module:portal', 'permission:users.create', 'throttle:10,1'])->whereNumber('guardian')->name('guardians.login');
                Route::post('/{student}/login', [GuardianController::class, 'createStudentLogin'])->middleware(['module:portal', 'permission:users.create', 'throttle:10,1'])->name('login');
                Route::post('/{student}/login/reset', [GuardianController::class, 'resetStudentLogin'])->middleware(['module:portal', 'permission:users.edit|users.reset_password', 'throttle:10,1'])->name('login.reset');
                Route::post('/{student}/guardians/{guardian}/login/reset', [GuardianController::class, 'resetParentLogin'])->middleware(['module:portal', 'permission:users.edit|users.reset_password', 'throttle:10,1'])->whereNumber('guardian')->name('guardians.login.reset');
            });
        });

        Route::get('/fees/structure', [FeeStructureController::class, 'index'])->middleware(['module:fees', 'permission:fees.view|fees.structure.edit'])->name('fees.structure');
        Route::post('/fees/heads', [FeeStructureController::class, 'storeHead'])->middleware(['module:fees', 'permission:fees.structure.edit'])->name('fees.heads.store');
        Route::put('/fees/heads/{head}', [FeeStructureController::class, 'updateHead'])->middleware(['module:fees', 'permission:fees.structure.edit'])->whereNumber('head')->name('fees.heads.update');
        Route::delete('/fees/heads/{head}', [FeeStructureController::class, 'destroyHead'])->middleware(['module:fees', 'permission:fees.structure.edit'])->whereNumber('head')->name('fees.heads.destroy');
        Route::put('/fees/class-defaults', [FeeStructureController::class, 'saveDefaults'])->middleware(['module:fees', 'permission:fees.structure.edit'])->name('fees.defaults');
        Route::get('/fees/increase', [FeeIncreaseController::class, 'index'])->middleware(['module:fees', 'permission:fees.structure.edit'])->name('fees.increase');
        Route::post('/fees/increase/preview', [FeeIncreaseController::class, 'preview'])->middleware(['module:fees', 'permission:fees.structure.edit', 'throttle:60,1'])->name('fees.increase.preview');
        Route::post('/fees/increase', [FeeIncreaseController::class, 'apply'])->middleware(['module:fees', 'permission:fees.structure.edit', 'throttle:10,1'])->name('fees.increase.apply');

        // ---- Phase 6: attendance
        Route::prefix('attendance')->name('attendance.')->middleware('module:attendance')->group(function () {
            Route::get('/', [AttendanceController::class, 'index'])->middleware('permission:attendance.view|attendance.mark|attendance.mark_all')->name('index');
            Route::get('/sections/{section}', [AttendanceController::class, 'take'])->middleware('permission:attendance.mark|attendance.mark_all|attendance.reports')->whereNumber('section')->name('take');
            Route::post('/sections/{section}', [AttendanceController::class, 'store'])->middleware(['permission:attendance.mark|attendance.mark_all', 'throttle:60,1'])->whereNumber('section')->name('store');
            Route::get('/periods', [PeriodAttendanceController::class, 'index'])->middleware('permission:attendance.mark|attendance.mark_all|attendance.reports')->name('periods.index');
            Route::get('/periods/{section}/{period}', [PeriodAttendanceController::class, 'take'])->middleware('permission:attendance.mark|attendance.mark_all|attendance.reports')->whereNumber(['section', 'period'])->name('periods.take');
            Route::post('/periods/{section}/{period}', [PeriodAttendanceController::class, 'store'])->middleware(['permission:attendance.mark|attendance.mark_all', 'throttle:60,1'])->whereNumber(['section', 'period'])->name('periods.store');
            Route::get('/staff', [StaffAttendanceController::class, 'index'])->middleware('permission:staff_attendance.view|staff_attendance.mark')->name('staff');
            Route::post('/staff', [StaffAttendanceController::class, 'store'])->middleware(['permission:staff_attendance.mark', 'throttle:60,1'])->name('staff.store');
            Route::get('/reports', [AttendanceReportController::class, 'index'])->middleware('permission:attendance.reports|staff_attendance.view')->name('reports');
            Route::get('/reports/print', [AttendanceReportController::class, 'print'])->middleware('permission:attendance.reports|staff_attendance.view')->name('reports.print');
        });

        // ---- Phase 7: fees & accounts
        Route::middleware('module:fees')->group(function () {
            Route::prefix('fees')->name('fees.')->group(function () {
                Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('permission:fees.view')->name('invoices');
                Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:fees.view')->whereNumber('invoice')->name('invoices.show');
                Route::post('/invoices/{invoice}/cancel', [InvoiceController::class, 'cancel'])->middleware('permission:fees.cancel_invoice')->whereNumber('invoice')->name('invoices.cancel');
                Route::post('/invoices/{invoice}/split', [InvoiceController::class, 'split'])->middleware('permission:fees.cancel_invoice')->whereNumber('invoice')->name('invoices.split');
                Route::get('/vouchers', [InvoiceController::class, 'vouchers'])->middleware('permission:fees.view')->name('vouchers');
                Route::get('/generate', [InvoiceController::class, 'create'])->middleware('permission:fees.generate')->name('generate');
                Route::post('/generate', [InvoiceController::class, 'store'])->middleware(['permission:fees.generate', 'throttle:20,1'])->name('generate.store');
                Route::get('/generate/runs/{run}', [InvoiceController::class, 'run'])->middleware('permission:fees.generate')->whereNumber('run')->name('generate.run');

                Route::get('/collect', [CollectionController::class, 'index'])->middleware('permission:fees.collect')->name('collect');
                Route::get('/collect/search', [CollectionController::class, 'search'])->middleware('permission:fees.collect|fees.view')->name('collect.search');
                Route::post('/collect', [CollectionController::class, 'store'])->middleware(['permission:fees.collect', 'throttle:60,1'])->name('collect.store');
                Route::get('/payments', [CollectionController::class, 'payments'])->middleware('permission:fees.view|fees.collect')->name('payments');
                Route::post('/receipts/{group}/reverse', [CollectionController::class, 'reverse'])->middleware('permission:fees.reverse')->name('receipts.reverse');
                Route::get('/receipts/{group}', [CollectionController::class, 'receipt'])->middleware('permission:fees.receipt.print|fees.collect|fees.view')->name('receipts.show');
                Route::get('/receipts/{group}/pdf', [CollectionController::class, 'receiptPdf'])->middleware(['permission:fees.receipt.print|fees.collect|fees.view', 'throttle:30,1'])->name('receipts.pdf');
                Route::get('/students/{student}/message', [CollectionController::class, 'message'])->middleware('permission:fees.message')->whereNumber('student')->name('message');

                Route::post('/scholarships', [ScholarshipController::class, 'store'])->middleware('permission:fees.structure.edit')->name('scholarships.store');
                Route::put('/scholarships/{scholarship}', [ScholarshipController::class, 'update'])->middleware('permission:fees.structure.edit')->whereNumber('scholarship')->name('scholarships.update');
                Route::delete('/scholarships/{scholarship}', [ScholarshipController::class, 'destroy'])->middleware('permission:fees.structure.edit')->whereNumber('scholarship')->name('scholarships.destroy');
                Route::post('/students/{student}/scholarships', [ScholarshipController::class, 'grant'])->middleware('permission:fees.discount|students.fee_profile.edit')->whereNumber('student')->name('scholarships.grant');
                Route::delete('/students/{student}/scholarships/{scholarship}', [ScholarshipController::class, 'revoke'])->middleware('permission:fees.discount|students.fee_profile.edit')->whereNumber(['student', 'scholarship'])->name('scholarships.revoke');
            });

            Route::prefix('accounts')->name('accounts.')->group(function () {
                Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.view')->name('expenses');
                Route::post('/expenses', [ExpenseController::class, 'store'])->middleware('permission:expenses.create')->name('expenses.store');
                Route::post('/expenses/{expense}', [ExpenseController::class, 'update'])->middleware('permission:expenses.edit')->whereNumber('expense')->name('expenses.update');
                Route::post('/expenses/{expense}/decide', [ExpenseController::class, 'decide'])->middleware('permission:expenses.approve')->whereNumber('expense')->name('expenses.decide');
                Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->middleware('permission:expenses.delete')->whereNumber('expense')->name('expenses.destroy');
                Route::post('/expense-categories', [ExpenseController::class, 'storeCategory'])->middleware('permission:expenses.create')->name('expenses.categories');
                Route::get('/income', [IncomeController::class, 'index'])->middleware('permission:income.view')->name('income');
                Route::post('/income', [IncomeController::class, 'store'])->middleware('permission:income.create')->name('income.store');
                Route::post('/income/{income}', [IncomeController::class, 'update'])->middleware('permission:income.edit')->whereNumber('income')->name('income.update');
                Route::delete('/income/{income}', [IncomeController::class, 'destroy'])->middleware('permission:income.delete')->whereNumber('income')->name('income.destroy');
                Route::post('/income-categories', [IncomeController::class, 'storeCategory'])->middleware('permission:income.create')->name('income.categories');
                Route::get('/cashbook', [FinanceReportController::class, 'cashbook'])->middleware('permission:cashbook.view')->name('cashbook');
                Route::get('/reports', [FinanceReportController::class, 'reports'])->middleware('permission:fees.reports|accounts.reports')->name('reports');
            });
        });

        // ---- Phase 8: HR & payroll
        Route::middleware('module:payroll')->group(function () {
            Route::put('/staff/{employee}/salary', [SalaryController::class, 'update'])->middleware('permission:employees.salary.edit')->whereNumber('employee')->name('staff.salary');

            Route::prefix('payroll')->name('payroll.')->group(function () {
                Route::get('/', [PayrollController::class, 'index'])->middleware('permission:payroll.view')->name('index');
                Route::post('/', [PayrollController::class, 'store'])->middleware('permission:payroll.generate')->name('store');
                Route::get('/runs/{run}', [PayrollController::class, 'show'])->middleware('permission:payroll.view')->whereNumber('run')->name('show');
                Route::post('/runs/{run}/regenerate', [PayrollController::class, 'store'])->middleware('permission:payroll.generate')->whereNumber('run')->name('regenerate');
                Route::post('/runs/{run}/finalize', [PayrollController::class, 'finalize'])->middleware('permission:payroll.finalize')->whereNumber('run')->name('finalize');
                Route::post('/runs/{run}/reopen', [PayrollController::class, 'reopen'])->middleware('permission:payroll.finalize')->whereNumber('run')->name('reopen');
                Route::post('/runs/{run}/pay', [PayrollController::class, 'pay'])->middleware(['permission:payroll.pay', 'throttle:30,1'])->whereNumber('run')->name('pay');
                Route::get('/runs/{run}/payslips', [PayrollController::class, 'payslips'])->middleware('permission:payroll.view')->whereNumber('run')->name('payslips');
                Route::get('/runs/{run}/export', [PayrollController::class, 'export'])->middleware('permission:payroll.view')->whereNumber('run')->name('export');
                Route::put('/payslips/{payslip}', [PayrollController::class, 'adjust'])->middleware('permission:payroll.generate')->whereNumber('payslip')->name('payslips.adjust');
                Route::post('/payments/{payment}/reverse', [PayrollController::class, 'reverse'])->middleware('permission:payroll.pay')->whereNumber('payment')->name('payments.reverse');

                Route::get('/components', [SalaryController::class, 'components'])->middleware('permission:employees.salary.edit')->name('components');
                Route::post('/components', [SalaryController::class, 'storeComponent'])->middleware('permission:employees.salary.edit')->name('components.store');
                Route::put('/components/{component}', [SalaryController::class, 'updateComponent'])->middleware('permission:employees.salary.edit')->whereNumber('component')->name('components.update');
                Route::delete('/components/{component}', [SalaryController::class, 'destroyComponent'])->middleware('permission:employees.salary.edit')->whereNumber('component')->name('components.destroy');
                Route::get('/advances', [SalaryController::class, 'advances'])->middleware('permission:employees.salary.view')->name('advances');
                Route::post('/advances', [SalaryController::class, 'storeAdvance'])->middleware('permission:employees.salary.edit')->name('advances.store');
                Route::post('/advances/{advance}/cancel', [SalaryController::class, 'cancelAdvance'])->middleware('permission:employees.salary.edit')->whereNumber('advance')->name('advances.cancel');
            });

            Route::prefix('leave')->name('leave.')->group(function () {
                Route::get('/', [LeaveController::class, 'index'])->middleware('permission:leave.view|leave.apply|leave.approve')->name('index');
                Route::post('/', [LeaveController::class, 'store'])->middleware(['permission:leave.apply|leave.approve', 'throttle:30,1'])->name('store');
                Route::post('/{leave}/decide', [LeaveController::class, 'decide'])->middleware('permission:leave.approve')->whereNumber('leave')->name('decide');
                Route::post('/{leave}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:leave.apply|leave.approve')->whereNumber('leave')->name('cancel');
                Route::post('/types', [LeaveController::class, 'saveType'])->middleware('permission:leave.approve')->name('types.store');
                Route::put('/types/{type}', [LeaveController::class, 'saveType'])->middleware('permission:leave.approve')->whereNumber('type')->name('types.update');
                Route::get('/payslips/{payslip}', [PayrollController::class, 'mine'])->middleware('permission:leave.apply|leave.view|payroll.view')->whereNumber('payslip')->name('my-payslip');
            });
        });

        // ---- Phase 9: examinations & question papers
        Route::middleware('module:exams')->group(function () {
            Route::prefix('exams')->name('exams.')->group(function () {
                $any = 'permission:exams.view|marks.enter|marks.enter_all|results.calculate|report_cards.print';
                Route::get('/', [ExamController::class, 'index'])->middleware($any)->name('index');
                Route::post('/', [ExamController::class, 'store'])->middleware('permission:exams.create')->name('store');
                Route::get('/{exam}', [ExamController::class, 'show'])->middleware($any)->whereNumber('exam')->name('show');
                Route::put('/{exam}', [ExamController::class, 'update'])->middleware('permission:exams.edit')->whereNumber('exam')->name('update');
                Route::delete('/{exam}', [ExamController::class, 'destroy'])->middleware('permission:exams.delete')->whereNumber('exam')->name('destroy');
                Route::post('/{exam}/re-exam', [ExamController::class, 'storeReexam'])->middleware('permission:exams.create')->whereNumber('exam')->name('reexam');
                Route::post('/{exam}/classes', [ExamController::class, 'addClasses'])->middleware('permission:exams.edit')->whereNumber('exam')->name('classes');
                Route::post('/{exam}/papers', [ExamController::class, 'storePaper'])->middleware('permission:exams.edit')->whereNumber('exam')->name('papers.store');
                Route::put('/{exam}/papers/{paper}', [ExamController::class, 'updatePaper'])->middleware('permission:exams.edit')->whereNumber(['exam', 'paper'])->name('papers.update');
                Route::delete('/{exam}/papers/{paper}', [ExamController::class, 'destroyPaper'])->middleware('permission:exams.edit')->whereNumber(['exam', 'paper'])->name('papers.destroy');
                Route::get('/{exam}/date-sheet', [ExamController::class, 'dateSheet'])->middleware($any)->whereNumber('exam')->name('date-sheet');
                Route::post('/{exam}/publish', [ExamController::class, 'publish'])->middleware('permission:results.publish')->whereNumber('exam')->name('publish');
                Route::post('/{exam}/unpublish', [ExamController::class, 'unpublish'])->middleware('permission:results.correct')->whereNumber('exam')->name('unpublish');
                Route::post('/{exam}/result-sms', [ExamController::class, 'resultSms'])->middleware(['permission:results.publish', 'throttle:10,1'])->whereNumber('exam')->name('result-sms');

                Route::get('/{exam}/papers/{paper}/marks', [MarksController::class, 'sheet'])->middleware('permission:marks.enter|marks.enter_all')->whereNumber(['exam', 'paper'])->name('marks');
                Route::post('/{exam}/papers/{paper}/marks', [MarksController::class, 'save'])->middleware(['permission:marks.enter|marks.enter_all', 'throttle:120,1'])->whereNumber(['exam', 'paper'])->name('marks.save');

                Route::get('/{exam}/results', [ResultController::class, 'index'])->middleware('permission:results.calculate|results.publish|report_cards.print|marks.enter|marks.enter_all')->whereNumber('exam')->name('results');
                Route::post('/{exam}/results/calculate', [ResultController::class, 'calculate'])->middleware('permission:results.calculate')->whereNumber('exam')->name('results.calculate');
                Route::post('/{exam}/results/remarks', [ResultController::class, 'remarks'])->middleware('permission:results.calculate|marks.enter|marks.enter_all')->whereNumber('exam')->name('results.remarks');
                Route::get('/{exam}/results/export', [ResultController::class, 'export'])->middleware('permission:results.calculate|results.publish|report_cards.print')->whereNumber('exam')->name('results.export');
                Route::get('/{exam}/report-cards', [ResultController::class, 'reportCards'])->middleware('permission:report_cards.print')->whereNumber('exam')->name('report-cards');
            });

            // Question bank: the shared bank plus this school's own questions (duplicate-checked).
            Route::prefix('question-bank')->name('question-bank.')->group(function () {
                Route::get('/', [QuestionBankController::class, 'index'])->middleware('permission:question_bank.view')->name('index');
                Route::get('/reports', [QuestionBankController::class, 'reports'])->middleware('permission:question_bank.view')->name('reports');
                Route::get('/chapters', [QuestionBankController::class, 'chapters'])->middleware('permission:question_bank.view')->name('chapters');
                Route::post('/check', [QuestionBankController::class, 'check'])->middleware(['permission:question_bank.create|question_bank.edit', 'throttle:120,1'])->name('check');
                Route::post('/', [QuestionBankController::class, 'store'])->middleware(['permission:question_bank.create', 'throttle:60,1'])->name('store');
                Route::put('/{question}', [QuestionBankController::class, 'update'])->middleware('permission:question_bank.create|question_bank.edit')->whereNumber('question')->name('update');
                Route::delete('/{question}', [QuestionBankController::class, 'destroy'])->middleware('permission:question_bank.delete')->whereNumber('question')->name('destroy');
                Route::post('/{question}/approve', [QuestionBankController::class, 'approve'])->middleware('permission:question_bank.approve')->whereNumber('question')->name('approve');
                Route::post('/{question}/share', [QuestionBankController::class, 'share'])->middleware('permission:question_bank.approve')->whereNumber('question')->name('share');
                Route::post('/chapters', [QuestionBankController::class, 'storeChapter'])->middleware('permission:question_bank.create')->name('chapters.store');
                Route::get('/import', [QuestionBankController::class, 'importForm'])->middleware('permission:question_bank.create')->name('import');
                Route::get('/import/template', [QuestionBankController::class, 'importTemplate'])->middleware('permission:question_bank.create')->name('import.template');
                Route::post('/import/preview', [QuestionBankController::class, 'importPreview'])->middleware(['permission:question_bank.create', 'throttle:30,1'])->name('import.preview');
                Route::post('/import', [QuestionBankController::class, 'importStore'])->middleware(['permission:question_bank.create', 'throttle:10,1'])->name('import.store');
                Route::post('/topics', [QuestionBankController::class, 'storeTopic'])->middleware('permission:question_bank.create')->name('topics.store');
            });

            Route::prefix('question-papers')->name('question-papers.')->group(function () {
                Route::get('/', [QuestionPaperController::class, 'index'])->middleware('permission:question_papers.view')->name('index');
                Route::post('/', [QuestionPaperController::class, 'store'])->middleware('permission:question_papers.create')->name('store');
                Route::get('/generate', [PaperGeneratorController::class, 'form'])->middleware('permission:question_papers.create')->name('generate');
                Route::post('/generate', [PaperGeneratorController::class, 'generate'])->middleware(['permission:question_papers.create', 'throttle:20,1'])->name('generate.store');
                Route::post('/templates', [PaperGeneratorController::class, 'storeTemplate'])->middleware(['permission:question_papers.create', 'throttle:30,1'])->name('templates.store');
                Route::delete('/templates/{template}', [PaperGeneratorController::class, 'destroyTemplate'])->middleware('permission:question_papers.create')->whereNumber('template')->name('templates.destroy');
                Route::get('/bank/chapters', [PaperGeneratorController::class, 'chapters'])->middleware('permission:question_papers.create|question_papers.edit')->name('bank.chapters');
                Route::get('/bank/questions', [PaperGeneratorController::class, 'questions'])->middleware('permission:question_papers.create|question_papers.edit')->name('bank.questions');
                Route::get('/bank/swap', [PaperGeneratorController::class, 'swap'])->middleware(['permission:question_papers.create|question_papers.edit', 'throttle:120,1'])->name('bank.swap');
                Route::post('/bank/save', [PaperGeneratorController::class, 'saveToBank'])->middleware(['permission:question_bank.create', 'throttle:60,1'])->name('bank.save');
                Route::post('/images', [QuestionPaperController::class, 'uploadImage'])->middleware(['permission:question_papers.create|question_papers.edit', 'throttle:30,1'])->name('images');
                Route::get('/{paper}', [QuestionPaperController::class, 'edit'])->middleware('permission:question_papers.view')->whereNumber('paper')->name('edit');
                Route::put('/{paper}', [QuestionPaperController::class, 'update'])->middleware(['permission:question_papers.edit', 'throttle:60,1'])->whereNumber('paper')->name('update');
                Route::post('/{paper}/duplicate', [QuestionPaperController::class, 'duplicate'])->middleware('permission:question_papers.create')->whereNumber('paper')->name('duplicate');
                Route::delete('/{paper}', [QuestionPaperController::class, 'destroy'])->middleware('permission:question_papers.delete')->whereNumber('paper')->name('destroy');
                Route::get('/{paper}/print', [QuestionPaperController::class, 'print'])->middleware('permission:question_papers.view')->whereNumber('paper')->name('print');
                Route::get('/{paper}/answer-key', [QuestionPaperController::class, 'answerKey'])->middleware('permission:question_papers.view')->whereNumber('paper')->name('answer-key');
            });
        });

        // ---- Phase 10: communication & optional modules
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');

        Route::middleware('module:communication')->group(function () {
            Route::get('/notices', [NoticeController::class, 'index'])->middleware('permission:notices.view|notices.create|notices.edit')->name('notices.index');
            Route::post('/notices', [NoticeController::class, 'store'])->middleware(['permission:notices.create', 'throttle:30,1'])->name('notices.store');
            Route::put('/notices/{notice}', [NoticeController::class, 'update'])->middleware('permission:notices.edit')->whereNumber('notice')->name('notices.update');
            Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->middleware('permission:notices.delete')->whereNumber('notice')->name('notices.destroy');

            Route::prefix('communication')->name('communication.')->group(function () {
                Route::get('/compose', [MessageController::class, 'compose'])->middleware('permission:messages.bulk')->name('compose');
                Route::post('/preview', [MessageController::class, 'preview'])->middleware(['permission:messages.bulk', 'throttle:60,1'])->name('preview');
                Route::post('/send', [MessageController::class, 'send'])->middleware(['permission:messages.bulk', 'throttle:10,1'])->name('send');
                Route::post('/single', [MessageController::class, 'single'])->middleware(['permission:messages.send|messages.bulk|fees.message', 'throttle:30,1'])->name('single');
                Route::get('/outbox', [MessageController::class, 'outbox'])->middleware('permission:messages.send|messages.bulk')->name('outbox');
                Route::get('/outbox/{batch}', [MessageController::class, 'batch'])->middleware('permission:messages.send|messages.bulk')->whereNumber('batch')->name('outbox.show');
                Route::post('/outbox/{batch}/retry', [MessageController::class, 'retry'])->middleware(['permission:messages.bulk', 'throttle:10,1'])->whereNumber('batch')->name('outbox.retry');
                Route::post('/messages/{message}/opened', [MessageController::class, 'opened'])->middleware('permission:messages.send|messages.bulk')->whereNumber('message')->name('messages.opened');

                Route::get('/templates', [TemplateController::class, 'index'])->middleware('permission:templates.edit|messages.bulk')->name('templates');
                Route::post('/templates', [TemplateController::class, 'store'])->middleware('permission:templates.edit')->name('templates.store');
                Route::put('/templates/{template}', [TemplateController::class, 'update'])->middleware('permission:templates.edit')->whereNumber('template')->name('templates.update');
                Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->middleware('permission:templates.edit')->whereNumber('template')->name('templates.destroy');

                Route::get('/sms-settings', [SmsSettingsController::class, 'index'])->middleware('permission:providers.edit')->name('sms');
                Route::post('/providers', [SmsSettingsController::class, 'store'])->middleware('permission:providers.edit')->name('providers.store');
                Route::put('/providers/{provider}', [SmsSettingsController::class, 'update'])->middleware('permission:providers.edit')->whereNumber('provider')->name('providers.update');
                Route::post('/providers/{provider}/activate', [SmsSettingsController::class, 'activate'])->middleware('permission:providers.edit')->whereNumber('provider')->name('providers.activate');
                Route::post('/providers/{provider}/test', [SmsSettingsController::class, 'test'])->middleware(['permission:providers.edit', 'throttle:10,1'])->whereNumber('provider')->name('providers.test');
                Route::post('/providers/{provider}/webhooks', [SmsSettingsController::class, 'registerWebhooks'])->middleware(['permission:providers.edit', 'throttle:10,1'])->whereNumber('provider')->name('providers.webhooks');
                Route::post('/providers/{provider}/pair', [SmsSettingsController::class, 'pairCode'])->middleware(['permission:providers.edit', 'throttle:10,1'])->whereNumber('provider')->name('providers.pair');
                Route::put('/sms-phones/{phone}', [SmsSettingsController::class, 'updatePhone'])->middleware('permission:providers.edit')->whereNumber('phone')->name('sms-phones.update');
                Route::post('/sms-phones/{phone}/wake-test', [SmsSettingsController::class, 'wakeTest'])->middleware(['permission:providers.edit', 'throttle:6,1'])->whereNumber('phone')->name('sms-phones.wake-test');
                Route::get('/sms-phones/{phone}/seen', [SmsSettingsController::class, 'phoneSeen'])->middleware('permission:providers.edit')->whereNumber('phone')->name('sms-phones.seen');
                Route::delete('/sms-phones/{phone}', [SmsSettingsController::class, 'removePhone'])->middleware('permission:providers.edit')->whereNumber('phone')->name('sms-phones.destroy');
                Route::delete('/providers/{provider}', [SmsSettingsController::class, 'destroy'])->middleware('permission:providers.edit')->whereNumber('provider')->name('providers.destroy');
            });
        });

        Route::prefix('diary')->name('diary.')->group(function () {
            Route::get('/', [DiaryController::class, 'index'])->middleware('permission:diary.view|diary.create')->name('index');
            Route::post('/', [DiaryController::class, 'store'])->middleware(['permission:diary.create', 'throttle:30,1'])->name('store');
            Route::put('/{entry}', [DiaryController::class, 'update'])->middleware('permission:diary.edit|diary.create')->whereNumber('entry')->name('update');
            Route::delete('/{entry}', [DiaryController::class, 'destroy'])->middleware('permission:diary.delete|diary.create')->whereNumber('entry')->name('destroy');
        });

        Route::middleware('module:homework')->prefix('homework')->name('homework.')->group(function () {
            Route::get('/', [HomeworkController::class, 'index'])->middleware('permission:homework.view|homework.create')->name('index');
            Route::post('/', [HomeworkController::class, 'store'])->middleware(['permission:homework.create', 'throttle:30,1'])->name('store');
            Route::put('/{homework}', [HomeworkController::class, 'update'])->middleware('permission:homework.edit|homework.create')->whereNumber('homework')->name('update');
            Route::delete('/{homework}', [HomeworkController::class, 'destroy'])->middleware('permission:homework.delete|homework.create')->whereNumber('homework')->name('destroy');
            Route::get('/{homework}/check', [HomeworkController::class, 'check'])->middleware('permission:homework.view|homework.create')->whereNumber('homework')->name('check');
            Route::post('/submissions/{submission}/review', [HomeworkController::class, 'review'])->middleware('permission:homework.create|homework.edit')->whereNumber('submission')->name('submission.review');
            Route::post('/{homework}/check', [HomeworkController::class, 'saveChecks'])->middleware('permission:homework.create|homework.edit')->whereNumber('homework')->name('check.save');
        });

        Route::middleware('module:library')->prefix('library')->name('library.')->group(function () {
            Route::get('/', [LibraryController::class, 'index'])->middleware('permission:library.view|library.issue')->name('index');
            Route::post('/books', [LibraryController::class, 'store'])->middleware('permission:library.create')->name('books.store');
            Route::put('/books/{book}', [LibraryController::class, 'update'])->middleware('permission:library.edit')->whereNumber('book')->name('books.update');
            Route::delete('/books/{book}', [LibraryController::class, 'destroy'])->middleware('permission:library.delete')->whereNumber('book')->name('books.destroy');
            Route::get('/borrowers', [LibraryController::class, 'borrowers'])->middleware(['permission:library.issue', 'throttle:120,1'])->name('borrowers');
            Route::post('/issues', [LibraryController::class, 'issue'])->middleware('permission:library.issue')->name('issue');
            Route::post('/issues/{issue}/return', [LibraryController::class, 'return'])->middleware('permission:library.issue')->whereNumber('issue')->name('return');
            Route::put('/rules', [LibraryController::class, 'saveRules'])->middleware('permission:library.edit')->name('rules');
        });

        Route::middleware('module:certificates')->prefix('certificates')->name('certificates.')->group(function () {
            Route::get('/', [CertificateController::class, 'index'])->middleware('permission:certificates.view|certificates.create')->name('index');
            Route::post('/templates', [CertificateController::class, 'storeTemplate'])->middleware('permission:certificates.edit')->name('templates.store');
            Route::put('/templates/{template}', [CertificateController::class, 'updateTemplate'])->middleware('permission:certificates.edit')->whereNumber('template')->name('templates.update');
            Route::delete('/templates/{template}', [CertificateController::class, 'destroyTemplate'])->middleware('permission:certificates.delete')->whereNumber('template')->name('templates.destroy');
            Route::get('/students', [CertificateController::class, 'students'])->middleware(['permission:certificates.create', 'throttle:120,1'])->name('students');
            Route::post('/fill', [CertificateController::class, 'fill'])->middleware('permission:certificates.create')->name('fill');
            Route::post('/', [CertificateController::class, 'issue'])->middleware(['permission:certificates.create', 'throttle:30,1'])->name('issue');
            Route::get('/{certificate}/print', [CertificateController::class, 'print'])->middleware('permission:certificates.view|certificates.create')->whereNumber('certificate')->name('print');
            Route::delete('/{certificate}', [CertificateController::class, 'destroy'])->middleware('permission:certificates.delete')->whereNumber('certificate')->name('destroy');
        });

        Route::middleware('module:inventory')->prefix('inventory')->name('inventory.')->group(function () {
            Route::get('/', [InventoryController::class, 'index'])->middleware('permission:inventory.view')->name('index');
            Route::post('/', [InventoryController::class, 'store'])->middleware('permission:inventory.create')->name('store');
            Route::put('/{item}', [InventoryController::class, 'update'])->middleware('permission:inventory.edit')->whereNumber('item')->name('update');
            Route::delete('/{item}', [InventoryController::class, 'destroy'])->middleware('permission:inventory.delete')->whereNumber('item')->name('destroy');
            Route::post('/{item}/movements', [InventoryController::class, 'movement'])->middleware('permission:inventory.edit|inventory.create')->whereNumber('item')->name('movements');
        });

        Route::middleware('module:events')->prefix('calendar')->name('events.')->group(function () {
            Route::get('/', [EventController::class, 'index'])->middleware('permission:events.view|events.create')->name('index');
            Route::post('/', [EventController::class, 'store'])->middleware('permission:events.create')->name('store');
            Route::put('/{event}', [EventController::class, 'update'])->middleware('permission:events.edit')->whereNumber('event')->name('update');
            Route::delete('/{event}', [EventController::class, 'destroy'])->middleware('permission:events.delete')->whereNumber('event')->name('destroy');
        });

        // ---- Phase 12: reports hub (each report checks its own permission and module)
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [ReportController::class, 'index'])->middleware('permission:reports.view|students.view|attendance.reports|staff_attendance.view|fees.reports|accounts.reports|results.calculate|report_cards.print|payroll.view|leave.approve|messages.send|messages.bulk|library.view|inventory.view')->name('index');
            Route::get('/{report}', [ReportController::class, 'show'])->where('report', '[a-z-]{3,40}')->middleware('permission:reports.view|students.view|attendance.reports|staff_attendance.view|fees.reports|accounts.reports|results.calculate|report_cards.print|payroll.view|leave.approve|leave.view|messages.send|messages.bulk|library.view|library.issue|inventory.view')->name('show');
            Route::get('/{report}/export', [ReportController::class, 'export'])->where('report', '[a-z-]{3,40}')->middleware(['permission:reports.view|reports.export|fees.reports|accounts.reports|attendance.reports|students.view|staff_attendance.view|results.calculate|report_cards.print|payroll.view|leave.approve|messages.send|messages.bulk|library.view|inventory.view', 'throttle:30,1'])->name('export');
        });

        Route::post('/branch', BranchSwitchController::class)
            ->middleware('permission:branches.view|dashboard.view')->name('branch.switch');
    });
});
