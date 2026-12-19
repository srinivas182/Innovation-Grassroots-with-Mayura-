<?php

// Platform module routes (Team A). Loaded with the "web" middleware and the "platform." name prefix.

use App\Modules\Platform\Ai\Http\AiController;
use App\Modules\Platform\Api\Http\Controllers\AppTestingController;
use App\Modules\Platform\Billing\Http\BillingAdminController;
use App\Modules\Platform\Billing\Http\BillingController;
use App\Modules\Platform\Billing\Http\NotificationController as PaymentNotificationController;
use App\Modules\Platform\Http\Controllers\Admin\CaseController;
use App\Modules\Platform\Http\Controllers\ConflictController;
use App\Modules\Platform\Http\Controllers\MessageController;
use App\Modules\Platform\Http\Controllers\NotificationController;
use App\Modules\Platform\Http\Controllers\SupportController;
use App\Modules\Platform\Integrations\Admin\Catalog;
use App\Modules\Platform\Integrations\Admin\IntegrationsController;
use App\Modules\Platform\Launch\Http\DemoInboxController;
use App\Modules\Platform\Launch\Http\LaunchController;
use App\Modules\Platform\Launch\Http\StatusController;
use App\Modules\Platform\Launch\Http\UatController;
use App\Modules\Platform\Legal\Http\LegalDocumentController;
use App\Modules\Platform\Messaging\Http\MessagingController;
use App\Modules\Platform\Messaging\Http\WebhookController;
use App\Modules\Platform\Operations\Http\AnalyticsController;
use App\Modules\Platform\Operations\Http\OperationsController;
use App\Modules\Platform\Operations\Http\ReportsController;
use Illuminate\Support\Facades\Route;

// Payment gateway notifications: no session or CSRF token; every notification is verified by its gateway driver.
Route::post('payments/{method}/notify', PaymentNotificationController::class)->where('method', '[a-z]+')->middleware('throttle:120,1')->name('billing.notify');

