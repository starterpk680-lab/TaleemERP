<?php

use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Public\BrandingController as PublicBrandingController;
use App\Http\Controllers\Api\V1\Public\PublicSiteController;
use App\Http\Controllers\Api\V1\SuperAdmin\BrandingAndCmsController;
use App\Http\Controllers\Api\V1\SuperAdmin\InstitutionAndSubscriptionController;
use App\Http\Controllers\Api\V1\SuperAdmin\InstitutionApplicationController;
use App\Http\Controllers\Api\V1\SuperAdmin\OperationsController;
use App\Http\Controllers\Api\V1\SuperAdmin\PaymentVerificationController;
use App\Http\Controllers\Api\V1\SuperAdmin\SuperAdminDashboardController;
use App\Http\Controllers\Api\V1\Tenant\AttendanceController;
use App\Http\Controllers\Api\V1\Tenant\BranchAndAcademicController;
use App\Http\Controllers\Api\V1\Tenant\EmployeeController;
use App\Http\Controllers\Api\V1\Tenant\ExamAndPaperController;
use App\Http\Controllers\Api\V1\Tenant\ExtendedOperationsController;
use App\Http\Controllers\Api\V1\Tenant\FeeManagementController;
use App\Http\Controllers\Api\V1\Tenant\InstitutionDashboardController;
use App\Http\Controllers\Api\V1\Tenant\PayrollController;
use App\Http\Controllers\Api\V1\Tenant\StudentController;
use App\Http\Controllers\Api\V1\Tenant\TimetableAndPortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', HealthController::class);

    // Public endpoints
    Route::prefix('public')->group(function () {
        Route::get('/branding', [PublicBrandingController::class, 'show']);
        Route::get('/cms', [PublicSiteController::class, 'cms']);
        Route::get('/check-slug', [PublicSiteController::class, 'checkSlug'])->middleware('throttle:30,1');
        Route::post('/applications', [PublicSiteController::class, 'submitApplication'])->middleware('throttle:10,1');
        Route::post('/contact', [PublicSiteController::class, 'submitContact'])->middleware('throttle:10,1');
    });

    // Authentication & OTP endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
        Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/me', [AuthController::class, 'me']);
            Route::post('/logout', [AuthController::class, 'logout']);
        });
    });

    // Super Admin Control Panel (/api/v1/super-admin/*)
    Route::middleware(['auth:sanctum', 'super_admin'])
        ->prefix('super-admin')
        ->group(function () {
            Route::get('/dashboard', [SuperAdminDashboardController::class, 'index']);

            Route::get('/applications', [InstitutionApplicationController::class, 'index']);
            Route::post('/applications/{id}/approve', [InstitutionApplicationController::class, 'approve']);
            Route::post('/applications/{id}/reject', [InstitutionApplicationController::class, 'reject']);

            Route::get('/institutions', [InstitutionAndSubscriptionController::class, 'institutions']);
            Route::patch('/institutions/{id}/status', [InstitutionAndSubscriptionController::class, 'updateInstitutionStatus']);
            Route::patch('/institutions/{id}/billing', [InstitutionAndSubscriptionController::class, 'updateInstitutionBilling']);

            Route::get('/plans', [InstitutionAndSubscriptionController::class, 'plans']);
            Route::post('/plans', [InstitutionAndSubscriptionController::class, 'storePlan']);
            Route::patch('/plans/{id}', [InstitutionAndSubscriptionController::class, 'updatePlan']);

            Route::get('/subscriptions', [InstitutionAndSubscriptionController::class, 'subscriptions']);
            Route::post('/subscriptions/{id}/extend', [InstitutionAndSubscriptionController::class, 'extendSubscription']);
            Route::patch('/subscriptions/{id}/status', [InstitutionAndSubscriptionController::class, 'toggleSubscriptionStatus']);

            Route::get('/payments', [PaymentVerificationController::class, 'index']);
            Route::post('/payments/{id}/approve', [PaymentVerificationController::class, 'approve']);
            Route::post('/payments/{id}/reject', [PaymentVerificationController::class, 'reject']);
            Route::get('/payments/{id}/proof', [PaymentVerificationController::class, 'downloadProof']);

            Route::get('/branding', [BrandingAndCmsController::class, 'showBranding']);
            Route::post('/branding', [BrandingAndCmsController::class, 'updateBranding']);

            Route::get('/cms/sections', [BrandingAndCmsController::class, 'listCmsSections']);
            Route::post('/cms/sections', [BrandingAndCmsController::class, 'upsertCmsSection']);
            Route::get('/cms/testimonials', [BrandingAndCmsController::class, 'testimonials']);
            Route::post('/cms/testimonials', [BrandingAndCmsController::class, 'storeTestimonial']);
            Route::get('/cms/inquiries', [BrandingAndCmsController::class, 'inquiries']);
            Route::patch('/cms/inquiries/{id}', [BrandingAndCmsController::class, 'updateInquiryStatus']);

            Route::get('/users', [OperationsController::class, 'users']);
            Route::patch('/users/{id}/toggle', [OperationsController::class, 'toggleUserStatus']);
            Route::get('/tickets', [OperationsController::class, 'tickets']);
            Route::post('/tickets/{id}/reply', [OperationsController::class, 'replyTicket']);
            Route::get('/announcements', [OperationsController::class, 'announcements']);
            Route::post('/announcements', [OperationsController::class, 'storeAnnouncement']);
            Route::get('/notifications', [OperationsController::class, 'notifications']);
            Route::get('/coupons', [OperationsController::class, 'coupons']);
            Route::post('/coupons', [OperationsController::class, 'storeCoupon']);
            Route::get('/audit-logs', [OperationsController::class, 'auditLogs']);
            Route::get('/settings', [OperationsController::class, 'settings']);
            Route::post('/settings', [OperationsController::class, 'updateSettings']);
            Route::post('/profile', [OperationsController::class, 'updateProfile']);
        });

    // Protected Tenant Workspace (/api/v1/app/{slug}/*)
    Route::middleware(['auth:sanctum', 'tenant', 'branch', 'subscription'])
        ->prefix('app/{slug}')
        ->group(function () {
            Route::get('/dashboard', [InstitutionDashboardController::class, 'index']);
            Route::post('/subscription/payments', [InstitutionDashboardController::class, 'submitRenewalPayment']);

            // Multi-Branch Management
            Route::get('/branches', [BranchAndAcademicController::class, 'branches']);
            Route::post('/branches', [BranchAndAcademicController::class, 'storeBranch']);
            Route::patch('/branches/{id}/toggle', [BranchAndAcademicController::class, 'toggleBranchStatus']);

            // Dual Academics & Custom Fields
            Route::get('/academics', [BranchAndAcademicController::class, 'academicsOverview']);
            Route::post('/academics/config', [BranchAndAcademicController::class, 'updateAcademicConfig']);
            Route::post('/academics/classes', [BranchAndAcademicController::class, 'storeClassAndSection']);
            Route::post('/academics/courses', [BranchAndAcademicController::class, 'storeCourseAndBatch']);
            Route::get('/custom-fields', [BranchAndAcademicController::class, 'customFields']);
            Route::post('/custom-fields', [BranchAndAcademicController::class, 'storeCustomField']);
            Route::patch('/custom-fields/{id}/toggle', [BranchAndAcademicController::class, 'toggleCustomField']);

            // Students, Siblings, Transfers & Bulk Import
            Route::get('/students', [StudentController::class, 'index']);
            Route::post('/students', [StudentController::class, 'store']);
            Route::get('/students/{id}', [StudentController::class, 'show']);
            Route::post('/students/{id}/transfer', [StudentController::class, 'transfer']);
            Route::post('/students/import-preview', [StudentController::class, 'bulkImportPreview']);
            Route::get('/parents/search', [StudentController::class, 'searchParents']);

            // Staff, HR & Individual Salaries
            Route::get('/employees', [EmployeeController::class, 'index']);
            Route::post('/employees', [EmployeeController::class, 'store']);
            Route::get('/employees/{id}', [EmployeeController::class, 'show']);
            Route::patch('/employees/{id}/lifecycle', [EmployeeController::class, 'updateLifecycle']);
            Route::post('/employees/{id}/salary-revisions', [EmployeeController::class, 'reviseSalary']);

            // Attendance & Leaves
            Route::get('/attendance', [AttendanceController::class, 'index']);
            Route::post('/attendance/bulk', [AttendanceController::class, 'markBulk']);
            Route::get('/leaves', [AttendanceController::class, 'leaves']);
            Route::post('/leaves', [AttendanceController::class, 'storeLeave']);
            Route::patch('/leaves/{id}/review', [AttendanceController::class, 'reviewLeave']);

            // Fee Management & Immutable Ledger
            Route::get('/fees/dashboard', [FeeManagementController::class, 'dashboard']);
            Route::get('/fees/invoices', [FeeManagementController::class, 'invoices']);
            Route::post('/fees/generate-monthly', [FeeManagementController::class, 'generateMonthly']);
            Route::post('/fees/invoices/{id}/collect', [FeeManagementController::class, 'collectPayment']);
            Route::post('/fees/payments/{id}/refund', [FeeManagementController::class, 'refund']);
            Route::get('/fees/ledger', [FeeManagementController::class, 'ledger']);

            // Salary & Payroll
            Route::get('/payrolls', [PayrollController::class, 'index']);
            Route::post('/payrolls/generate', [PayrollController::class, 'generateMonth']);
            Route::post('/payrolls/{id}/approve', [PayrollController::class, 'approve']);
            Route::post('/payrolls/{id}/pay', [PayrollController::class, 'markPaid']);
            Route::post('/payrolls/advances', [PayrollController::class, 'storeAdvance']);

            // Examinations, Question Bank & Bilingual Paper Generator
            Route::get('/exams', [ExamAndPaperController::class, 'exams']);
            Route::post('/exams', [ExamAndPaperController::class, 'storeExam']);
            Route::get('/questions', [ExamAndPaperController::class, 'questions']);
            Route::post('/questions', [ExamAndPaperController::class, 'storeQuestion']);
            Route::post('/papers/generate', [ExamAndPaperController::class, 'generatePaper']);
            Route::post('/exams/marks', [ExamAndPaperController::class, 'saveMarks']);

            // Timetable, Homework, Parent & Student Portals
            Route::get('/timetable', [TimetableAndPortalController::class, 'timetable']);
            Route::post('/timetable', [TimetableAndPortalController::class, 'storeTimetable']);
            Route::get('/homework', [TimetableAndPortalController::class, 'homework']);
            Route::post('/homework', [TimetableAndPortalController::class, 'storeHomework']);
            Route::post('/homework/{id}/submit', [TimetableAndPortalController::class, 'submitHomework']);
            Route::get('/parent/dashboard', [TimetableAndPortalController::class, 'parentDashboard']);
            Route::get('/student/dashboard', [TimetableAndPortalController::class, 'studentDashboard']);

            // Extended Operations, Reports & Settings
            Route::get('/operations/overview', [ExtendedOperationsController::class, 'overview']);
            Route::post('/operations/books', [ExtendedOperationsController::class, 'storeBook']);
            Route::post('/operations/inventory', [ExtendedOperationsController::class, 'storeInventory']);
            Route::post('/operations/transport', [ExtendedOperationsController::class, 'storeTransport']);
            Route::post('/operations/certificates', [ExtendedOperationsController::class, 'issueCertificate']);
            Route::post('/operations/notices', [ExtendedOperationsController::class, 'storeNotice']);
            Route::get('/reports/summary', [ExtendedOperationsController::class, 'reportsSummary']);
        });
});
