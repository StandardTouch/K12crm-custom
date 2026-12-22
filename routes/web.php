<?php

use App\Http\Controllers\AiController;
use App\Http\Controllers\AiSalesController;
use App\Http\Controllers\AuthController;
use App\Http\Middleware\EnsureDemoSchool;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\FeeItemController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\InvoiceMessageController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\IntegrationsController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\ParentController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\DocumentExpiryController;
use App\Http\Controllers\AdmissionStageController;
use App\Http\Controllers\DepositRuleController;
use App\Http\Controllers\SectionController;
use App\Http\Controllers\ApplicationExportController;
use App\Http\Controllers\AppointmentCalendarController;
use App\Http\Controllers\OfferConditionController;
use App\Http\Controllers\ParentRecoveryController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\AttributionController;
use App\Http\Controllers\AudienceController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\PhoneMenuController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\CorrectionRequestController;
use App\Http\Controllers\ParentCorrectionController;
use App\Http\Controllers\PublicReferenceController;
use App\Http\Controllers\ReferenceController;
use App\Http\Controllers\DocumentFileController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventKioskController;
use App\Http\Controllers\PublicInquiryController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportScheduleController;
use App\Http\Controllers\SeatController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SensitiveAccessController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffInviteController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SupportTicketParentController;
use App\Http\Controllers\ReenrolmentController;
use App\Http\Controllers\RegistrationChecklistController;
use App\Http\Controllers\AdmissionQueueController;
use App\Http\Controllers\ReenrolmentParentController;
use App\Http\Controllers\ParentPagesController;
use App\Http\Controllers\AlumniController;
use App\Http\Controllers\ForecastAccuracyController;
use App\Http\Controllers\CalendarConnectionController;
use App\Http\Controllers\CalendarWebhookController;
use App\Http\Controllers\VoiceAgentController;
use App\Http\Controllers\AlumniEventController;
use App\Http\Controllers\PublicAlumniRsvpController;
use App\Http\Controllers\SavedReplyController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\CurriculumController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ResponseRulesController;
use App\Http\Controllers\AssignmentRuleController;
use App\Http\Controllers\DuplicateController;
use App\Http\Controllers\FeeRulesController;
use App\Http\Controllers\RubricController;
use App\Http\Controllers\CapacityController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\ReportBuilderController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\ShellController;
use App\Http\Middleware\EnsureCrmEnabled;
use App\Http\Middleware\EnsureSisEnabled;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\SetPublicSchool;
use App\Http\Controllers\Platform\SchoolsController as PlatformSchoolsController;
use App\Models\Appointment;
use App\Models\Application;
use App\Models\Document;
use App\Models\Offer;
use App\Models\Task;
use Illuminate\Support\Facades\Route;

// Staff sign-in, MFA, password reset and sign-out are provided by Fortify.
Route::post('/locale/{locale}', [AuthController::class, 'setLocale']);

