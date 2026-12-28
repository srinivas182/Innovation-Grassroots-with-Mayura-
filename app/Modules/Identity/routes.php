<?php

// Identity module routes (Team A). Loaded with the "web" middleware and the "identity." name prefix.

use App\Modules\Identity\Http\Controllers\AddressLookupController;
use App\Modules\Identity\Http\Controllers\Admin\ConsentRegisterController;
use App\Modules\Identity\Http\Controllers\Admin\IndustryController;
use App\Modules\Identity\Http\Controllers\Admin\KycQueueController;
use App\Modules\Identity\Http\Controllers\Admin\UserController;
use App\Modules\Identity\Http\Controllers\Admin\VerificationController;
use App\Modules\Identity\Http\Controllers\ConsentController;
use App\Modules\Identity\Http\Controllers\DataConsentController;
use App\Modules\Identity\Http\Controllers\DemographicsController;
use App\Modules\Identity\Http\Controllers\GuardianController;
use App\Modules\Identity\Http\Controllers\GuardianInviteController;
use App\Modules\Identity\Http\Controllers\IdentityVerificationController;
use App\Modules\Identity\Http\Controllers\MobileVerificationController;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Identity\Http\Controllers\Settings\PreferencesController;
use App\Modules\Identity\Http\Controllers\Settings\PrivacySettingsController;
use App\Modules\Identity\Http\Controllers\Settings\RoleSettingsController;
use App\Modules\Identity\Http\Controllers\Settings\SecuritySettingsController;
use App\Modules\Identity\Http\Controllers\SocialAuthController;
use App\Modules\Identity\Http\Controllers\TrustCheckController;
use App\Modules\Identity\Http\Controllers\TwoStepChallengeController;
use App\Modules\Identity\Http\Controllers\Webhooks\HuruWebhookController;
use App\Modules\Mentorship\Http\Controllers\GuardianOfferController;
use Illuminate\Support\Facades\Route;

// S20 Google and Facebook: sign in when signed out, link when signed in.
Route::get('auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->whereIn('provider', ['google', 'facebook'])
    ->middleware('throttle:20,1')->name('social.redirect');
Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])->whereIn('provider', ['google', 'facebook'])
    ->middleware('throttle:20,1')->name('social.callback');

Route::middleware('guest')->group(function () {
    Route::get('login/code', [TwoStepChallengeController::class, 'show'])->name('two-step.show');
    Route::post('login/code', [TwoStepChallengeController::class, 'verify'])->middleware('throttle:10,1')->name('two-step.verify');
    Route::post('login/code/resend', [TwoStepChallengeController::class, 'resend'])->middleware('throttle:5,1')->name('two-step.resend');
});

// S26 Part C Address look-up for the sign-up and profile address box (no account needed: it is used during sign-up).
// S52 HURU postbacks (capture notices and reports), proven by the secret in the address.
Route::post('webhooks/huru/{token}', HuruWebhookController::class)->middleware('throttle:120,1')->name('webhooks.huru');
Route::get('address-lookup', AddressLookupController::class)->middleware('throttle:10,1')->name('address.lookup');
Route::get('address-suggest', [AddressLookupController::class, 'suggest'])->middleware('throttle:60,1')->name('address.suggest');

