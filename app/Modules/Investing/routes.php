<?php

// Investing module routes (Team C). Loaded with the "web" middleware and the "investing." name prefix.

use App\Modules\Investing\Http\Controllers\InvestorOnboardingController;
use App\Modules\Investing\Http\Controllers\PitchFeedController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('investor/onboarding/{step?}', [InvestorOnboardingController::class, 'show'])->name('onboarding');
    Route::put('investor/onboarding/{step}', [InvestorOnboardingController::class, 'update'])->name('onboarding.update');
    Route::get('investor/membership', [InvestorOnboardingController::class, 'membership'])->name('membership');
    Route::put('investor/membership', [InvestorOnboardingController::class, 'choosePlan'])->name('membership.update');

    // S5-C: dashboard, pitch feed, watchlist, pitch detail and the AI data-room summary.
    Route::get('investor', [PitchFeedController::class, 'dashboard'])->name('dashboard');
    Route::get('investor/pitches', [PitchFeedController::class, 'index'])->name('pitches.index');
    Route::get('investor/pitches/{venture}', [PitchFeedController::class, 'show'])->name('pitches.show');
    Route::get('investor/pitches/{venture}/data-room', [PitchFeedController::class, 'dataRoom'])->name('pitches.data-room');
    Route::post('investor/pitches/{venture}/link', [PitchFeedController::class, 'answerLink'])->name('pitches.link');
    Route::post('investor/pitches/{venture}/watch', [PitchFeedController::class, 'watch'])->name('pitches.watch');
    Route::post('investor/pitches/{venture}/summary', [PitchFeedController::class, 'summarise'])->middleware('throttle:5,1')->name('pitches.summary');
    Route::delete('investor/pitches/{venture}/summary', [PitchFeedController::class, 'dismissSummary'])->name('pitches.summary.dismiss');
});