// Staff invite links. No login: the token is the key.
Route::middleware(['guest:web', 'throttle:20,1'])->group(function () {
    Route::get('/invite/{token}', [StaffInviteController::class, 'show'])->where('token', '[A-Za-z0-9]{64}');
    Route::post('/invite/{token}', [StaffInviteController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}');
});

// Public school pages (no login). The school comes from the URL slug.
Route::prefix('s/{school}')->middleware([SetPublicSchool::class, EnsureCrmEnabled::class])->group(function () {
    Route::get('/apply', [PublicInquiryController::class, 'show']);
    Route::post('/apply', [PublicInquiryController::class, 'store'])->middleware('throttle:public-apply');
    Route::get('/appointments/{appointment}/calendar.ics', [AppointmentCalendarController::class, 'show'])->middleware('signed')->name('appointments.calendar');
    Route::get('/references/{token}', [PublicReferenceController::class, 'show']);
    Route::post('/references/{token}', [PublicReferenceController::class, 'submit'])->middleware('throttle:public-form');
    Route::get('/event/{code}', [EventKioskController::class, 'show']);
    Route::get('/event/{code}/manifest.webmanifest', [EventKioskController::class, 'manifest']);
    Route::post('/event/{code}', [EventKioskController::class, 'store'])->middleware('throttle:kiosk-capture');
    Route::post('/event/{code}/leave', [EventKioskController::class, 'leave'])->middleware('throttle:kiosk-pin');
    Route::get('/alumni/rsvp/{token}', [PublicAlumniRsvpController::class, 'show']);
    Route::post('/alumni/rsvp/{token}', [PublicAlumniRsvpController::class, 'submit'])->middleware('throttle:public-form');
    Route::post('/assistant', [AiController::class, 'publicAsk'])->middleware('throttle:public-assistant');
    // Provider webhooks. Verified by signature or handshake, not by login.
    Route::get('/hooks/meta-leads', [WebhookController::class, 'metaLeadsVerify']);
    Route::post('/hooks/meta-leads', [WebhookController::class, 'metaLeads']);
    Route::post('/hooks/google-leads', [WebhookController::class, 'googleLeads']);
    Route::post('/hooks/social-leads/{provider}', [WebhookController::class, 'socialLeads']);
    Route::post('/hooks/telephony', [WebhookController::class, 'telephony']);
    Route::get('/hooks/messenger', [WebhookController::class, 'messengerVerify']);
    Route::post('/hooks/messenger', [WebhookController::class, 'messenger']);
    Route::get('/hooks/meta-whatsapp', [WebhookController::class, 'whatsappVerify']);
    Route::post('/hooks/meta-whatsapp', [WebhookController::class, 'whatsapp']);
    Route::post('/hooks/google-calendar', [CalendarWebhookController::class, 'google']);
    Route::post('/hooks/microsoft-calendar', [CalendarWebhookController::class, 'microsoft']);
    Route::post('/hooks/voice-agent', [VoiceAgentController::class, 'webhook']);
});

// Phase 5 (SIS) route files: routes/sis/{staff,parent,student}/*.php, loaded in sorted order.
$sisRouteFiles = function (string $area): array {
    $files = glob(base_path("routes/sis/$area/*.php")) ?: [];
    sort($files);

    return $files;
};

// Parent portal login. Guard: parent.
Route::get('/parent/login', [AuthController::class, 'showParentLogin'])->name('parent.login');
Route::post('/parent/login', [AuthController::class, 'parentLogin']);
Route::post('/parent/logout', [AuthController::class, 'parentLogout']);
Route::get('/parent/forgot', [ParentRecoveryController::class, 'showForgot']);
Route::post('/parent/forgot', [ParentRecoveryController::class, 'forgot']);

// Invite and reset links name the school. No CRM switch: SIS-only schools need them too.
Route::prefix('parent/s/{school}')->middleware(SetPublicSchool::class)->group(function () {
    Route::get('/invite/{guardian}', [\App\Http\Controllers\ParentInviteController::class, 'show'])->whereNumber('guardian')->middleware('signed')->name('parent.invite.show');
    Route::post('/invite/{guardian}', [\App\Http\Controllers\ParentInviteController::class, 'accept'])->whereNumber('guardian')->middleware(['signed', 'throttle:10,1']);
    Route::get('/reset/{token}', [ParentRecoveryController::class, 'showReset'])->name('parent.reset.show');
    Route::post('/reset', [ParentRecoveryController::class, 'reset'])->middleware('throttle:10,1')->name('parent.reset');
});

Route::middleware('auth:parent')->prefix('parent')->group(function () use ($sisRouteFiles) {
    Route::get('/', [ParentController::class, 'dashboard']);
    Route::get('/children/{student}/apply', [ParentController::class, 'newApplication']);
    Route::post('/children/{student}/draft', [ParentController::class, 'saveDraft']);
    Route::post('/children/{student}/submit', [ParentController::class, 'submit']);
    Route::post('/documents/{document}/upload', [ParentController::class, 'upload']);
    Route::post('/corrections/{correction}', [ParentCorrectionController::class, 'resubmit']);
    Route::get('/payments/{payment}/receipt.pdf', [ReceiptController::class, 'parent']);
    Route::get('/statement.pdf', [StatementController::class, 'parent']);
    Route::post('/applications/{application}/book', [ParentController::class, 'book']);
    Route::post('/offers/{offer}/respond', [ParentController::class, 'acceptOffer']);
    Route::get('/invoices/{invoice}/pay', [ParentController::class, 'checkout']);
    Route::post('/invoices/{invoice}/pay', [ParentController::class, 'pay']);
    Route::get('/invoices/{invoice}/pdf', [ParentController::class, 'invoicePdf']);
    Route::get('/invoices/{invoice}/hyperpay-return', [ParentController::class, 'hyperPayReturn']);
    Route::post('/messages', [ParentController::class, 'message']);
    Route::post('/children', [ParentController::class, 'addChild'])->middleware('throttle:10,1');
    Route::get('/reenrolment', [ParentPagesController::class, 'reenrolment']);
    Route::get('/fees', [ParentPagesController::class, 'fees']);
    Route::get('/preferences', [ParentPagesController::class, 'preferences']);
    Route::post('/preferences', [ParentPagesController::class, 'savePreferences']);
    Route::get('/password', [ParentPagesController::class, 'password']);
    Route::post('/password', [ParentPagesController::class, 'savePassword']);
    Route::get('/support', [ParentPagesController::class, 'tickets']);
    Route::post('/reenrolment/{record}/confirm', [ReenrolmentParentController::class, 'confirm']);
    Route::post('/reenrolment/{record}/not-returning', [ReenrolmentParentController::class, 'notReturning']);
    Route::post('/tickets', [SupportTicketParentController::class, 'store']);
    Route::post('/tickets/{ticket}/reply', [SupportTicketParentController::class, 'reply']);
    Route::post('/tickets/{ticket}/survey', [SupportTicketParentController::class, 'survey']);

    // SIS parent pages: routes/sis/parent/*.php, under /parent/sis, named parent.sis.*
    foreach ($sisRouteFiles('parent') as $file) {
        Route::prefix('sis')->name('parent.sis.')->middleware(EnsureSisEnabled::class)->group($file);
    }
});

// SIS student pages (portal guard comes in a later lane): routes/sis/student/*.php, under /student, named student.*
foreach ($sisRouteFiles('student') as $file) {
    Route::prefix('student')->name('student.')->group($file);
}

// StandardTouch platform admin (SaaS operator). Not under any school prefix. Super admin flag only.
Route::middleware(['auth:web', EnsureSuperAdmin::class])->prefix('platform')->group(function () {
    Route::get('/', \App\Http\Controllers\Platform\HomeController::class)->name('platform.home');
    Route::get('/schools', [PlatformSchoolsController::class, 'index'])->name('platform.schools.index');
    Route::get('/schools/new', [PlatformSchoolsController::class, 'create'])->name('platform.schools.new');
    Route::post('/schools', [PlatformSchoolsController::class, 'store'])->name('platform.schools.store');
    Route::get('/schools/{schoolId}', [PlatformSchoolsController::class, 'show'])->whereNumber('schoolId')->name('platform.schools.show');
    Route::patch('/schools/{schoolId}', [PlatformSchoolsController::class, 'update'])->whereNumber('schoolId')->name('platform.schools.update');
    Route::post('/schools/{schoolId}/suspend', [PlatformSchoolsController::class, 'suspend'])->whereNumber('schoolId')->name('platform.schools.suspend');
    Route::post('/schools/{schoolId}/reactivate', [PlatformSchoolsController::class, 'reactivate'])->whereNumber('schoolId')->name('platform.schools.reactivate');
    Route::post('/schools/{schoolId}/demo-flag', [PlatformSchoolsController::class, 'setDemo'])->whereNumber('schoolId')->name('platform.schools.demoFlag');
    Route::get('/groups', [\App\Http\Controllers\Platform\GroupsController::class, 'index'])->name('platform.groups.index');
    Route::post('/groups', [\App\Http\Controllers\Platform\GroupsController::class, 'store'])->name('platform.groups.store');
    Route::get('/groups/{group}', [\App\Http\Controllers\Platform\GroupsController::class, 'show'])->whereNumber('group')->name('platform.groups.show');
    Route::patch('/groups/{group}', [\App\Http\Controllers\Platform\GroupsController::class, 'update'])->whereNumber('group')->name('platform.groups.update');
    Route::post('/groups/{group}/delete', [\App\Http\Controllers\Platform\GroupsController::class, 'destroy'])->whereNumber('group')->name('platform.groups.destroy');
    Route::post('/groups/{group}/admins', [\App\Http\Controllers\Platform\GroupsController::class, 'addAdmin'])->whereNumber('group')->name('platform.groups.admins.add');
    Route::post('/groups/{group}/admins/{user}/remove', [\App\Http\Controllers\Platform\GroupsController::class, 'removeAdmin'])->whereNumber(['group', 'user'])->name('platform.groups.admins.remove');
    Route::post('/schools/{schoolId}/sis', [PlatformSchoolsController::class, 'toggle'])->name('platform.schools.sis');
    Route::post('/schools/{schoolId}/crm', [PlatformSchoolsController::class, 'toggleCrm'])->name('platform.schools.crm');
    Route::post('/schools/{schoolId}/plan', [PlatformSchoolsController::class, 'setPlan'])->name('platform.schools.plan');
    Route::post('/schools/{schoolId}/sis-demo', [PlatformSchoolsController::class, 'loadDemo'])->name('platform.schools.demo');
    Route::get('/schools/{schoolId}/hermes', [\App\Http\Controllers\Platform\HermesController::class, 'show'])->whereNumber('schoolId')->name('platform.schools.hermes');
    Route::post('/schools/{schoolId}/hermes', [\App\Http\Controllers\Platform\HermesController::class, 'save'])->whereNumber('schoolId');
    Route::post('/schools/{schoolId}/hermes/provision', [\App\Http\Controllers\Platform\HermesController::class, 'provision'])->whereNumber('schoolId');
    Route::post('/schools/{schoolId}/enter', [PlatformSchoolsController::class, 'enter'])->name('platform.schools.enter');
    Route::post('/schools/{schoolId}/invites/{invitationId}/resend', [PlatformSchoolsController::class, 'resendInvite'])->whereNumber(['schoolId', 'invitationId'])->name('platform.schools.invite.resend');
    Route::post('/schools/{schoolId}/delete', [PlatformSchoolsController::class, 'destroy'])->name('platform.schools.destroy');
    Route::post('/users/orphans/delete', [PlatformSchoolsController::class, 'destroyOrphans'])->name('platform.users.orphans.delete');
    Route::post('/exit', [PlatformSchoolsController::class, 'exit'])->name('platform.exit');
    Route::get('/email', [\App\Http\Controllers\Platform\EmailController::class, 'index'])->name('platform.email');
    Route::post('/email', [\App\Http\Controllers\Platform\EmailController::class, 'save'])->middleware('throttle:20,1');
    Route::delete('/email', [\App\Http\Controllers\Platform\EmailController::class, 'destroy']);
    Route::post('/email/test', [\App\Http\Controllers\Platform\EmailController::class, 'test'])->middleware('throttle:5,1');
    Route::get('/audit', [\App\Http\Controllers\Platform\AuditController::class, 'index'])->name('platform.audit');
    Route::get('/audit/export.csv', [\App\Http\Controllers\Platform\AuditController::class, 'export'])->name('platform.audit.export');
    Route::get('/integrations', [IntegrationsController::class, 'platform'])->name('platform.integrations');
    Route::post('/integrations/{provider}', [IntegrationsController::class, 'savePlatform'])->where('provider', '[a-z]+');
    Route::post('/integrations/{provider}/enabled', [IntegrationsController::class, 'togglePlatform'])->where('provider', '[a-z]+');
});

// Staff app. Each page is served twice: at the root (school from the session, used by the
// app's own links) and under /s/{school} (school from the URL, which also sets the session school).
// The closure runs for both mounts. The school-prefixed mount gets the name prefix "scoped." (see below).
$staffApp = function (bool $plain = true) use ($sisRouteFiles) {
    Route::get('/', DashboardController::class);
    Route::get('/home/finance', [\App\Http\Controllers\HomeController::class, 'finance']);

    Route::get('/setup', fn () => redirect('/settings/setup'));
    Route::get('/security', [SecurityController::class, 'index']);
    Route::get('/security/access-log', [SensitiveAccessController::class, 'index']);
    Route::post('/applications/{application}/sensitive/{field}', [SensitiveAccessController::class, 'reveal']);
    Route::post('/applications/{application}/portal-invite', [\App\Http\Controllers\PortalInviteController::class, 'application']);
    Route::post('/inquiries/{inquiry}/portal-invite', [\App\Http\Controllers\PortalInviteController::class, 'inquiry']);
    Route::post('/applications/{application}/messages', [\App\Http\Controllers\ApplicationMessageController::class, 'store']);
    Route::post('/settings/setup/{step}', [SettingsController::class, 'setupStep']);
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::get('/settings/setup', [SettingsController::class, 'setup']);
    Route::get('/settings/knowledge', [SettingsController::class, 'knowledge']);
    Route::get('/settings/ai', [SettingsController::class, 'ai']);
    Route::get('/settings/playbooks', [SettingsController::class, 'playbooks']);
    Route::get('/settings/custom-fields', [SettingsController::class, 'customFields']);
    Route::post('/settings/custom-fields', [SettingsController::class, 'saveCustomFields']);
    Route::post('/settings/localisation', [SettingsController::class, 'saveLocalisation']);
    Route::post('/settings/campuses', [\App\Http\Controllers\CampusController::class, 'store']);
    Route::put('/settings/campuses/{campus}', [\App\Http\Controllers\CampusController::class, 'update']);
    Route::delete('/settings/campuses/{campus}', [\App\Http\Controllers\CampusController::class, 'destroy']);
    Route::post('/settings/grades', [\App\Http\Controllers\GradeController::class, 'store']);
    Route::put('/settings/grades/{grade}', [\App\Http\Controllers\GradeController::class, 'update']);
    Route::delete('/settings/grades/{grade}', [\App\Http\Controllers\GradeController::class, 'destroy']);
    Route::get('/settings/integrations', [IntegrationsController::class, 'index']);
    Route::post('/settings/integrations/{provider}', [IntegrationsController::class, 'saveSchool'])->where('provider', '[a-z]+');
    Route::post('/settings/integrations/{provider}/test', [IntegrationsController::class, 'test'])->where('provider', '[a-z]+');
    Route::post('/settings/integrations/{provider}/enabled', [IntegrationsController::class, 'toggleSchool'])->where('provider', '[a-z]+');
    Route::get('/settings/lists', [LookupController::class, 'index']);
    Route::get('/settings/curricula', [CurriculumController::class, 'index']);
    Route::get('/settings/stages', [AdmissionStageController::class, 'index']);
    Route::get('/settings/telephony/phone-menu', [PhoneMenuController::class, 'index']);
    Route::post('/settings/telephony/phone-menu', [PhoneMenuController::class, 'save']);
    Route::get('/settings/templates', [MessageTemplateController::class, 'index']);
    Route::post('/settings/templates/{key}', [MessageTemplateController::class, 'save'])->where('key', '[a-z0-9.]+');
    Route::post('/settings/templates/{key}/whatsapp', [MessageTemplateController::class, 'whatsapp'])->where('key', '[a-z0-9.]+');
    Route::get('/finance/deposits', [DepositRuleController::class, 'index']);
    Route::post('/finance/deposits', [DepositRuleController::class, 'store']);
    Route::delete('/finance/deposits/{rule}', [DepositRuleController::class, 'destroy']);
    Route::redirect('/settings/deposits', '/finance/deposits');
    Route::post('/settings/stages', [AdmissionStageController::class, 'save']);
    Route::get('/settings/registration-checklist', [RegistrationChecklistController::class, 'index']);
    Route::post('/settings/registration-checklist', [RegistrationChecklistController::class, 'update']);
    Route::get('/settings/roles', [RoleController::class, 'index']);
    Route::get('/settings/response', [ResponseRulesController::class, 'index']);
    Route::get('/settings/distribution', [AssignmentRuleController::class, 'index']);
    Route::post('/settings/distribution', [AssignmentRuleController::class, 'save']);
    Route::post('/settings/response', [ResponseRulesController::class, 'save']);
    Route::post('/settings/roles', [RoleController::class, 'store']);
    Route::post('/settings/roles/{role}', [RoleController::class, 'update']);
    Route::post('/settings/roles/{role}/delete', [RoleController::class, 'destroy']);
    Route::get('/settings/staff', [StaffController::class, 'index']);
    Route::post('/settings/staff/invite', [StaffController::class, 'invite'])->middleware('throttle:20,1');
    Route::post('/settings/staff/invites/{invitationId}/resend', [StaffController::class, 'resendInvite'])->whereNumber('invitationId')->middleware('throttle:20,1');
    Route::post('/settings/staff/invites/{invitationId}/revoke', [StaffController::class, 'revokeInvite'])->whereNumber('invitationId');
    Route::post('/settings/staff/{userId}', [StaffController::class, 'update'])->whereNumber('userId');
    Route::post('/settings/staff/{userId}/deactivate', [StaffController::class, 'deactivate'])->whereNumber('userId');
    Route::post('/settings/staff/{userId}/reactivate', [StaffController::class, 'reactivate'])->whereNumber('userId');
    Route::post('/settings/staff/{userId}/password-reset', [StaffController::class, 'sendReset'])->whereNumber('userId');
    Route::post('/settings/curricula', [CurriculumController::class, 'save']);
    Route::post('/settings/lists/{list}', [LookupController::class, 'save']);
    Route::post('/settings/theme', [SettingsController::class, 'theme']);
    Route::post('/settings/integration', [SettingsController::class, 'integration']);
    Route::post('/settings/knowledge', [SettingsController::class, 'knowledgeStore']);
    Route::post('/settings/demo/remove', [SettingsController::class, 'removeDemo']);
    Route::post('/settings/demo/load', [SettingsController::class, 'loadDemo']);
    Route::post('/settings/ai', [SettingsController::class, 'saveAi']);
    Route::post('/settings/ai/test', [SettingsController::class, 'testAi']);
    Route::post('/settings/channel', [SettingsController::class, 'saveChannel']);
    Route::post('/settings/ai/spend', [SettingsController::class, 'saveAiSpend']);

    Route::get('/inquiries', [InquiryController::class, 'index']);
    Route::get('/inquiries/duplicates', [DuplicateController::class, 'index']);
    Route::post('/inquiries/merge', [DuplicateController::class, 'merge']);
    Route::post('/inquiries/merges/{merge}/undo', [DuplicateController::class, 'undo']);
    Route::get('/inquiries/new', [InquiryController::class, 'create']);
    Route::get('/inquiries/import/{import?}', [LeadImportController::class, 'show']);
    Route::post('/inquiries/import', [LeadImportController::class, 'upload']);
    Route::post('/inquiries/import/{import}/confirm', [LeadImportController::class, 'confirm']);
    Route::post('/inquiries', [InquiryController::class, 'store']);
    Route::get('/inquiries/{inquiry}', [InquiryController::class, 'show']);
    Route::post('/inquiries/{inquiry}/activity', [InquiryController::class, 'activity']);
    Route::post('/inquiries/{inquiry}/task', [InquiryController::class, 'task']);
    Route::post('/inquiries/{inquiry}/status', [InquiryController::class, 'status']);
    Route::post('/inquiries/{inquiry}/assign', [InquiryController::class, 'assign']);
    Route::post('/inquiries/{inquiry}/convert', [InquiryController::class, 'convert']);
    Route::post('/tasks/{task}/done', [InquiryController::class, 'completeTask']);

    Route::get('/pipeline', [PipelineController::class, 'board']);
    Route::get('/applications', [PipelineController::class, 'index']);
    Route::get('/applications/{application}', [PipelineController::class, 'show']);
    Route::post('/applications/{application}/stage', [PipelineController::class, 'move']);
    Route::post('/inquiries/{inquiry}/stage', [PipelineController::class, 'moveInquiry']);
    Route::post('/applications/{application}/assign', [PipelineController::class, 'assign']);
    Route::post('/applications/{application}/checklist', [PipelineController::class, 'updateChecklist']);
    Route::post('/applications/{application}/reviewers', [PipelineController::class, 'reviewerAssign']);
    Route::post('/applications/{application}/review', [PipelineController::class, 'review']);
    Route::post('/applications/{application}/decision', [PipelineController::class, 'decide']);
    Route::post('/applications/{application}/offer', [PipelineController::class, 'offerCreate']);
    Route::post('/applications/{application}/enrol', [PipelineController::class, 'enrol']);
    Route::post('/applications/{application}/reserve', [PipelineController::class, 'reserve']);
    Route::post('/applications/{application}/waitlist', [PipelineController::class, 'waitlist']);
    Route::post('/applications/{application}/invoice', [FinanceController::class, 'invoice']);
    Route::post('/documents/{document}/review', [PipelineController::class, 'documentReview']);
    Route::get('/documents/expiry', [DocumentExpiryController::class, 'index']);
    Route::get('/documents/{document}/file', [DocumentFileController::class, 'preview']);
    Route::get('/applications/{application}/documents.zip', [DocumentFileController::class, 'zip']);
    Route::get('/applications/{application}/export.pdf', [ApplicationExportController::class, 'pdf']);
    Route::post('/applications/{application}/corrections', [CorrectionRequestController::class, 'store']);
    Route::post('/applications/{application}/references', [ReferenceController::class, 'send']);
    Route::post('/documents/{document}/expiry', [DocumentExpiryController::class, 'setExpiry']);
    Route::get('/offers/{offer}/letter', [PipelineController::class, 'offerLetter']);
    Route::post('/offers/{offer}/update', [PipelineController::class, 'offerUpdate']);
    Route::post('/offers/{offer}/approve', [PipelineController::class, 'offerApprove']);
    Route::post('/offers/{offer}/send', [PipelineController::class, 'offerSend']);
    Route::post('/offers/{offer}/conditions', [OfferConditionController::class, 'store']);
    Route::post('/offer-conditions/{condition}/met', [OfferConditionController::class, 'met']);
    Route::post('/offer-conditions/{condition}/waive', [OfferConditionController::class, 'waive']);

    Route::get('/forms', [FormController::class, 'index']);
    Route::post('/forms', [FormController::class, 'store']);
    Route::post('/forms/reference-questions', [FormController::class, 'saveReferenceQuestions']);
    Route::get('/questionnaires', [\App\Http\Controllers\QuestionnaireController::class, 'index']);
    Route::post('/questionnaires', [\App\Http\Controllers\QuestionnaireController::class, 'store']);
    Route::post('/questionnaires/{questionnaire}/publish', [\App\Http\Controllers\QuestionnaireController::class, 'publish']);
    Route::get('/questionnaires/{questionnaire}/applications/{application}', [\App\Http\Controllers\QuestionnaireController::class, 'fill']);
    Route::post('/questionnaires/{questionnaire}/applications/{application}', [\App\Http\Controllers\QuestionnaireController::class, 'record']);
    Route::get('/forms/{form}', [FormController::class, 'show']);
    Route::put('/forms/{form}', [FormController::class, 'update']);
    Route::post('/forms/{form}/publish', [FormController::class, 'publish']);
    Route::post('/forms/{form}/duplicate', [FormController::class, 'duplicate']);
    Route::post('/forms/preview-check', [FormController::class, 'previewCheck']);

    Route::get('/seats', [SeatController::class, 'index']);
    Route::get('/seats/forecast', [CapacityController::class, 'index']);
    Route::get('/seats/sections', [SectionController::class, 'index']);
    Route::post('/seats/sections', [SectionController::class, 'store']);
    Route::patch('/seats/sections/{section}', [SectionController::class, 'update']);
    Route::delete('/seats/sections/{section}', [SectionController::class, 'destroy']);
    Route::get('/reports/attribution', [AttributionController::class, 'index']);
    Route::get('/marketing', [CampaignController::class, 'index']);
    Route::post('/marketing', [CampaignController::class, 'store']);
    Route::post('/marketing/{campaign}/broadcast', [CampaignController::class, 'broadcast']);
    Route::post('/marketing/{campaign}/preview', [CampaignController::class, 'preview']);
    Route::post('/marketing/{campaign}/test', [CampaignController::class, 'test']);
    Route::post('/marketing/broadcasts/{broadcast}/cancel', [CampaignController::class, 'cancel']);
    Route::post('/marketing/audiences', [AudienceController::class, 'store']);
    Route::delete('/marketing/audiences/{audience}', [AudienceController::class, 'destroy']);
    Route::get('/marketing/events', [EventController::class, 'index']);
    Route::post('/marketing/events', [EventController::class, 'store']);
    Route::post('/marketing/events/{campaign}/pin', [EventController::class, 'pin']);
    Route::post('/marketing/events/{campaign}/close', [EventController::class, 'close']);
    Route::get('/rubrics', [RubricController::class, 'index']);
    Route::post('/rubrics', [RubricController::class, 'store']);
    Route::post('/rubrics/{rubric}', [RubricController::class, 'update']);
    Route::post('/rubrics/{rubric}/toggle', [RubricController::class, 'toggle']);
    Route::get('/reviews/mine', [AdmissionQueueController::class, 'myReviews']);
    Route::get('/approvals', [AdmissionQueueController::class, 'approvals']);
    Route::post('/seats/capacity/bulk', [SeatController::class, 'bulkCapacity']);
    Route::post('/seats/capacity/copy-row', [SeatController::class, 'copyRow']);
    Route::post('/seats/capacity', [SeatController::class, 'setCapacity']);
    Route::post('/seats/release', [SeatController::class, 'release']);

    Route::get('/calendar', [CalendarController::class, 'index']);
    Route::post('/calendar', [CalendarController::class, 'store']);
    Route::post('/appointments/{appointment}/status', [CalendarController::class, 'status']);
    Route::post('/appointments/{appointment}/reschedule', [CalendarController::class, 'reschedule']);

    Route::get('/finance', [FinanceController::class, 'index']);
    Route::get('/finance/fees', [FeeItemController::class, 'index']);
    Route::post('/finance/fees', [FeeItemController::class, 'store']);
    Route::post('/finance/fees/bulk', [FeeItemController::class, 'bulk']);
    Route::put('/finance/fees/{fee}', [FeeItemController::class, 'update'])->whereNumber('fee');
    Route::delete('/finance/fees/{fee}', [FeeItemController::class, 'destroy'])->whereNumber('fee');
    Route::get('/finance/invoices/create', [InvoiceController::class, 'create']);
    Route::post('/finance/invoices/preview', [InvoiceController::class, 'preview']);
    Route::post('/finance/invoices', [InvoiceController::class, 'store']);
    Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf']);
    Route::post('/invoices/{invoice}/message', [InvoiceMessageController::class, 'store']);
    Route::put('/finance/rules/{rule}', [FeeRulesController::class, 'update'])->whereNumber('rule');
    Route::post('/finance/rules/{rule}/toggle', [FeeRulesController::class, 'toggle'])->whereNumber('rule');
    Route::post('/invoices/{invoice}/lines/{line}/approve', [FeeRulesController::class, 'approve'])->whereNumber('line');
    Route::post('/invoices/{invoice}/lines/{line}/reject', [FeeRulesController::class, 'reject'])->whereNumber('line');
    Route::get('/finance/rules', [FeeRulesController::class, 'index']);
    Route::post('/finance/rules', [FeeRulesController::class, 'store']);
    Route::post('/invoices/{invoice}/plan', [FeeRulesController::class, 'plan']);
    Route::post('/invoices/{invoice}/pay', [FinanceController::class, 'manualPayment']);
    Route::post('/invoices/{invoice}/due-date', [FinanceController::class, 'setDueDate']);
    Route::get('/invoices/{invoice}/history', [FinanceController::class, 'history']);
    Route::post('/payments/{payment}/refund', [FinanceController::class, 'refund']);
    Route::get('/finance/reconciliation', [BankReconciliationController::class, 'index']);
    Route::post('/finance/reconciliation/import', [BankReconciliationController::class, 'import']);
    Route::post('/calls/dial', [CallController::class, 'dial']);
    Route::get('/calls/{call}/recording', [CallController::class, 'recording']);
    Route::post('/finance/reconciliation/{transaction}/match', [BankReconciliationController::class, 'match']);
    Route::post('/finance/reconciliation/{transaction}/ignore', [BankReconciliationController::class, 'ignore']);
    Route::post('/invoices/{invoice}/credit-notes', [CreditNoteController::class, 'store']);
    Route::get('/credit-notes/{creditNote}/pdf', [CreditNoteController::class, 'pdf']);
    Route::get('/payments/{payment}/receipt.pdf', [ReceiptController::class, 'show']);
    Route::get('/families/{family}/statement.pdf', [StatementController::class, 'show']);

    Route::get('/inbox', [InboxController::class, 'index']);
    Route::post('/inbox/send', [InboxController::class, 'send']);
    Route::post('/inbox/messages/{message}/ticket', [InboxController::class, 'makeTicket']);
    Route::post('/inbox/ai-replies', [InboxController::class, 'aiReplies']);
    Route::post('/inbox/ai-approvals', [InboxController::class, 'approveAi']);
    Route::delete('/inbox/ai-approvals/{approval}', [InboxController::class, 'revokeAi']);
    // Demo schools only. Live schools get delivery status from provider webhooks, and never see the dev panel routes.
    Route::middleware(EnsureDemoSchool::class)->group(function () {
        Route::post('/inbox/messages/{message}/tick', [InboxController::class, 'tick']);
        Route::post('/dev/whatsapp', [InboxController::class, 'simulateWhatsapp']);
        Route::post('/dev/call', [InboxController::class, 'simulateCall']);
        Route::post('/dev/lead', [InboxController::class, 'simulateLead']);
    });

    Route::get('/automation', [AutomationController::class, 'index']);
    Route::post('/automation', [AutomationController::class, 'store']);
    Route::post('/automation/{workflow}/toggle', [AutomationController::class, 'toggle']);
    Route::post('/automation/{workflow}/dry-run', [AutomationController::class, 'dryRun']);
    Route::put('/automation/{workflow}', [AutomationController::class, 'update']);
    Route::delete('/automation/{workflow}', [AutomationController::class, 'destroy']);

    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/report-builder', [ReportBuilderController::class, 'index']);
    Route::post('/report-builder/save', [ReportBuilderController::class, 'save']);
    Route::get('/report-builder/csv', [ReportBuilderController::class, 'csv']);
    Route::get('/report-builder/ask', [ReportBuilderController::class, 'ask']);
    Route::get('/reports/gov-export.csv', [ReportBuilderController::class, 'govExport']);
    Route::get('/reports/{report}/export', [ReportController::class, 'export']);
    Route::get('/reports/schedules', [ReportScheduleController::class, 'index']);
    Route::post('/reports/schedules', [ReportScheduleController::class, 'store']);
    Route::post('/reports/schedules/{schedule}/toggle', [ReportScheduleController::class, 'toggle']);
    Route::delete('/reports/schedules/{schedule}', [ReportScheduleController::class, 'destroy']);
    Route::get('/reports/runs/{run}/download', [ReportScheduleController::class, 'download'])->middleware('signed')->name('reports.runs.download');

    Route::get('/leads', [AiSalesController::class, 'leads']);
    Route::get('/queue', [AiSalesController::class, 'queue']);
    Route::get('/inquiries/{inquiry}/workspace', [AiSalesController::class, 'workspace']);
    Route::post('/inquiries/{inquiry}/ai/briefing', [AiSalesController::class, 'briefing']);
    Route::post('/inquiries/{inquiry}/ai/feedback', [AiSalesController::class, 'replyFeedback']);
    Route::post('/inquiries/{inquiry}/ai/stage', [AiSalesController::class, 'stageCoaching']);
    Route::post('/inquiries/{inquiry}/ai/draft', [AiSalesController::class, 'draft']);
    Route::post('/inquiries/{inquiry}/ai/handover', [AiSalesController::class, 'handover']);
    Route::post('/inquiries/{inquiry}/ai/extract', [AiSalesController::class, 'memoryExtract']);
    Route::post('/inquiries/{inquiry}/ai/tag-suggest', [AiSalesController::class, 'tagSuggest']);
    Route::post('/inquiries/{inquiry}/memory', [AiSalesController::class, 'memoryStore']);
    Route::post('/memory/{memory}/confirm', [AiSalesController::class, 'memoryConfirm']);
    Route::post('/memory/{memory}/edit', [AiSalesController::class, 'memoryEdit']);
    Route::post('/inquiries/{inquiry}/tags', [AiSalesController::class, 'tagApply']);
    Route::post('/tags', [AiSalesController::class, 'tagStore']);
    Route::post('/tag-suggestions/{suggestion}', [AiSalesController::class, 'suggestionDecide']);
    Route::post('/ai/role-play', [AiSalesController::class, 'rolePlay']);
    Route::get('/ai/manager-review', [AiSalesController::class, 'managerReview']);
    Route::get('/ai/forecast-accuracy', [ForecastAccuracyController::class, 'show']);
    Route::post('/inquiries/{inquiry}/autopilot', [AiSalesController::class, 'autopilotEnable']);
    Route::post('/autopilot/{channel}/stop', [AiSalesController::class, 'autopilotStop']);
    Route::post('/playbooks', [AiSalesController::class, 'playbookStore']);
    Route::put('/playbooks/{playbook}', [AiSalesController::class, 'playbookUpdate']);
    Route::post('/playbooks/{playbook}/approve', [AiSalesController::class, 'playbookApprove']);
    Route::post('/ai/ask', [AiController::class, 'ask']);
    Route::post('/ai/summary', [AiController::class, 'summarise']);
    Route::post('/ai/draft-reply', [AiController::class, 'draftReply']);
    Route::post('/ai/translate', [AiController::class, 'translate']);
    Route::post('/ai/draft-form', [AiController::class, 'draftForm']);

    Route::get('/reenrolment', [ReenrolmentController::class, 'index']);
    Route::post('/reenrolment/open', [ReenrolmentController::class, 'open']);
    Route::post('/reenrolment/records/{record}/send', [ReenrolmentController::class, 'send']);
    Route::post('/reenrolment/cycles/{cycle}/send-all', [ReenrolmentController::class, 'sendAll']);
    Route::post('/reenrolment/cycles/{cycle}/close', [ReenrolmentController::class, 'close']);
    Route::post('/reenrolment/cycles/{cycle}/reopen', [ReenrolmentController::class, 'reopen']);
    Route::post('/reenrolment/cycles/{cycle}/remind', [ReenrolmentController::class, 'remind']);
    Route::post('/reenrolment/records/{record}/answer', [ReenrolmentController::class, 'answer']);
    Route::delete('/reenrolment/records/{record}', [ReenrolmentController::class, 'removeRecord']);
    Route::get('/support', [SupportController::class, 'index']);
    Route::get('/support/{ticket}', [SupportController::class, 'show']);
    Route::post('/support/{ticket}/reply', [SupportController::class, 'reply']);
    Route::post('/support/{ticket}/assign', [SupportController::class, 'assign']);
    Route::post('/support/{ticket}/resolve', [SupportController::class, 'resolve']);
    Route::get('/alumni', [AlumniController::class, 'index']);
    Route::get('/group', [GroupController::class, 'index']);
    Route::post('/alumni', [AlumniController::class, 'store']);
    Route::post('/alumni/from-leaver/{record}', [AlumniController::class, 'fromLeaver']);
    Route::get('/voice-agent', [VoiceAgentController::class, 'index']);
    Route::post('/voice-agent', [VoiceAgentController::class, 'save']);
    Route::get('/calendar/connections', [CalendarConnectionController::class, 'index']);
    Route::post('/calendar/connections/settings', [CalendarConnectionController::class, 'saveSettings']);
    Route::post('/calendar/crm-tasks', [CalendarConnectionController::class, 'setCrmTasks']);
    Route::get('/calendar/connect/{provider}', [CalendarConnectionController::class, 'connect']);
    Route::get('/calendar/callback/{provider}', [CalendarConnectionController::class, 'callback']);
    Route::post('/calendar/connections/{provider}/disconnect', [CalendarConnectionController::class, 'disconnect']);
    Route::get('/alumni/events', [AlumniEventController::class, 'index']);
    Route::post('/alumni/events', [AlumniEventController::class, 'store']);
    Route::get('/alumni/events/{event}', [AlumniEventController::class, 'show']);
    Route::post('/alumni/events/{event}/invite', [AlumniEventController::class, 'invite']);
    Route::post('/alumni/events/{event}/check-in/{invite}', [AlumniEventController::class, 'checkIn']);
    Route::put('/alumni/{alumnus}', [AlumniController::class, 'update'])->whereNumber('alumnus');
    Route::post('/alumni/{alumnus}/consent', [AlumniController::class, 'consent'])->whereNumber('alumnus');
    Route::delete('/alumni/{alumnus}', [AlumniController::class, 'destroy'])->whereNumber('alumnus');
    Route::get('/saved-replies', [SavedReplyController::class, 'index']);
    Route::get('/saved-replies/search', [SavedReplyController::class, 'search']);
    Route::post('/saved-replies', [SavedReplyController::class, 'store']);
    Route::delete('/saved-replies/{reply}', [SavedReplyController::class, 'destroy']);
    Route::get('/voice-ai', [ShellController::class, 'voiceAi']);
    Route::get('/notifications', [\App\Http\Controllers\NotificationsController::class, 'index']);
    Route::post('/notifications/read-all', [\App\Http\Controllers\NotificationsController::class, 'readAll']);

    // SIS staff pages: routes/sis/staff/*.php, under /sis and gated by EnsureSisEnabled.
    foreach ($sisRouteFiles('staff') as $file) {
        Route::prefix('sis')->middleware(EnsureSisEnabled::class)->name('sis.')->group($file);
    }
};

Route::middleware(['auth:web', EnsureCrmEnabled::class])->group(function () use ($staffApp) {
    Route::post('/switch-school/{schoolId}', [AuthController::class, 'switchSchool']);
    $staffApp();

    // Named routes in the school-prefixed copy get a 'scoped.' name prefix, so route:cache sees unique names.
    Route::prefix('s/{school}')->name('scoped.')->group(fn () => $staffApp(false));
});