Route::middleware('auth')->group(function () {
    Route::get('verify-mobile', [MobileVerificationController::class, 'show'])->name('mobile.show');
    Route::post('verify-mobile', [MobileVerificationController::class, 'verify'])->middleware('throttle:10,1')->name('mobile.verify');
    Route::post('verify-mobile/send', [MobileVerificationController::class, 'send'])->middleware('throttle:5,1')->name('mobile.send');
    // S26 Part A The email code, on the same screen as the phone code.
    Route::post('verify-email', [MobileVerificationController::class, 'verifyEmail'])->middleware('throttle:10,1')->name('email-code.verify');
    Route::post('verify-email/send', [MobileVerificationController::class, 'sendEmail'])->middleware('throttle:5,1')->name('email-code.send');
    Route::get('guardian-consent-pending', [GuardianInviteController::class, 'show'])->name('guardian.pending');
    Route::post('guardian-consent-pending', [GuardianInviteController::class, 'store'])->middleware('throttle:5,1')->name('guardian.invite');
    // S24 POPIA permission to hold personal information (outside account.ready, which sends people here).
    Route::get('consent/data', [DataConsentController::class, 'show'])->name('data-consent.show');
    Route::post('consent/data', [DataConsentController::class, 'store'])->name('data-consent.store');
    Route::post('consent/data/withdraw', [DataConsentController::class, 'withdraw'])->middleware('throttle:5,1')->name('data-consent.withdraw');

    Route::middleware('account.ready')->group(function () {
        Route::get('profile/setup', [ProfileWizardController::class, 'show'])->name('profile.show');
        Route::patch('profile/setup/{step}', [ProfileWizardController::class, 'update'])->name('profile.update');

        Route::get('settings/roles', [RoleSettingsController::class, 'edit'])->name('settings.roles');
        Route::patch('settings/roles', [RoleSettingsController::class, 'update'])->name('settings.roles.update');
        Route::post('settings/roles', [RoleSettingsController::class, 'add'])->middleware('throttle:10,1')->name('settings.roles.add');

        Route::get('settings/security', [SecuritySettingsController::class, 'edit'])->name('settings.security');
        Route::patch('settings/security/two-step', [SecuritySettingsController::class, 'updateTwoStep'])->name('settings.two-step');
        Route::delete('settings/security/social/{provider}', [SocialAuthController::class, 'unlink'])->whereIn('provider', ['google', 'facebook'])->name('social.unlink');
        Route::delete('settings/security/sessions', [SecuritySettingsController::class, 'destroyOtherSessions'])->name('settings.sessions.destroy');

        Route::patch('settings/preferences', [PreferencesController::class, 'update'])->name('settings.preferences');

        Route::get('settings/privacy', [PrivacySettingsController::class, 'edit'])->name('settings.privacy');
        Route::get('settings/privacy/download', [PrivacySettingsController::class, 'download'])->middleware('throttle:3,1')->name('settings.privacy.download');

        Route::redirect('settings/billing', '/billing')->name('settings.billing');

        // QA GE-010 A signed-in guardian opens each child's page from the dashboard.
        Route::get('my-children/{consent}', [GuardianController::class, 'mine'])->name('guardian.mine');
        Route::post('my-children/{consent}/consent', [GuardianController::class, 'consentMine'])->name('guardian.mine.consent');
        Route::post('my-children/{consent}/withdraw', [GuardianController::class, 'withdrawMine'])->name('guardian.mine.withdraw');
        Route::post('my-children/{consent}/offers/{mentorshipRequest}', [GuardianOfferController::class, 'decideMine'])->name('guardian.mine.offers');
        Route::get('settings/consent', [ConsentController::class, 'edit'])->name('settings.consent');
        Route::patch('settings/consent', [ConsentController::class, 'updateConsent'])->name('settings.consent.update');
        Route::patch('settings/consent/privacy', [ConsentController::class, 'updatePrivacy'])->name('settings.privacy-fields');
        Route::post('settings/consent/conduct', [ConsentController::class, 'acceptConduct'])->name('settings.conduct');

        // S22.1 Optional demographics and the totals-only report.
        Route::get('settings/about-you', [DemographicsController::class, 'edit'])->name('settings.demographics');
        Route::put('settings/about-you', [DemographicsController::class, 'update'])->middleware('throttle:20,1')->name('settings.demographics.update');
        Route::delete('settings/about-you', [DemographicsController::class, 'destroy'])->name('settings.demographics.destroy');
        Route::get('admin/reports/demographics', [DemographicsController::class, 'report'])->name('admin.demographics');
        Route::get('admin/reports/demographics.xlsx', [DemographicsController::class, 'export'])->middleware('throttle:10,1')->name('admin.demographics.export');
        Route::get('organisations/{organisation}/demographics', [DemographicsController::class, 'organisation'])->name('organisations.demographics');

        // S26 Part B Verified member: the person's steps, and HQ's one Verifications page.
        Route::get('trust-check', [TrustCheckController::class, 'show'])->name('trust.show');
        Route::post('trust-check/conduct', [TrustCheckController::class, 'conduct'])->name('trust.conduct');
        Route::post('trust-check/criminal-consent', [TrustCheckController::class, 'criminalConsent'])->name('trust.criminal-consent');
        Route::post('trust-check/criminal-withdraw', [TrustCheckController::class, 'criminalWithdraw'])->name('trust.criminal-withdraw');
        Route::post('trust-check/documents', [TrustCheckController::class, 'upload'])->middleware('throttle:20,1')->name('trust.upload');
        Route::post('trust-check/campus', [TrustCheckController::class, 'campus'])->name('trust.campus');
        Route::post('trust-check/send', [TrustCheckController::class, 'send'])->name('trust.send');
        Route::get('admin/verifications', [VerificationController::class, 'index'])->name('admin.verifications.index');
        Route::get('admin/verifications/{check}', [VerificationController::class, 'show'])->name('admin.verifications.show');
        Route::post('admin/verifications/{check}/references/{reference}', [VerificationController::class, 'reference'])->name('admin.verifications.reference');
        Route::post('admin/verifications/{check}/remarks', [VerificationController::class, 'remark'])->name('admin.verifications.remark');
        Route::post('admin/verifications/{check}/criminal', [VerificationController::class, 'criminal'])->name('admin.verifications.criminal');
        Route::post('admin/verifications/{check}/screening', [VerificationController::class, 'screening'])->middleware('throttle:30,1')->name('admin.verifications.screening');
        Route::post('admin/verifications/{check}/decision', [VerificationController::class, 'decide'])->name('admin.verifications.decide');

        Route::get('verify-identity', [IdentityVerificationController::class, 'show'])->name('verification.show');
        Route::post('verify-identity', [IdentityVerificationController::class, 'store'])->middleware('throttle:5,1')->name('verification.store');

        Route::prefix('admin/users')->name('admin.users.')->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::post('grants/{grant}', [UserController::class, 'decideGrant'])->name('grants.decide');
            Route::get('{user}', [UserController::class, 'show'])->name('show');
            Route::put('{user}/roles', [UserController::class, 'updateRoles'])->name('roles');
            Route::post('{user}/suspend', [UserController::class, 'suspend'])->name('suspend');
            Route::post('{user}/restore', [UserController::class, 'restore'])->name('restore');
        });

        // S25 Part A The industries list HQ runs.
        Route::get('admin/industries', [IndustryController::class, 'index'])->name('admin.industries');
        Route::post('admin/industries', [IndustryController::class, 'store'])->name('admin.industries.store');
        Route::patch('admin/industries/{industry}', [IndustryController::class, 'update'])->name('admin.industries.update');

        // S24 POPIA consent register.
        Route::get('admin/consents', [ConsentRegisterController::class, 'index'])->name('admin.consents');
        Route::get('admin/consents.csv', [ConsentRegisterController::class, 'export'])->middleware('throttle:10,1')->name('admin.consents.export');

        Route::prefix('admin/kyc')->name('admin.kyc.')->group(function () {
            Route::get('/', [KycQueueController::class, 'index'])->name('index');
            Route::get('{verification}', [KycQueueController::class, 'show'])->name('show');
            Route::post('{verification}/decision', [KycQueueController::class, 'decide'])->name('decide');
        });
    });
});

// Guardian pages: reached from the private link in the invitation; no account needed.
Route::middleware('throttle:30,1')->prefix('guardian/{token}')->name('guardian.')->group(function () {
    Route::get('/', [GuardianController::class, 'show'])->name('show');
    Route::post('code', [GuardianController::class, 'sendCode'])->middleware('throttle:5,1')->name('code');
    Route::post('verify', [GuardianController::class, 'verify'])->name('verify');
    Route::post('consent', [GuardianController::class, 'consent'])->name('consent');
    Route::post('withdraw', [GuardianController::class, 'withdraw'])->name('withdraw');
    Route::post('offers/{mentorshipRequest}', [GuardianOfferController::class, 'decide'])->name('offers.decide');
});
