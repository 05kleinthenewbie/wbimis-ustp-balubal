<?php

use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\IctSupport\ClosedRequestController;
use App\Http\Controllers\IctSupport\IctDashboardController;
use App\Http\Controllers\IctSupport\IctSupportReportController;
use App\Http\Controllers\IctSupport\IncomingRequestController;
use App\Http\Controllers\IctSupport\JobRequestController;
use App\Http\Controllers\IctSupport\PriorityEvaluationController;
use App\Http\Controllers\IctSupport\RepairApprovalController;
use App\Http\Controllers\IctSupport\StaffAssignmentController;
use App\Http\Controllers\IctSupport\TechnicalReportController;
use App\Http\Controllers\IctSupport\TechnicalServiceController;
use App\Http\Controllers\IctSupport\VerificationFeedbackController;
use App\Http\Controllers\IncidentReportController;
use App\Http\Controllers\InventoryItemController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RegisterOtpController;
use App\Http\Controllers\RegistrationValidationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\StudentApprovalController;
use App\Http\Controllers\StudentLoginController;
use App\Http\Controllers\StudentPasswordResetLinkController;
use App\Http\Controllers\StudentVerificationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Fortify\Features;

Route::get('/health', fn () => response()->json(['ok' => true]))->name('health');

Route::inertia('/', 'welcome')->name('home');

Route::inertia('/terms', 'terms')->name('terms');
Route::inertia('/privacy-policy', 'privacy-policy')->name('privacy');
Route::inertia('/data-privacy', 'data-privacy')->name('data-privacy');
Route::inertia('/acceptable-use', 'acceptable-use')->name('acceptable-use');

Route::inertia('approval-pending', 'approval-pending')
    ->middleware('auth')
    ->name('approval.pending');

