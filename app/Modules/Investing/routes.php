<?php

// Investing module routes (Team C). Loaded with the "web" middleware and the "investing." name prefix.

use App\Modules\Investing\Http\Controllers\InvestorOnboardingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('investor/onboarding/{step?}', [InvestorOnboardingController::class, 'show'])->name('onboarding');
    Route::put('investor/onboarding/{step}', [InvestorOnboardingController::class, 'update'])->name('onboarding.update');
    Route::get('investor/membership', [InvestorOnboardingController::class, 'membership'])->name('membership');
    Route::put('investor/membership', [InvestorOnboardingController::class, 'choosePlan'])->name('membership.update');
});
