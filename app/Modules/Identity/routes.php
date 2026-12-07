<?php

// Identity module routes (Team A). Loaded with the "web" middleware and the "identity." name prefix.

use App\Modules\Identity\Http\Controllers\GuardianPendingController;
use App\Modules\Identity\Http\Controllers\MobileVerificationController;
use App\Modules\Identity\Http\Controllers\ProfileWizardController;
use App\Modules\Identity\Http\Controllers\Settings\PreferencesController;
use App\Modules\Identity\Http\Controllers\Settings\PrivacySettingsController;
use App\Modules\Identity\Http\Controllers\Settings\RoleSettingsController;
use App\Modules\Identity\Http\Controllers\Settings\SecuritySettingsController;
use App\Modules\Identity\Http\Controllers\TwoStepChallengeController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest')->group(function () {
    Route::get('login/code', [TwoStepChallengeController::class, 'show'])->name('two-step.show');
    Route::post('login/code', [TwoStepChallengeController::class, 'verify'])->middleware('throttle:10,1')->name('two-step.verify');
    Route::post('login/code/resend', [TwoStepChallengeController::class, 'resend'])->middleware('throttle:5,1')->name('two-step.resend');
});

Route::middleware('auth')->group(function () {
    Route::get('verify-mobile', [MobileVerificationController::class, 'show'])->name('mobile.show');
    Route::post('verify-mobile', [MobileVerificationController::class, 'verify'])->middleware('throttle:10,1')->name('mobile.verify');
    Route::post('verify-mobile/send', [MobileVerificationController::class, 'send'])->middleware('throttle:5,1')->name('mobile.send');
    Route::get('guardian-consent-pending', GuardianPendingController::class)->name('guardian.pending');

    Route::middleware('account.ready')->group(function () {
        Route::get('profile/setup', [ProfileWizardController::class, 'show'])->name('profile.show');
        Route::patch('profile/setup/{step}', [ProfileWizardController::class, 'update'])->name('profile.update');

        Route::get('settings/roles', [RoleSettingsController::class, 'edit'])->name('settings.roles');
        Route::patch('settings/roles', [RoleSettingsController::class, 'update'])->name('settings.roles.update');

        Route::get('settings/security', [SecuritySettingsController::class, 'edit'])->name('settings.security');
        Route::patch('settings/security/two-step', [SecuritySettingsController::class, 'updateTwoStep'])->name('settings.two-step');
        Route::delete('settings/security/sessions', [SecuritySettingsController::class, 'destroyOtherSessions'])->name('settings.sessions.destroy');

        Route::patch('settings/preferences', [PreferencesController::class, 'update'])->name('settings.preferences');

        Route::get('settings/privacy', [PrivacySettingsController::class, 'edit'])->name('settings.privacy');
        Route::get('settings/privacy/download', [PrivacySettingsController::class, 'download'])->middleware('throttle:3,1')->name('settings.privacy.download');

        Route::get('settings/billing', fn () => Inertia::render('settings/billing'))->name('settings.billing');
    });
});
