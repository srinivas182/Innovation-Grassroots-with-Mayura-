<?php

// Investing module routes (Team C). Loaded with the "web" middleware and the "investing." name prefix.

use App\Modules\Investing\Http\Controllers\DealAdminController;
use App\Modules\Investing\Http\Controllers\DealWorkspaceController;
use App\Modules\Investing\Http\Controllers\FounderInvestorsController;
use App\Modules\Investing\Http\Controllers\InvestorOnboardingController;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Http\Controllers\PitchFeedController;
use Illuminate\Support\Facades\Route;

// S6-C2 public investor portfolio, only when the investor makes it public.
Route::get('investors/{investor}', [InvestorPortfolioController::class, 'show'])->whereNumber('investor')->middleware('throttle:60,1')->name('portfolio.show');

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
    // S6-C1 investor workspace and commitments.
    Route::get('investor/pitches/{venture}/workspace', [DealWorkspaceController::class, 'show'])->name('workspace.show');
    Route::post('investor/pitches/{venture}/questions', [DealWorkspaceController::class, 'ask'])->middleware('throttle:20,60')->name('workspace.ask');
    Route::post('investor/pitches/{venture}/meetings', [DealWorkspaceController::class, 'requestMeeting'])->middleware('throttle:10,60')->name('workspace.meeting');
    Route::post('investor/pitches/{venture}/notes', [DealWorkspaceController::class, 'note'])->name('workspace.note');
    Route::post('investor/pitches/{venture}/decision', [DealWorkspaceController::class, 'decide'])->name('workspace.decide');
    Route::post('investor/pitches/{venture}/commit', [DealWorkspaceController::class, 'commit'])->middleware('throttle:10,60')->name('workspace.commit');
    Route::post('investor/commitments/{commitment}/withdraw', [DealWorkspaceController::class, 'withdraw'])->name('commitments.withdraw');
    Route::post('documents/sign-code', [DealWorkspaceController::class, 'sendCode'])->middleware('throttle:5,10')->name('sign-code');
    Route::put('investor/portfolio', [InvestorPortfolioController::class, 'update'])->name('portfolio.update');

    // Founders' side (FO-09 to FO-12).
    Route::get('ventures/{venture}/investors', [FounderInvestorsController::class, 'index'])->name('founder.index');
    Route::post('investor-questions/{question}/answer', [FounderInvestorsController::class, 'answer'])->name('founder.answer');
    Route::post('investor-meetings/{meeting}/schedule', [FounderInvestorsController::class, 'schedule'])->name('founder.schedule');
    Route::post('ventures/{venture}/round', [FounderInvestorsController::class, 'closeRound'])->name('founder.round');

    // Back office.
    Route::get('admin/deals', [DealAdminController::class, 'index'])->name('admin.deals');
    Route::put('admin/deals/settings', [DealAdminController::class, 'updateSettings'])->name('admin.deals.settings');
    Route::put('admin/deals/templates/{template}', [DealAdminController::class, 'updateTemplate'])->name('admin.deals.template');
    Route::post('admin/deals/templates/{template}/review', [DealAdminController::class, 'review'])->name('admin.deals.review');
    Route::post('admin/deals/rounds/{round}', [DealAdminController::class, 'verify'])->name('admin.deals.verify');
    Route::post('admin/deals/waive/{venture}', [DealAdminController::class, 'waive'])->name('admin.deals.waive');

    Route::delete('investor/pitches/{venture}/summary', [PitchFeedController::class, 'dismissSummary'])->name('pitches.summary.dismiss');
});
