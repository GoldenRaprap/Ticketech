<?php

use App\Http\Controllers\AdminAuditLogController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminDepartmentCategoryController;
use App\Http\Controllers\AdminModerationController;
use App\Http\Controllers\AdminSlaSettingsController;
use App\Http\Controllers\AdminSystemSettingsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthenticatedSessionController;
use App\Http\Controllers\EmailVerificationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\KnowledgeArticleController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PublicImageController;
use App\Http\Controllers\StaffDashboardController;
use App\Http\Controllers\StaffNotificationController;
use App\Http\Controllers\StaffProfileController;
use App\Http\Controllers\StaffRegistrationController;
use App\Http\Controllers\StaffReportsController;
use App\Http\Controllers\StaffTicketController;
use App\Http\Controllers\TicketAttachmentPreviewController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

Route::get('/public-images/{path}', PublicImageController::class)
    ->where('path', '.*')
    ->name('public-images.show');

Route::middleware('redirect.workspace-users')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/Helpdesk', HomeController::class)->name('helpdesk');
    Route::middleware('knowledge-base-enabled')->group(function () {
        Route::get('/knowledge-base', [KnowledgeArticleController::class, 'publicIndex'])->name('knowledge-base');
        Route::post('/knowledge-base/recommendations', [KnowledgeArticleController::class, 'recommendations'])
            ->middleware('throttle:60,1')
            ->name('knowledge-base.recommendations');
        Route::get('/knowledge-base/{article:slug}', [KnowledgeArticleController::class, 'publicShow'])->name('knowledge-base.show');
        Route::post('/knowledge-base/{article:slug}/reviews', [KnowledgeArticleController::class, 'storeReview'])
            ->middleware('throttle:5,1')
            ->name('knowledge-base.reviews.store');
    });
});

Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
Route::post('/login/preview/{role}', [AuthenticatedSessionController::class, 'preview'])->where('role', 'staff|admin')->middleware('throttle:10,1')->name('login.preview');
Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');
Route::middleware('guest')->group(function () {
    Route::get('/register', [StaffRegistrationController::class, 'create'])->name('register');
    Route::post('/register', [StaffRegistrationController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
});
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
    Route::get('/staff/approval-pending', [StaffRegistrationController::class, 'approvalPending'])
        ->name('staff.approval.pending');
    Route::get('/staff/access-denied', [StaffRegistrationController::class, 'applicationDenied'])
        ->name('staff.application.denied');
});
Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
Route::get('/create-ticket', [TicketController::class, 'create'])->name('ticket.create');
Route::post('/create-ticket', [TicketController::class, 'store'])
    ->middleware(['ticket-submission-open', 'throttle:ticket-submission'])
    ->name('ticket.store');