// S6-A: WhatsApp (Meta) and SMS webhooks: delivery reports, replies and STOP/START. Verified by signature or token.
Route::get('webhooks/whatsapp', [WebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', [WebhookController::class, 'whatsapp'])->middleware('throttle:600,1')->name('webhooks.whatsapp');
Route::match(['get', 'post'], 'webhooks/sms', [WebhookController::class, 'sms'])->middleware('throttle:120,1')->name('webhooks.sms');
Route::get('unsubscribe/email/{user}', [MessagingController::class, 'unsubscribeEmail'])->middleware('signed')->name('unsubscribe.email');

// S11.3 Uptime monitors and the public status page.
Route::get('health', [StatusController::class, 'health'])->middleware('throttle:120,1,health')->name('health');
Route::get('status', [StatusController::class, 'page'])->middleware('throttle:60,1,status')->name('status');

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('admin/status', [StatusController::class, 'admin'])->name('admin.status');
    // S18.2 Launch stages, the go-live date and the hypercare report.
    Route::get('admin/launch', [LaunchController::class, 'index'])->name('admin.launch');
    Route::put('admin/launch', [LaunchController::class, 'save'])->name('admin.launch.save');
    Route::get('admin/demo-inbox', [DemoInboxController::class, 'index'])->name('admin.demo-inbox');
    // S17.4 Testing the app with the pilot cohort before public listing.
    Route::get('admin/app-testing', [AppTestingController::class, 'admin'])->name('admin.app-testing');
    Route::put('admin/app-testing', [AppTestingController::class, 'save'])->name('admin.app-testing.save');
    Route::post('admin/app-testing/invite', [AppTestingController::class, 'invite'])->middleware('throttle:5,1,app-testing-invite')->name('admin.app-testing.invite');
    Route::get('app', [AppTestingController::class, 'page'])->name('app-testing');
    Route::post('admin/status/incidents', [StatusController::class, 'store'])->name('admin.status.store');
    Route::put('admin/status/incidents/{incident}', [StatusController::class, 'update'])->name('admin.status.update');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::get('billing/checkout/{plan}', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::post('billing/checkout/{plan}', [BillingController::class, 'pay'])->middleware('throttle:10,1')->name('billing.pay');
    Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
    Route::post('billing/invoices/{invoice}/pay', [BillingController::class, 'payInvoice'])->middleware('throttle:10,1')->name('billing.invoice.pay');
    Route::post('billing/invoices/{invoice}/proof', [BillingController::class, 'uploadProof'])->middleware('throttle:10,1')->name('billing.invoice.proof');
    Route::post('billing/subscriptions/{subscription}/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
    Route::post('billing/subscriptions/{subscription}/resume', [BillingController::class, 'resume'])->name('billing.resume');

    Route::prefix('admin/billing')->name('admin.billing.')->group(function () {
        Route::get('/', [BillingAdminController::class, 'index'])->name('index');
        Route::put('methods/{method:key}', [BillingAdminController::class, 'updateMethod'])->name('methods');
        Route::put('plans/{plan}', [BillingAdminController::class, 'updatePlan'])->name('plans');
        Route::post('coupons', [BillingAdminController::class, 'storeCoupon'])->name('coupons.store');
        Route::patch('coupons/{coupon}', [BillingAdminController::class, 'toggleCoupon'])->name('coupons.toggle');
        Route::post('invoices/{invoice}/confirm', [BillingAdminController::class, 'confirm'])->name('confirm');
        Route::post('invoices/{invoice}/void', [BillingAdminController::class, 'void'])->name('void');
        Route::put('settings', [BillingAdminController::class, 'updateSettings'])->name('settings');
    });

    // S6-C2 deal documents signed in the app.
    Route::get('documents/legal/{document}', [LegalDocumentController::class, 'show'])->name('legal.show');
    Route::post('documents/legal/{document}/sign', [LegalDocumentController::class, 'sign'])->middleware('throttle:10,1')->name('legal.sign');

    // S21.4 Integrations: connect, switch on and test outside services (administrators only).
    Route::get('admin/integrations', [IntegrationsController::class, 'index'])->name('admin.integrations');
    Route::post('admin/integrations/test-all', [IntegrationsController::class, 'testAll'])->middleware('throttle:6,1')->name('admin.integrations.test-all');
    Route::put('admin/integrations/{key}', [IntegrationsController::class, 'update'])->whereIn('key', array_keys(Catalog::ITEMS))->name('admin.integrations.update');
    Route::put('admin/integrations/escrow/{partner:key}', [IntegrationsController::class, 'escrow'])->name('admin.integrations.escrow');
    Route::post('admin/integrations/{key}/test', [IntegrationsController::class, 'test'])->where('key', '[a-z]+')->middleware('throttle:20,1')->name('admin.integrations.test');

    // S7-A operations, moderation, module switches and the audit log.
    Route::get('admin', [OperationsController::class, 'dashboard'])->name('admin.operations');
    Route::get('admin/moderation', [OperationsController::class, 'moderation'])->name('admin.moderation');
    Route::post('admin/moderation/{report}', [OperationsController::class, 'decide'])->name('admin.moderation.decide');
    Route::get('admin/modules', [OperationsController::class, 'modules'])->name('admin.modules');
    Route::put('admin/modules', [OperationsController::class, 'updateModules'])->name('admin.modules.update');
    Route::get('admin/audit/export', [OperationsController::class, 'exportAudit'])->name('admin.audit.export');
    // S9.2 AI: dashboard briefings, keeping or discarding a draft, and staff review of prompts and outputs.
    Route::post('copilot/briefing/{context}', [AiController::class, 'briefing'])->middleware('throttle:10,60,ai-briefing')->name('ai.briefing');
    Route::post('ai/drafts/{interaction}', [AiController::class, 'decide'])->name('ai.decide');
    Route::get('admin/ai', [AiController::class, 'admin'])->name('admin.ai');
    Route::post('admin/ai/prompts/{key}', [AiController::class, 'savePrompt'])->where('key', '[a-z_.]+')->name('admin.ai.prompt');
    Route::post('admin/ai/prompts/{key}/review', [AiController::class, 'reviewPrompt'])->where('key', '[a-z_.]+')->name('admin.ai.review');
    // S8-A2 analytics and the Excel export.
    Route::get('admin/reports', ReportsController::class)->name('admin.reports');
    Route::get('admin/analytics', [AnalyticsController::class, 'index'])->name('admin.analytics');
    Route::get('admin/analytics/export', [AnalyticsController::class, 'export'])->middleware('throttle:10,1')->name('admin.analytics.export');
    Route::post('reports', [OperationsController::class, 'report'])->middleware('throttle:20,60')->name('reports.store');

    // S11.1 User acceptance testing on staging (UAT_ENABLED=true): scripts, problem reports, triage and sign-off.
    Route::get('uat', [UatController::class, 'index'])->name('uat.index');
    Route::post('uat/steps/{role}/{step}', [UatController::class, 'step'])->where(['role' => '[a-z_]+', 'step' => '[a-z_]+'])->middleware('throttle:60,1,uat-step')->name('uat.step');
    Route::post('uat/reports', [UatController::class, 'report'])->middleware('throttle:30,1,uat-report')->name('uat.report');
    Route::get('admin/uat', [UatController::class, 'admin'])->name('admin.uat');
    Route::get('admin/uat/export', [UatController::class, 'export'])->middleware('throttle:10,1,uat-export')->name('admin.uat.export');
    Route::put('admin/uat/reports/{report}', [UatController::class, 'update'])->name('admin.uat.update');
    Route::get('admin/uat/reports/{report}/screenshot', [UatController::class, 'screenshot'])->name('admin.uat.screenshot');
    Route::post('admin/uat/signoffs/{role}', [UatController::class, 'signOff'])->where('role', '[a-z_]+')->name('admin.uat.signoff');

    Route::get('admin/messaging', [MessagingController::class, 'admin'])->name('admin.messaging');
    Route::put('admin/messaging/templates/{template}', [MessagingController::class, 'updateTemplate'])->name('admin.messaging.template');
    Route::put('settings/notifications/opt-outs', [MessagingController::class, 'updateOptOuts'])->name('notifications.opt-outs');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('settings/notifications', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('settings/notifications', [NotificationController::class, 'updateSettings'])->name('notifications.settings.update');

    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:20,1')->name('messages.store');
    Route::get('messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [MessageController::class, 'send'])->middleware('throttle:60,1')->name('messages.send');
    Route::delete('messages/item/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
    Route::post('messages/item/{message}/report', [MessageController::class, 'report'])->name('messages.report');
    Route::post('people/{person}/block', [MessageController::class, 'block'])->name('people.block');

    Route::get('support', [SupportController::class, 'index'])->name('support.index');
    Route::post('support', [SupportController::class, 'store'])->middleware('throttle:5,1')->name('support.store');
    Route::get('support/{case}/download', [SupportController::class, 'download'])->middleware('throttle:5,1')->name('support.download');

    Route::get('settings/conflicts', [ConflictController::class, 'index'])->name('conflicts.index');
    Route::post('settings/conflicts', [ConflictController::class, 'store'])->name('conflicts.store');
    Route::delete('settings/conflicts/{declaration}', [ConflictController::class, 'withdraw'])->name('conflicts.withdraw');

    // PT-07 One case queue. The Sprint 3 address still works.
    Route::redirect('admin/safeguarding', '/admin/cases?kind=safeguarding')->name('admin.safeguarding');
    Route::prefix('admin/cases')->name('admin.cases.')->group(function () {
        Route::get('/', [CaseController::class, 'index'])->name('index');
        Route::get('{case}', [CaseController::class, 'show'])->name('show');
        Route::post('{case}/assign', [CaseController::class, 'assign'])->name('assign');
        Route::post('{case}/notes', [CaseController::class, 'note'])->name('note');
        Route::post('{case}/escalate', [CaseController::class, 'escalate'])->name('escalate');
        Route::post('{case}/close', [CaseController::class, 'close'])->name('close');
    });
});