Route::middleware('guest')->group(function () {
    Route::get('/faculty/login', fn () => Inertia::render('auth/faculty-login', [
        'canResetPassword' => Features::enabled(Features::resetPasswords()),
        'status' => session('status'),
    ]))->name('faculty.login');
    Route::get('/admin/login', fn () => Inertia::render('auth/login', [
        'canResetPassword' => Features::enabled(Features::resetPasswords()),
        'status' => session('status'),
        'portal' => 'admin',
    ]))->name('admin.login');
    Route::get('/student/login', [StudentLoginController::class, 'create'])->name('student.login');
    Route::post('/student/login', [StudentLoginController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('student.authenticate');
    Route::get('/student/forgot-password', [StudentPasswordResetLinkController::class, 'create'])
        ->name('student.password.request');
    Route::post('/student/forgot-password', [StudentPasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('student.password.email');
    Route::post('/register/validate', RegistrationValidationController::class)
        ->middleware('throttle:20,1')
        ->name('register.validate');
    Route::get('/register/otp', [RegisterOtpController::class, 'show'])->name('register.otp.show');
    Route::post('/register/otp', [RegisterOtpController::class, 'verify'])->name('register.otp.verify');
    Route::post('/register/otp/resend', [RegisterOtpController::class, 'resend'])->name('register.otp.resend');
});

Route::middleware(['auth', 'verified', 'approved'])->group(function () {
    Route::get('students/approvals', [StudentApprovalController::class, 'index'])->name('students.approvals');
    Route::patch('students/approvals/bulk-decision', [StudentApprovalController::class, 'bulk'])->name('students.bulk-decision');
    Route::patch('students/{user}/decision', [StudentApprovalController::class, 'decide'])->name('students.decision');
    Route::get('students/{user}/documents/{type}', [StudentApprovalController::class, 'document'])->name('students.document');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::prefix('ict-support')->name('ict-support.')->group(function () {
        Route::get('dashboard', IctDashboardController::class)->name('dashboard');

        Route::get('requests', [JobRequestController::class, 'index'])->name('requests.index');
        Route::get('requests/create', [JobRequestController::class, 'create'])->name('requests.create');
        Route::post('requests', [JobRequestController::class, 'store'])->middleware('throttle:60,1')->name('requests.store');
        Route::get('requests/{jobRequest}', [JobRequestController::class, 'show'])->name('requests.show');
        Route::get('requests/{jobRequest}/print', [JobRequestController::class, 'print'])->name('requests.print');
        Route::post('requests/{jobRequest}/resubmit', [JobRequestController::class, 'resubmit'])->name('requests.resubmit');
        Route::patch('requests/{jobRequest}/remote-permission', [JobRequestController::class, 'remotePermission'])->name('requests.remote-permission');
        Route::get('requests/{jobRequest}/attachments/{attachment}', [JobRequestController::class, 'downloadAttachment'])->name('requests.attachments.download');

        Route::get('incoming', [IncomingRequestController::class, 'index'])->name('incoming.index');
        Route::post('incoming/{jobRequest}/acknowledge', [IncomingRequestController::class, 'acknowledge'])->name('incoming.acknowledge');
        Route::post('incoming/{jobRequest}/request-info', [IncomingRequestController::class, 'requestInfo'])->name('incoming.request-info');
        Route::post('incoming/{jobRequest}/reject', [IncomingRequestController::class, 'reject'])->name('incoming.reject');

        Route::get('priority-evaluation', [PriorityEvaluationController::class, 'index'])->name('priority-evaluation.index');
        Route::post('priority-evaluation/{jobRequest}', [PriorityEvaluationController::class, 'evaluate'])->name('priority-evaluation.evaluate');

        Route::get('staff-assignment', [StaffAssignmentController::class, 'index'])->name('staff-assignment.index');
        Route::post('staff-assignment/{jobRequest}', [StaffAssignmentController::class, 'assign'])->name('staff-assignment.assign');

        Route::get('technical-services', [TechnicalServiceController::class, 'index'])->name('technical-services.index');
        Route::get('technical-services/{jobRequest}', [TechnicalServiceController::class, 'show'])->name('technical-services.show');
        Route::post('technical-services/{jobRequest}/accept', [TechnicalServiceController::class, 'accept'])->name('technical-services.accept');
        Route::post('technical-services/{jobRequest}/logs', [TechnicalServiceController::class, 'logService'])->name('technical-services.logs.store');
        Route::post('technical-services/{jobRequest}/equipment', [TechnicalServiceController::class, 'linkEquipment'])->name('technical-services.equipment.link');
        Route::patch('technical-services/{jobRequest}/equipment/{inventoryItem}/condition', [TechnicalServiceController::class, 'updateEquipmentCondition'])->name('technical-services.equipment.condition');
        Route::post('technical-services/{jobRequest}/replacement', [TechnicalServiceController::class, 'issueReplacement'])->name('technical-services.replacement.store');
        Route::post('technical-services/{jobRequest}/complete', [TechnicalServiceController::class, 'complete'])->name('technical-services.complete');

        Route::get('technical-reports', [TechnicalReportController::class, 'index'])->name('technical-reports.index');
        Route::get('technical-reports/{technicalReport}', [TechnicalReportController::class, 'show'])->name('technical-reports.show');
        Route::post('requests/{jobRequest}/technical-reports', [TechnicalReportController::class, 'store'])->name('technical-reports.store');

        Route::get('repair-approvals', [RepairApprovalController::class, 'index'])->name('repair-approvals.index');
        Route::post('repair-approvals/{technicalReport}/review', [RepairApprovalController::class, 'review'])->name('repair-approvals.review');

        Route::get('verification-feedback', [VerificationFeedbackController::class, 'index'])->name('verification-feedback.index');
        Route::post('verification-feedback/{jobRequest}', [VerificationFeedbackController::class, 'verify'])->name('verification-feedback.verify');
        Route::post('requests/{jobRequest}/close', [VerificationFeedbackController::class, 'close'])->name('requests.close');

        Route::get('closed', [ClosedRequestController::class, 'index'])->name('closed.index');

        Route::get('reports', [IctSupportReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export', [IctSupportReportController::class, 'export'])->middleware('throttle:30,1')->name('reports.export');
        Route::get('reports/print', [IctSupportReportController::class, 'print'])->middleware('throttle:30,1')->name('reports.print');
    });
    Route::get('bookings/approvals', [BookingController::class, 'approvals'])->name('bookings.approvals');
    Route::resource('bookings', BookingController::class)->except(['edit', 'destroy']);
    Route::resource('facilities', FacilityController::class)->except(['show']);
    Route::resource('incidents', IncidentReportController::class)->except(['edit', 'destroy']);
    Route::get('inventory/expirations', [InventoryItemController::class, 'expirations'])->name('inventory.expirations');
    Route::get('inventory/defective', [InventoryItemController::class, 'defective'])->name('inventory.defective-index');
    Route::get('inventory/under-repair', [InventoryItemController::class, 'underRepair'])->name('inventory.under-repair-index');
    Route::resource('inventory', InventoryItemController::class);
    Route::get('inventory/{id}/qr', [InventoryItemController::class, 'qr'])->name('inventory.qr');
    Route::post('inventory/{id}/defective', [InventoryItemController::class, 'flagDefective'])->name('inventory.defective.store');
    Route::patch('inventory/{id}/mark-disposal', [InventoryItemController::class, 'markDisposal'])->name('inventory.mark-disposal');
    Route::patch('inventory/{id}/defective/{defectiveId}', [InventoryItemController::class, 'updateRepairStatus'])->name('inventory.defective.update');
    Route::get('incidents/{incident}/attachments/{attachment}', [IncidentReportController::class, 'downloadAttachment'])->name('incidents.attachments.download');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    Route::get('users/approvals', [UserController::class, 'approvals'])->name('users.approvals');
    Route::patch('users/approvals/bulk-decision', [UserController::class, 'bulk'])->name('users.bulk-decision');
    Route::patch('users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
    Route::patch('users/{user}/reject', [UserController::class, 'reject'])->name('users.reject');
    Route::patch('users/{user}/revoke-approval', [UserController::class, 'revokeApproval'])->name('users.revoke-approval');
    Route::resource('users', UserController::class)->only(['index', 'store', 'update']);

    Route::prefix('admin/settings')->name('admin.settings.')->group(function () {
        Route::get('/', [SystemSettingsController::class, 'index'])->name('index');
        Route::put('ict-support', [SystemSettingsController::class, 'updateIctSupport'])->name('ict-support.update');
        Route::post('service-categories', [SystemSettingsController::class, 'storeServiceCategory'])->name('service-categories.store');
        Route::put('service-categories/{category}', [SystemSettingsController::class, 'updateServiceCategory'])->name('service-categories.update');
        Route::delete('service-categories/{category}', [SystemSettingsController::class, 'destroyServiceCategory'])->name('service-categories.destroy');
        Route::post('service-types', [SystemSettingsController::class, 'storeServiceType'])->name('service-types.store');
        Route::put('service-types/{serviceType}', [SystemSettingsController::class, 'updateServiceType'])->name('service-types.update');
        Route::delete('service-types/{serviceType}', [SystemSettingsController::class, 'destroyServiceType'])->name('service-types.destroy');
        Route::post('campuses', [SystemSettingsController::class, 'storeCampus'])->name('campuses.store');
        Route::put('campuses/{campus}', [SystemSettingsController::class, 'updateCampus'])->name('campuses.update');
        Route::delete('campuses/{campus}', [SystemSettingsController::class, 'destroyCampus'])->name('campuses.destroy');
        Route::post('programs', [SystemSettingsController::class, 'storeProgram'])->name('programs.store');
        Route::put('programs/{program}', [SystemSettingsController::class, 'updateProgram'])->name('programs.update');
        Route::delete('programs/{program}', [SystemSettingsController::class, 'destroyProgram'])->name('programs.destroy');
        Route::post('departments', [SystemSettingsController::class, 'storeDepartment'])->name('departments.store');
        Route::put('departments/{department}', [SystemSettingsController::class, 'updateDepartment'])->name('departments.update');
        Route::delete('departments/{department}', [SystemSettingsController::class, 'destroyDepartment'])->name('departments.destroy');
    });
});

require __DIR__.'/settings.php';

Route::middleware('auth')->prefix('student/verification')->name('student.verification.')->group(function () {
    Route::get('/', [StudentVerificationController::class, 'show'])->name('show');
    Route::post('/', [StudentVerificationController::class, 'store'])->middleware('throttle:5,1')->name('store');
    Route::get('documents/{type}', [StudentVerificationController::class, 'document'])->name('document');
    Route::post('email', [StudentVerificationController::class, 'sendEmail'])->middleware('throttle:3,1')->name('send-email');
    Route::get('email/{id}/{hash}', [StudentVerificationController::class, 'verifyEmail'])->middleware(['signed', 'throttle:6,1'])->name('verify-email');
});