Route::get('/ticket-submitted', [TicketController::class, 'submitted'])->name('ticket.submitted');
Route::get('/ticket-email/confirm/{submission}/{token}', [TicketController::class, 'confirmPendingEmail'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('ticket.email.confirm');
Route::post('/ticket-email/confirm/{submission}/{token}', [TicketController::class, 'completePendingSubmission'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('ticket.email.complete');
Route::get('/ticket-email/verify/{ticket:ticket_number}/{token}', [TicketController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('ticket.email.verify');
Route::get('/check-ticket', [TicketController::class, 'lookup'])->name('ticket.check');
Route::post('/check-ticket', [TicketController::class, 'show'])->middleware('throttle:10,1')->name('ticket.lookup');
Route::post('/check-ticket/download', [TicketController::class, 'downloadTicket'])->middleware('throttle:10,1')->name('ticket.download');
Route::post('/check-ticket/reply', [TicketController::class, 'reply'])
    ->middleware(['ticket-replies-enabled', 'throttle:10,1'])
    ->name('ticket.reply');
Route::post('/check-ticket/close', [TicketController::class, 'closeView'])->name('ticket.view.close');
Route::post('/ticket-attachments/{attachment}/download', [TicketController::class, 'download'])->middleware('throttle:15,1')->name('ticket.attachments.download');
Route::get('/ticket-attachments/{attachment}/preview', [TicketAttachmentPreviewController::class, 'requester'])->middleware('throttle:30,1')->name('ticket.attachments.preview');
Route::get('/ticket-attachments/{attachment}/public-preview', [TicketAttachmentPreviewController::class, 'publicPreview'])
    ->middleware(['signed', 'throttle:30,1'])
    ->name('ticket.attachments.public-preview');
Route::get('/ticket-attachments/{attachment}/public-download', [TicketAttachmentPreviewController::class, 'publicDownload'])
    ->middleware(['signed', 'throttle:15,1'])
    ->name('ticket.attachments.public-download');
Route::prefix('staff')->name('staff.')->group(function () {
    Route::middleware(['audit.activity', 'staff'])->group(function () {
        Route::get('/dashboard', StaffDashboardController::class)->name('dashboard');
        Route::get('/tickets/create', [StaffTicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [StaffTicketController::class, 'store'])->name('tickets.store');
        Route::get('/tickets', [StaffTicketController::class, 'index'])->name('tickets');
        Route::get('/tickets/{ticket:ticket_number}', [StaffTicketController::class, 'show'])->name('ticket-detail');
        Route::get('/tickets/{ticket:ticket_number}/updates', [StaffTicketController::class, 'updates'])->name('ticket-updates');
        Route::put('/tickets/{ticket:ticket_number}', [StaffTicketController::class, 'update'])->name('ticket-update');
        Route::post('/tickets/{ticket:ticket_number}/transfer', [StaffTicketController::class, 'transfer'])->name('ticket-transfer');
        Route::post('/tickets/{ticket:ticket_number}/comments', [StaffTicketController::class, 'comment'])->name('ticket-comments.store');
        Route::post('/tickets/{ticket:ticket_number}/misuse-reports', [StaffTicketController::class, 'reportClient'])->name('ticket-misuse-reports.store');
        Route::get('/tickets/{ticket:ticket_number}/attachments/{attachment}', [StaffTicketController::class, 'downloadAttachment'])->name('ticket-attachments.download');
        Route::get('/tickets/{ticket:ticket_number}/attachments/{attachment}/preview', [TicketAttachmentPreviewController::class, 'staff'])->middleware('throttle:30,1')->name('ticket-attachments.preview');

        Route::get('/reports', StaffReportsController::class)->name('reports');
        Route::get('/reports/insights/{insight}/tickets', [StaffReportsController::class, 'insightTickets'])->name('reports.insight-tickets');
        Route::get('/reports/export', [StaffReportsController::class, 'export'])->name('reports.export');
        Route::get('/notifications/updates', [StaffNotificationController::class, 'updates'])->name('notifications.updates');
        Route::get('/notifications', [StaffNotificationController::class, 'index'])->name('notifications');
        Route::patch('/notifications/read-all', [StaffNotificationController::class, 'markAllRead'])->name('notifications.read-all');
        Route::patch('/notifications/{notification}/read', [StaffNotificationController::class, 'markRead'])->name('notifications.read');
        Route::get('/profile', [StaffProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [StaffProfileController::class, 'update'])->name('profile.update');
    });
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'audit.activity'])->group(function () {
    Route::middleware('can:manage-user-access')->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::post('/users/{user}/approve', [AdminUserController::class, 'approve'])->name('users.approve');
        Route::post('/users/{user}/deny', [AdminUserController::class, 'deny'])->name('users.deny');
        Route::delete('/users/{user}/denied-unverified-application', [AdminUserController::class, 'removeDeniedUnverifiedApplication'])
            ->name('users.denied-unverified-application.destroy');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateAdministrativeStatus'])
            ->name('users.status.update');
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])
            ->middleware('can:manage-user-roles')
            ->name('users.role.update');
    });
});

Route::prefix('admin')->name('admin.')->middleware(['audit.activity', 'admin'])->group(function () {
    Route::get('/dashboard', AdminDashboardController::class)->name('dashboard');
    Route::post('/users/{user}/registration-block', [AdminUserController::class, 'blockDeniedApplicationRegistrationEmail'])
        ->name('users.registration-block.store');
    Route::patch('/users/registration-blocks/{staffRegistrationBlock}/clear', [AdminUserController::class, 'clearRegistrationBlock'])
        ->name('users.registration-blocks.clear');
    Route::get('/moderation', [AdminModerationController::class, 'index'])->name('moderation');
    Route::post('/moderation/phrases', [AdminModerationController::class, 'storePhrase'])->name('moderation.phrases.store');
    Route::put('/moderation/phrases/{phrase}', [AdminModerationController::class, 'updatePhrase'])->name('moderation.phrases.update');
    Route::patch('/moderation/phrases/{phrase}/activation', [AdminModerationController::class, 'togglePhrase'])->name('moderation.phrases.activation');
    Route::post('/moderation/phrase-suggestions/{suggestion}/approve', [AdminModerationController::class, 'approvePhraseSuggestion'])
        ->name('moderation.phrase-suggestions.approve');
    Route::post('/moderation/phrase-suggestions/{suggestion}/dismiss', [AdminModerationController::class, 'dismissPhraseSuggestion'])
        ->name('moderation.phrase-suggestions.dismiss');
    Route::patch('/moderation/reports/{report}/review', [AdminModerationController::class, 'review'])->name('moderation.review');
    Route::patch('/moderation/clients/{clientModeration}/clear', [AdminModerationController::class, 'clear'])->name('moderation.clear');
    Route::get('/knowledge-base', [KnowledgeArticleController::class, 'index'])->name('knowledge-base');
    Route::put('/knowledge-base/review-settings', [KnowledgeArticleController::class, 'updateReviewSettings'])->name('knowledge-base.review-settings');
    Route::post('/knowledge-base/generate-suggestions', [KnowledgeArticleController::class, 'generateSuggestions'])->name('knowledge-base.generate-suggestions');
    Route::post('/knowledge-base/suggestions/{suggestion}/approve', [KnowledgeArticleController::class, 'approveSuggestion'])->name('knowledge-base.suggestions.approve');
    Route::post('/knowledge-base/suggestions/{suggestion}/dismiss', [KnowledgeArticleController::class, 'dismissSuggestion'])->name('knowledge-base.suggestions.dismiss');
    Route::get('/knowledge-base/create', [KnowledgeArticleController::class, 'create'])->name('knowledge-base.create');
    Route::post('/knowledge-base', [KnowledgeArticleController::class, 'store'])->name('knowledge-base.store');
    Route::get('/knowledge-base/{article}/edit', [KnowledgeArticleController::class, 'edit'])->name('knowledge-base.edit');
    Route::put('/knowledge-base/{article}', [KnowledgeArticleController::class, 'update'])->name('knowledge-base.update');
    Route::delete('/knowledge-base/{article}', [KnowledgeArticleController::class, 'destroy'])->name('knowledge-base.destroy');
    Route::get('/sla-settings', [AdminSlaSettingsController::class, 'index'])->name('sla-settings');
    Route::put('/sla-settings', [AdminSlaSettingsController::class, 'update'])->name('sla-settings.update');
    Route::put('/sla-settings/rescue-policy', [AdminSlaSettingsController::class, 'updateRescuePolicy'])
        ->name('sla-settings.rescue-policy.update');
    Route::put('/sla-settings/priority-keywords', [AdminSlaSettingsController::class, 'updatePriorityKeywords'])
        ->name('sla-settings.priority-keywords.update');
    Route::get('/reports/staff-performance/export', [StaffReportsController::class, 'exportStaffPerformance'])->name('reports.staff-performance.export');
    Route::post('/sla-settings/departments', [AdminDepartmentCategoryController::class, 'storeDepartment'])->name('sla-settings.departments.store');
    Route::patch('/sla-settings/departments/{department}/activation', [AdminDepartmentCategoryController::class, 'toggleDepartment'])->name('sla-settings.departments.toggle');
    Route::post('/sla-settings/categories', [AdminDepartmentCategoryController::class, 'storeCategory'])->name('sla-settings.categories.store');
    Route::post('/sla-settings/category-suggestions', [AdminDepartmentCategoryController::class, 'createCategoryFromSuggestion'])
        ->name('sla-settings.category-suggestions.store');
    Route::patch('/sla-settings/categories/{category}/keywords/approve', [AdminDepartmentCategoryController::class, 'approveCategoryKeyword'])
        ->name('sla-settings.categories.keywords.approve');
    Route::patch('/sla-settings/categories/{category}/department', [AdminDepartmentCategoryController::class, 'updateCategoryDepartment'])
        ->name('sla-settings.categories.department.update');
    Route::patch('/sla-settings/categories/{category}/activation', [AdminDepartmentCategoryController::class, 'toggleCategory'])->name('sla-settings.categories.toggle');
    Route::get('/audit-logs/export', [AdminAuditLogController::class, 'export'])->name('audit-logs.export');
    Route::get('/audit-logs', AdminAuditLogController::class)->name('audit-logs');
    Route::get('/system-settings', [AdminSystemSettingsController::class, 'index'])->name('system-settings');
    Route::put('/system-settings', [AdminSystemSettingsController::class, 'update'])->name('system-settings.update');
    Route::put('/system-settings/turnstile', [AdminSystemSettingsController::class, 'updateTurnstileSettings'])
        ->name('system-settings.turnstile.update');
    Route::put('/system-settings/business-hours', [AdminSystemSettingsController::class, 'updateBusinessHours'])
        ->name('system-settings.business-hours.update');
    Route::put('/system-settings/ticket-submission', [AdminSystemSettingsController::class, 'updateTicketSubmission'])
        ->name('system-settings.ticket-submission.update');
    Route::put('/system-settings/knowledge-base', [AdminSystemSettingsController::class, 'updateKnowledgeBaseAvailability'])
        ->name('system-settings.knowledge-base.update');
    Route::put('/system-settings/ticket-replies', [AdminSystemSettingsController::class, 'updateTicketRepliesAvailability'])
        ->name('system-settings.ticket-replies.update');
    Route::put('/system-settings/ticket-retention', [AdminSystemSettingsController::class, 'updateTicketRetention'])
        ->name('system-settings.ticket-retention.update');
    Route::post('/system-settings/ticket-retention/run', [AdminSystemSettingsController::class, 'runTicketRetention'])
        ->name('system-settings.ticket-retention.run');
    Route::post('/system-settings/operations-backup/run', [AdminSystemSettingsController::class, 'runDatabaseBackup'])
        ->name('system-settings.operations-backup.run');
    Route::get('/system-settings/operations-backup/download', [AdminSystemSettingsController::class, 'downloadDatabaseBackup'])
        ->name('system-settings.operations-backup.download');
    Route::get('/system-settings/operations-backups/{filename}/download', [AdminSystemSettingsController::class, 'downloadDatabaseBackupFile'])
        ->where('filename', '[A-Za-z0-9._-]+')
        ->name('system-settings.operations-backups.download');
    Route::get('/system-settings/application-log/download', [AdminSystemSettingsController::class, 'downloadApplicationLog'])
        ->name('system-settings.application-log.download');
    Route::post('/system-settings/failed-jobs/retry-all', [AdminSystemSettingsController::class, 'retryAllFailedJobs'])
        ->name('system-settings.failed-jobs.retry-all');
    Route::delete('/system-settings/failed-jobs/clear-all', [AdminSystemSettingsController::class, 'clearAllFailedJobs'])
        ->name('system-settings.failed-jobs.clear-all');
    Route::post('/system-settings/failed-jobs/{failedJob}/retry', [AdminSystemSettingsController::class, 'retryFailedJob'])
        ->name('system-settings.failed-jobs.retry');
    Route::delete('/system-settings/failed-jobs/{failedJob}', [AdminSystemSettingsController::class, 'clearFailedJob'])
        ->name('system-settings.failed-jobs.clear');
});
