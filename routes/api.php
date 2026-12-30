<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\GatewayController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PortalController;
use App\Http\Controllers\Api\V1\SchoolController;
use App\Http\Controllers\Api\V1\SubmissionController;
use App\Http\Controllers\Api\V1\TeacherController;
use App\Http\Controllers\Api\V1\WebLinkController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\Public\DownloadController;
use App\Http\Controllers\Tenant\Academics\ClassController;
use App\Http\Controllers\Tenant\Academics\SubjectController;
use App\Http\Controllers\Tenant\Academics\TimetableController;
use App\Http\Controllers\Tenant\Accounts\ExpenseController;
use App\Http\Controllers\Tenant\Attendance\AttendanceController;
use App\Http\Controllers\Tenant\Attendance\PeriodAttendanceController;
use App\Http\Controllers\Tenant\Attendance\StaffAttendanceController;
use App\Http\Controllers\Tenant\Communication\ChatController;
use App\Http\Controllers\Tenant\Communication\MessageController;
use App\Http\Controllers\Tenant\Communication\NoticeController;
use App\Http\Controllers\Tenant\Exams\ExamController;
use App\Http\Controllers\Tenant\Exams\MarksController;
use App\Http\Controllers\Tenant\Exams\ResultController;
use App\Http\Controllers\Tenant\Extras\CertificateController;
use App\Http\Controllers\Tenant\Extras\DiaryController;
use App\Http\Controllers\Tenant\Extras\EventController;
use App\Http\Controllers\Tenant\Extras\HomeworkController;
use App\Http\Controllers\Tenant\Extras\InventoryController;
use App\Http\Controllers\Tenant\Extras\LibraryController;
use App\Http\Controllers\Tenant\Fees\CollectionController;
use App\Http\Controllers\Tenant\Fees\InvoiceController;
use App\Http\Controllers\Tenant\Hr\LeaveController;
use App\Http\Controllers\Tenant\PasswordRequestController;
use App\Http\Controllers\Tenant\Reports\ReportController;
use App\Http\Controllers\Tenant\Students\StudentController;
use Illuminate\Support\Facades\Route;

/*
| TaleemERP mobile API, version 1 (prefix /api/v1).
| Token sign-in (Laravel Sanctum). The school always comes from the token's
| user (ApiTenant), never from the request. Permission names are the same as
| the website's.
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    // TaleemERP SMS Phone app (the school's own phone sends SMS from its SIM).
    Route::prefix('gateway')->name('gateway.')->group(function () {
        Route::post('/pair', [GatewayController::class, 'pair'])->middleware('throttle:10,1')->name('pair');
        Route::middleware(['api.gateway', 'throttle:240,1'])->group(function () {
            Route::post('/heartbeat', [GatewayController::class, 'heartbeat'])->name('heartbeat');
            Route::post('/jobs', [GatewayController::class, 'jobs'])->name('jobs');
            Route::post('/report', [GatewayController::class, 'report'])->name('report');
            Route::delete('/pair', [GatewayController::class, 'unpair'])->name('unpair');
        });
    });

    // Public
    // The apps check this to update themselves (files uploaded to public_html/downloads).
    Route::get('/app/latest', [DownloadController::class, 'latest'])->middleware('throttle:60,1')->name('app.latest');
    Route::get('/schools', [SchoolController::class, 'search'])->middleware('throttle:30,1')->name('schools.search');
    Route::get('/schools/{slug}', [SchoolController::class, 'show'])->where('slug', '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]')->middleware('throttle:30,1')->name('schools.show');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('auth.login');
    Route::post('/auth/forgot', [AuthController::class, 'forgot'])->middleware('throttle:password-email')->name('auth.forgot');

    // Signed in
    Route::middleware(['auth:sanctum', 'api.tenant', 'throttle:mobile', 'api.remember'])->group(function () {
        Route::get('/me', MeController::class)->name('me');
        Route::put('/me/preferences', [MeController::class, 'preferences'])->middleware('throttle:30,1')->name('me.preferences');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/password', [AuthController::class, 'changePassword'])->middleware('throttle:6,1')->name('auth.password');
        // "Open on website" (signed in) for screens that stay on the website.
        Route::post('/web-link', [WebLinkController::class, 'store'])->middleware('throttle:30,1')->name('web-link');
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
                Route::get('/events', [PortalController::class, 'events'])->name('events');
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
                    Route::get('/library', [PortalController::class, 'library'])->name('library');
                });
            });

            // Owner / admin app.
            // Parent ↔ teacher chat (only while the school has it switched on).
            Route::middleware('chat.on')->prefix('chat')->name('chat.')->group(function () {
                Route::get('/threads', [ChatController::class, 'threads'])->name('threads');
                Route::get('/contacts', [ChatController::class, 'contacts'])->name('contacts');
                Route::post('/threads', [ChatController::class, 'start'])->middleware('throttle:30,1')->name('start');
                Route::get('/threads/{thread}', [ChatController::class, 'show'])->whereNumber('thread')->name('show');
                Route::post('/threads/{thread}/messages', [ChatController::class, 'send'])->middleware(['api.idempotent', 'throttle:30,1'])->whereNumber('thread')->name('send');
                Route::post('/threads/{thread}/read', [ChatController::class, 'read'])->whereNumber('thread')->name('read');
            });

            Route::prefix('admin')->name('admin.')->group(function () {
                Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
                Route::get('/students', [AdminController::class, 'students'])->middleware('permission:students.view')->name('students');
                // Admission from the app: the website's own form options and save (same rules, duplicate check, plan limit).
                Route::get('/students/new', [StudentController::class, 'create'])->middleware('permission:students.create')->name('students.create');
                Route::post('/students', [StudentController::class, 'store'])->middleware(['permission:students.create', 'api.idempotent', 'throttle:30,1'])->name('students.store');
                Route::get('/students/{student}', [AdminController::class, 'student'])->middleware('permission:students.view')->whereNumber('student')->name('students.show');
                Route::get('/students/{student}/readmit', [StudentController::class, 'readmitOptions'])->middleware('permission:students.create|students.withdraw')->whereNumber('student')->name('students.readmit');
                Route::post('/students/{student}/readmit', [StudentController::class, 'readmit'])->middleware(['permission:students.create|students.withdraw', 'api.idempotent', 'throttle:30,1'])->whereNumber('student')->name('students.readmit.store');
                Route::get('/staff', [AdminController::class, 'staff'])->middleware('permission:employees.view')->name('staff');
                Route::get('/fees', [AdminController::class, 'fees'])->middleware(['module:fees', 'permission:fees.view|fees.collect|fees.reports'])->name('fees');
                // Fees and expenses from the app: the website's own controllers (same checks, receipt numbers, approval).
                Route::middleware('module:fees')->group(function () {
                    Route::prefix('fees')->name('fees.')->group(function () {
                        Route::get('/collect', [CollectionController::class, 'index'])->middleware('permission:fees.collect')->name('collect');
                        Route::get('/collect/search', [CollectionController::class, 'search'])->middleware('permission:fees.collect|fees.view')->name('collect.search');
                        Route::post('/collect', [CollectionController::class, 'store'])->middleware(['permission:fees.collect', 'api.idempotent', 'throttle:60,1'])->name('collect.store');
                        Route::get('/payments', [CollectionController::class, 'payments'])->middleware('permission:fees.view|fees.collect')->name('payments');
                        Route::post('/receipts/{group}/reverse', [CollectionController::class, 'reverse'])->middleware(['permission:fees.reverse', 'api.idempotent'])->name('receipts.reverse');
                        Route::get('/receipts/{group}/pdf', [CollectionController::class, 'receiptPdf'])->middleware(['permission:fees.receipt.print|fees.collect|fees.view', 'throttle:30,1'])->name('receipts.pdf');
                        Route::get('/students/{student}/message', [CollectionController::class, 'message'])->middleware('permission:fees.message')->whereNumber('student')->name('message');
                    });
                    Route::get('/expenses', [ExpenseController::class, 'index'])->middleware('permission:expenses.view')->name('expenses');
                    Route::post('/expenses', [ExpenseController::class, 'store'])->middleware(['permission:expenses.create', 'api.idempotent', 'throttle:30,1'])->name('expenses.store');
                    Route::post('/expenses/{expense}/decide', [ExpenseController::class, 'decide'])->middleware(['permission:expenses.approve', 'api.idempotent'])->whereNumber('expense')->name('expenses.decide');
                });
                Route::middleware('module:communication')->group(function () {
                    Route::get('/notices', [AdminController::class, 'notices'])->middleware('permission:notices.view|notices.create|notices.edit')->name('notices');
                    Route::post('/notices', [NoticeController::class, 'store'])->middleware(['permission:notices.create', 'api.idempotent', 'throttle:30,1'])->name('notices.store');
                    Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->middleware('permission:notices.delete')->whereNumber('notice')->name('notices.destroy');
                });
            });

            // Teacher app. Saving uses the website's own controllers (same rules, permissions and messages).
            Route::prefix('teacher')->name('teacher.')->group(function () {
                Route::get('/home', [TeacherController::class, 'home'])->name('home');
                Route::get('/options', [TeacherController::class, 'options'])->name('options');

                Route::middleware('module:attendance')->group(function () {
                    Route::get('/periods/{section}/{period}', [PeriodAttendanceController::class, 'take'])->middleware('permission:attendance.mark|attendance.mark_all|attendance.reports')->whereNumber(['section', 'period'])->name('periods.show');
                    Route::post('/periods/{section}/{period}', [PeriodAttendanceController::class, 'store'])->middleware(['permission:attendance.mark|attendance.mark_all', 'api.idempotent', 'throttle:60,1'])->whereNumber(['section', 'period'])->name('periods.store');
                    Route::get('/attendance/{section}', [TeacherController::class, 'register'])->middleware('permission:attendance.mark|attendance.mark_all')->whereNumber('section')->name('attendance.show');
                    Route::post('/attendance/{section}', [AttendanceController::class, 'store'])->middleware(['permission:attendance.mark|attendance.mark_all', 'api.idempotent', 'throttle:60,1'])->whereNumber('section')->name('attendance.store');
                });

                Route::get('/diary', [TeacherController::class, 'diary'])->middleware('permission:diary.view|diary.create')->name('diary');
                Route::post('/diary', [DiaryController::class, 'store'])->middleware(['permission:diary.create', 'api.idempotent', 'throttle:30,1'])->name('diary.store');
                Route::put('/diary/{entry}', [DiaryController::class, 'update'])->middleware('permission:diary.edit|diary.create')->whereNumber('entry')->name('diary.update');
                Route::delete('/diary/{entry}', [DiaryController::class, 'destroy'])->middleware('permission:diary.delete|diary.create')->whereNumber('entry')->name('diary.destroy');

                Route::middleware('module:homework')->group(function () {
                    Route::get('/homework', [TeacherController::class, 'homeworkList'])->middleware('permission:homework.view|homework.create')->name('homework');
                    Route::post('/homework', [HomeworkController::class, 'store'])->middleware(['permission:homework.create', 'api.idempotent', 'throttle:30,1'])->name('homework.store');
                    Route::put('/homework/{homework}', [HomeworkController::class, 'update'])->middleware('permission:homework.edit|homework.create')->whereNumber('homework')->name('homework.update');
                    Route::delete('/homework/{homework}', [HomeworkController::class, 'destroy'])->middleware('permission:homework.delete|homework.create')->whereNumber('homework')->name('homework.destroy');
                    Route::get('/homework/{homework}/check', [TeacherController::class, 'homeworkCheck'])->middleware('permission:homework.view|homework.create')->whereNumber('homework')->name('homework.check');
                    Route::post('/homework/{homework}/check', [HomeworkController::class, 'saveChecks'])->middleware(['permission:homework.create|homework.edit', 'api.idempotent'])->whereNumber('homework')->name('homework.check.save');
                    Route::post('/submissions/{submission}/review', [HomeworkController::class, 'review'])->middleware(['permission:homework.create|homework.edit', 'api.idempotent'])->whereNumber('submission')->name('submission.review');
                });

                // Marks entry (same rule as the website: only subjects you teach, unless you may enter all).
                Route::middleware('module:exams')->group(function () {
                    Route::get('/exams', [TeacherController::class, 'exams'])->middleware('permission:marks.enter|marks.enter_all')->name('exams');
                    Route::get('/exams/{exam}/papers/{paper}/marks', [MarksController::class, 'sheet'])->middleware('permission:marks.enter|marks.enter_all')->whereNumber(['exam', 'paper'])->name('marks');
                    Route::post('/exams/{exam}/papers/{paper}/marks', [MarksController::class, 'save'])->middleware(['permission:marks.enter|marks.enter_all', 'api.idempotent', 'throttle:120,1'])->whereNumber(['exam', 'paper'])->name('marks.save');
                });
            });

            // Staff: own leave (and approvals), school calendar, library desk. Same pages as the website, answered as JSON.
            Route::middleware('module:payroll')->prefix('leave')->name('leave.')->group(function () {
                Route::get('/', [LeaveController::class, 'index'])->middleware('permission:leave.view|leave.apply|leave.approve')->name('index');
                Route::post('/', [LeaveController::class, 'store'])->middleware(['permission:leave.apply|leave.approve', 'api.idempotent', 'throttle:30,1'])->name('store');
                Route::post('/{leave}/decide', [LeaveController::class, 'decide'])->middleware('permission:leave.approve')->whereNumber('leave')->name('decide');
                Route::post('/{leave}/cancel', [LeaveController::class, 'cancel'])->middleware('permission:leave.apply|leave.approve')->whereNumber('leave')->name('cancel');
            });
            Route::middleware('module:events')->prefix('events')->name('events.')->group(function () {
                Route::get('/', [EventController::class, 'index'])->middleware('permission:events.view|events.create')->name('index');
                Route::post('/', [EventController::class, 'store'])->middleware(['permission:events.create', 'api.idempotent'])->name('store');
                Route::delete('/{event}', [EventController::class, 'destroy'])->middleware('permission:events.delete')->whereNumber('event')->name('destroy');
            });
            Route::middleware('module:library')->prefix('library')->name('library.')->group(function () {
                Route::get('/', [LibraryController::class, 'index'])->middleware('permission:library.view|library.issue')->name('index');
                Route::get('/borrowers', [LibraryController::class, 'borrowers'])->middleware('permission:library.issue')->name('borrowers');
                Route::post('/issues', [LibraryController::class, 'issue'])->middleware(['permission:library.issue', 'api.idempotent'])->name('issue');
                Route::post('/issues/{issue}/return', [LibraryController::class, 'return'])->middleware(['permission:library.issue', 'api.idempotent'])->whereNumber('issue')->name('return');
            });
            // Staff attendance from the app (the website's own page and save).
            Route::middleware('module:attendance')->group(function () {
                Route::get('/admin/staff-attendance', [StaffAttendanceController::class, 'index'])->middleware('permission:staff_attendance.view|staff_attendance.mark')->name('admin.staff-attendance');
                Route::post('/admin/staff-attendance', [StaffAttendanceController::class, 'store'])->middleware(['permission:staff_attendance.mark', 'api.idempotent', 'throttle:60,1'])->name('admin.staff-attendance.store');
            });

            // Owner / admin: classes, exams and reports (same pages as the website, answered as JSON).
            Route::get('/admin/classes', [ClassController::class, 'index'])->middleware('permission:classes.view')->name('admin.classes');
            // Pages of the website's own menu, now screens of the app: the same controllers, answered as JSON.
            Route::prefix('admin')->name('admin.')->group(function () {
                Route::get('/subjects', [SubjectController::class, 'index'])->middleware('permission:subjects.view')->name('subjects');
                Route::post('/subjects', [SubjectController::class, 'store'])->middleware(['permission:subjects.create', 'api.idempotent'])->name('subjects.store');
                Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->middleware('permission:subjects.edit')->whereNumber('subject')->name('subjects.update');
                Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->middleware('permission:subjects.delete')->whereNumber('subject')->name('subjects.destroy');
                Route::get('/timetable', [TimetableController::class, 'show'])->middleware('permission:timetable.view')->name('timetable');

                Route::middleware('module:fees')->prefix('fees')->name('fees.')->group(function () {
                    Route::get('/invoices', [InvoiceController::class, 'index'])->middleware('permission:fees.view')->name('invoices');
                    Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->middleware('permission:fees.view')->whereNumber('invoice')->name('invoices.show');
                    Route::get('/generate', [InvoiceController::class, 'create'])->middleware('permission:fees.generate')->name('generate');
                    Route::post('/generate', [InvoiceController::class, 'store'])->middleware(['permission:fees.generate', 'api.idempotent', 'throttle:20,1'])->name('generate.store');
                    Route::get('/generate/runs/{run}', [InvoiceController::class, 'run'])->middleware('permission:fees.generate')->whereNumber('run')->name('generate.run');
                });
                Route::middleware(['module:communication', 'permission:messages.bulk'])->prefix('messages')->name('messages.')->group(function () {
                    Route::get('/compose', [MessageController::class, 'compose'])->name('compose');
                    Route::post('/preview', [MessageController::class, 'preview'])->middleware('throttle:60,1')->name('preview');
                    Route::post('/send', [MessageController::class, 'send'])->middleware(['api.idempotent', 'throttle:10,1'])->name('send');
                });
                // No Idempotency-Key here: its answer, with the new password in it, would be kept for two days.
                Route::middleware('permission:users.edit|users.reset_password')->prefix('password-requests')->name('password-requests.')->group(function () {
                    Route::get('/', [PasswordRequestController::class, 'index'])->name('index');
                    Route::post('/{user}', [PasswordRequestController::class, 'reset'])->middleware('throttle:60,1')->whereNumber('user')->name('reset');
                    Route::delete('/{user}', [PasswordRequestController::class, 'dismiss'])->whereNumber('user')->name('dismiss');
                });
            });
            Route::middleware('module:exams')->group(function () {
                $any = 'permission:exams.view|marks.enter|marks.enter_all|results.calculate|report_cards.print';
                Route::get('/admin/exams', [ExamController::class, 'index'])->middleware($any)->name('admin.exams');
                Route::get('/admin/exams/{exam}', [ExamController::class, 'show'])->middleware($any)->whereNumber('exam')->name('admin.exams.show');
                // Results from the app: the website's own calculate / publish (same checks and locks).
                Route::get('/admin/exams/{exam}/results', [ResultController::class, 'index'])->middleware('permission:results.calculate|results.publish|report_cards.print|marks.enter|marks.enter_all')->whereNumber('exam')->name('admin.exams.results');
                Route::post('/admin/exams/{exam}/results/calculate', [ResultController::class, 'calculate'])->middleware(['permission:results.calculate', 'throttle:20,1'])->whereNumber('exam')->name('admin.exams.calculate');
                Route::post('/admin/exams/{exam}/publish', [ExamController::class, 'publish'])->middleware(['permission:results.publish', 'throttle:20,1'])->whereNumber('exam')->name('admin.exams.publish');
                Route::post('/admin/exams/{exam}/unpublish', [ExamController::class, 'unpublish'])->middleware(['permission:results.publish', 'throttle:20,1'])->whereNumber('exam')->name('admin.exams.unpublish');
            });
            Route::get('/admin/reports', [ReportController::class, 'index'])->middleware('permission:reports.view|students.view|attendance.reports|staff_attendance.view|fees.reports|accounts.reports|results.calculate|report_cards.print|payroll.view|leave.approve|leave.view|messages.send|messages.bulk|library.view|library.issue|inventory.view')->name('admin.reports');
            Route::get('/admin/reports/{report}', [ReportController::class, 'show'])->middleware('permission:reports.view|students.view|attendance.reports|staff_attendance.view|fees.reports|accounts.reports|results.calculate|report_cards.print|payroll.view|leave.approve|leave.view|messages.send|messages.bulk|library.view|library.issue|inventory.view')->where('report', '[a-z-]{3,40}')->name('admin.reports.show');
            Route::get('/admin/certificates', [CertificateController::class, 'index'])->middleware(['module:certificates', 'permission:certificates.view|certificates.create'])->name('admin.certificates');
            Route::get('/admin/inventory', [InventoryController::class, 'index'])->middleware(['module:inventory', 'permission:inventory.view'])->name('admin.inventory');
        });
    });
});
