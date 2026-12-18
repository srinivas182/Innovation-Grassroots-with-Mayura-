<?php

// Investing module routes (Team C). Loaded with the "web" middleware and the "investing." name prefix.

use App\Modules\Investing\Http\Controllers\ClubController;
use App\Modules\Investing\Http\Controllers\DealAdminController;
use App\Modules\Investing\Http\Controllers\DealWorkspaceController;
use App\Modules\Investing\Http\Controllers\DiasporaController;
use App\Modules\Investing\Http\Controllers\EscrowController;
use App\Modules\Investing\Http\Controllers\ExitAdminController;
use App\Modules\Investing\Http\Controllers\FicaController;
use App\Modules\Investing\Http\Controllers\FounderInvestorsController;
use App\Modules\Investing\Http\Controllers\FounderUpdatesController;
use App\Modules\Investing\Http\Controllers\InvestmentController;
use App\Modules\Investing\Http\Controllers\InvestorCheckController;
use App\Modules\Investing\Http\Controllers\InvestorOnboardingController;
use App\Modules\Investing\Http\Controllers\InvestorPortfolioController;
use App\Modules\Investing\Http\Controllers\MilestoneController;
use App\Modules\Investing\Http\Controllers\MilestoneReviewController;
use App\Modules\Investing\Http\Controllers\PartnerAdminController;
use App\Modules\Investing\Http\Controllers\PartnerOnboardingController;
use App\Modules\Investing\Http\Controllers\PartnerPortalController;
use App\Modules\Investing\Http\Controllers\PitchFeedController;
use App\Modules\Investing\Http\Controllers\StatementController;
use App\Modules\Investing\Http\Controllers\SyndicateController;
use Illuminate\Support\Facades\Route;

// S6-C2 public investor portfolio, only when the investor makes it public.
Route::get('investors/{investor}', [InvestorPortfolioController::class, 'show'])->whereNumber('investor')->middleware('throttle:60,1')->name('portfolio.show');

// S9-C2 public diaspora pages.
Route::get('diaspora', [DiasporaController::class, 'showcase'])->middleware('throttle:60,1,diaspora')->name('diaspora');
Route::get('diaspora/exchange-control', [DiasporaController::class, 'guidance'])->middleware('throttle:60,1,diaspora')->name('diaspora.guidance');

// S12.2 Escrow partner callbacks (no session or CSRF token; the state is read back from the partner's API).
Route::post('webhooks/escrow/{partner}', [EscrowController::class, 'callback'])->where('partner', '[a-z0-9_]+')->middleware('throttle:120,1,escrow-callback')->name('escrow.callback');

// S22.3 Licensed partners apply to work with the platform.
Route::get('partners/apply', [PartnerOnboardingController::class, 'create'])->name('partners.apply');
Route::post('partners/apply', [PartnerOnboardingController::class, 'store'])->middleware('throttle:5,1')->name('partners.apply.store');

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('escrow/{reference}', [EscrowController::class, 'show'])->where('reference', 'GE-[A-Z0-9]{8}')->name('escrow.show');
    Route::post('escrow/{reference}/pay', [EscrowController::class, 'pay'])->where('reference', 'GE-[A-Z0-9]{8}')->middleware('throttle:10,1,escrow-pay')->name('escrow.pay');
    // S13.2 Statements by tax year.
    Route::get('investor/statements', [StatementController::class, 'index'])->name('statements');
    Route::get('investor/statements/{year}', [StatementController::class, 'download'])->whereNumber('year')->middleware('throttle:20,1,statements')->name('statements.download');
    // S12.3 Investor FICA.
    // S15.4 The investor check before the first commitment.
    Route::get('investor/check', [InvestorCheckController::class, 'show'])->name('check');
    Route::post('investor/check', [InvestorCheckController::class, 'store'])->middleware('throttle:20,60,investor-check')->name('check.store');
    Route::get('investor/fica', [FicaController::class, 'show'])->name('fica');
    Route::post('investor/fica', [FicaController::class, 'store'])->middleware('throttle:5,60,fica')->name('fica.store');
    Route::get('admin/fica', [FicaController::class, 'admin'])->name('admin.fica');
    Route::get('admin/fica/{check}/proof', [FicaController::class, 'proof'])->name('admin.fica.proof');
    Route::post('admin/fica/{check}', [FicaController::class, 'decide'])->name('admin.fica.decide');
    Route::get('admin/escrow', [EscrowController::class, 'admin'])->name('admin.escrow');
    Route::get('admin/escrow/export', [EscrowController::class, 'export'])->middleware('throttle:10,1,escrow-export')->name('admin.escrow.export');
    Route::post('admin/escrow/{payment}', [EscrowController::class, 'act'])->name('admin.escrow.act');
    Route::put('admin/escrow/ventures/{venture}', [EscrowController::class, 'ventureToken'])->name('admin.escrow.venture');

    Route::get('investor/residency', [DiasporaController::class, 'residency'])->name('residency');
    Route::put('investor/residency', [DiasporaController::class, 'saveResidency'])->name('residency.update');
    Route::get('admin/diaspora', [DiasporaController::class, 'admin'])->name('admin.diaspora');
    Route::post('admin/diaspora/rates', [DiasporaController::class, 'setRate'])->name('admin.diaspora.rate');
    Route::post('admin/diaspora/rates/{currency}/automatic', [DiasporaController::class, 'automatic'])->where('currency', '[A-Z]{3}')->name('admin.diaspora.automatic');
    Route::post('admin/diaspora/showcase/{venture}', [DiasporaController::class, 'toggleShowcase'])->name('admin.diaspora.showcase');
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
    Route::post('documents/sign-code', [DealWorkspaceController::class, 'sendCode'])->middleware('throttle:5,10,sign-code')->name('sign-code');
    Route::put('investor/portfolio', [InvestorPortfolioController::class, 'update'])->name('portfolio.update');
    // S7-C investor portfolio, one page per investment, goals.
    Route::get('investor/portfolio', [InvestmentController::class, 'index'])->name('portfolio.index');
    Route::get('investor/portfolio/{venture}', [InvestmentController::class, 'show'])->name('investment.show');
    Route::put('investor/goals', [InvestmentController::class, 'goals'])->name('goals.update');
    // S9-C1 investment clubs; their passed proposals become syndicates (S14.2).
    Route::get('investor/clubs', [ClubController::class, 'index'])->name('clubs.index');
    Route::post('investor/clubs', [ClubController::class, 'store'])->middleware('throttle:10,60,club-create')->name('clubs.store');
    Route::post('investor/clubs/join', [ClubController::class, 'join'])->middleware('throttle:10,10,club-join')->name('clubs.join');
    Route::get('investor/clubs/{club}', [ClubController::class, 'show'])->name('clubs.show');
    Route::post('investor/clubs/{club}/pledges', [ClubController::class, 'pledge'])->name('clubs.pledge');
    Route::post('investor/clubs/{club}/proposals', [ClubController::class, 'propose'])->middleware('throttle:20,60,club-propose')->name('clubs.propose');
    Route::post('investor/clubs/{club}/leave', [ClubController::class, 'leave'])->name('clubs.leave');
    Route::post('investor/club-proposals/{proposal}/vote', [ClubController::class, 'vote'])->name('clubs.vote');
    // S14.1 Syndicates.
    Route::get('investor/syndicates', [SyndicateController::class, 'index'])->name('syndicates.index');
    Route::get('investor/syndicates/new', [SyndicateController::class, 'create'])->name('syndicates.create');
    Route::post('investor/syndicates', [SyndicateController::class, 'store'])->middleware('throttle:10,60,syndicate-open')->name('syndicates.store');
    Route::get('syndicates/{syndicate}', [SyndicateController::class, 'show'])->name('syndicates.show');
    Route::post('syndicates/{syndicate}/back', [SyndicateController::class, 'back'])->middleware('throttle:10,1,syndicate-back')->name('syndicates.back');
    Route::post('syndicates/{syndicate}/updates', [SyndicateController::class, 'postUpdate'])->middleware('throttle:10,60,syndicate-update')->name('syndicates.updates');
    Route::post('syndicate-leads/{lead}/follow', [SyndicateController::class, 'follow'])->whereNumber('lead')->name('syndicates.follow');
    Route::post('syndicates/{syndicate}/close', [SyndicateController::class, 'close'])->name('syndicates.close');
    Route::post('syndicates/{syndicate}/cancel', [SyndicateController::class, 'cancel'])->name('syndicates.cancel');
    Route::get('admin/syndicates', [SyndicateController::class, 'admin'])->name('admin.syndicates');
    Route::put('admin/syndicates/{syndicate}', [SyndicateController::class, 'nominee'])->name('admin.syndicates.nominee');
    // S7-C founders: monthly updates, plan, cap table and exits.
    Route::get('ventures/{venture}/updates', [FounderUpdatesController::class, 'updates'])->name('updates.index');
    Route::post('ventures/{venture}/updates', [FounderUpdatesController::class, 'store'])->middleware('throttle:20,60')->name('updates.store');
    Route::put('ventures/{venture}/plan', [FounderUpdatesController::class, 'plan'])->name('updates.plan');
    Route::get('ventures/{venture}/cap-table', [FounderUpdatesController::class, 'capTable'])->name('cap-table');
    Route::post('ventures/{venture}/exit', [FounderUpdatesController::class, 'recordExit'])->middleware('throttle:5,60')->name('exit.store');

    // Founders' side (FO-09 to FO-12).
    Route::get('ventures/{venture}/investors', [FounderInvestorsController::class, 'index'])->name('founder.index');
    // S15.1 Milestone plan.
    Route::get('ventures/{venture}/milestones', [MilestoneController::class, 'edit'])->name('milestones.edit');
    Route::put('ventures/{venture}/milestones', [MilestoneController::class, 'save'])->name('milestones.save');
    // S15.2 Evidence, mentor recommendation, staff decision and one appeal.
    Route::get('milestones/{milestone}', [MilestoneReviewController::class, 'show'])->whereNumber('milestone')->name('milestones.show');
    Route::get('milestones/{milestone}/evidence', [MilestoneReviewController::class, 'evidence'])->whereNumber('milestone')->name('milestones.evidence');
    Route::post('milestones/{milestone}/evidence', [MilestoneReviewController::class, 'submit'])->whereNumber('milestone')->middleware('throttle:10,60,milestone-evidence')->name('milestones.submit');
    Route::post('milestones/{milestone}/recommend', [MilestoneReviewController::class, 'recommend'])->whereNumber('milestone')->name('milestones.recommend');
    Route::post('milestones/{milestone}/decide', [MilestoneReviewController::class, 'decide'])->whereNumber('milestone')->name('milestones.decide');
    Route::post('milestones/{milestone}/appeal', [MilestoneReviewController::class, 'appeal'])->whereNumber('milestone')->name('milestones.appeal');
    Route::post('milestones/{milestone}/vote', [MilestoneReviewController::class, 'vote'])->whereNumber('milestone')->name('milestones.vote');
    Route::get('admin/milestones', [MilestoneReviewController::class, 'admin'])->name('admin.milestones');
    Route::post('investor-questions/{question}/answer', [FounderInvestorsController::class, 'answer'])->name('founder.answer');
    Route::post('investor-meetings/{meeting}/schedule', [FounderInvestorsController::class, 'schedule'])->name('founder.schedule');
    Route::post('ventures/{venture}/round', [FounderInvestorsController::class, 'closeRound'])->name('founder.round');
    Route::get('ventures/{venture}/statement', [FounderInvestorsController::class, 'statement'])->middleware('throttle:20,1,venture-statement')->name('founder.statement');

    // Back office.
    Route::get('admin/deals', [DealAdminController::class, 'index'])->name('admin.deals');
    // S12.1 Licensed partners and the active partner per role.
    Route::get('admin/partners', [PartnerAdminController::class, 'index'])->name('admin.partners');
    Route::post('admin/partners', [PartnerAdminController::class, 'store'])->name('admin.partners.store');
    Route::put('admin/partners/{partner}', [PartnerAdminController::class, 'update'])->name('admin.partners.update');
    Route::put('admin/partner-roles', [PartnerAdminController::class, 'assign'])->name('admin.partners.assign');
    Route::put('admin/partners/{partner}/checks', [PartnerAdminController::class, 'checks'])->name('admin.partners.checks');
    // S22.3 Partner onboarding, portal users and the partner portal.
    Route::get('admin/partner-applications', [PartnerOnboardingController::class, 'index'])->name('admin.partner-applications');
    Route::get('admin/partner-applications/{application}', [PartnerOnboardingController::class, 'show'])->name('admin.partner-applications.show');
    Route::put('admin/partner-applications/{application}/checks/{key}', [PartnerOnboardingController::class, 'check'])->name('admin.partner-applications.check');
    Route::post('admin/partner-applications/{application}/contract', [PartnerOnboardingController::class, 'contract'])->name('admin.partner-applications.contract');
    Route::post('admin/partner-applications/{application}/submit', [PartnerOnboardingController::class, 'submit'])->name('admin.partner-applications.submit');
    Route::post('admin/partner-applications/{application}/decision', [PartnerOnboardingController::class, 'decide'])->name('admin.partner-applications.decide');
    Route::post('admin/partners/{partner}/users', [PartnerOnboardingController::class, 'addUser'])->name('admin.partners.users.add');
    Route::delete('admin/partners/{partner}/users/{user}', [PartnerOnboardingController::class, 'removeUser'])->name('admin.partners.users.remove');
    Route::get('partner', [PartnerPortalController::class, 'index'])->name('partner.portal');
    Route::post('partner/reports', [PartnerPortalController::class, 'report'])->middleware('throttle:30,1')->name('partner.report');
    Route::post('admin/partners/{partner}/test', [PartnerAdminController::class, 'test'])->middleware('throttle:10,1,partner-test')->name('admin.partners.test');
    Route::put('admin/deals/settings', [DealAdminController::class, 'updateSettings'])->name('admin.deals.settings');
    Route::put('admin/deals/templates/{template}', [DealAdminController::class, 'updateTemplate'])->name('admin.deals.template');
    Route::post('admin/deals/templates/{template}/review', [DealAdminController::class, 'review'])->name('admin.deals.review');
    Route::post('admin/deals/rounds/{round}', [DealAdminController::class, 'verify'])->name('admin.deals.verify');
    Route::post('admin/deals/waive/{venture}', [DealAdminController::class, 'waive'])->name('admin.deals.waive');
    Route::get('admin/exits', [ExitAdminController::class, 'index'])->name('admin.exits');
    Route::post('admin/exits/{exit}', [ExitAdminController::class, 'decide'])->name('admin.exits.decide');

    Route::delete('investor/pitches/{venture}/summary', [PitchFeedController::class, 'dismissSummary'])->name('pitches.summary.dismiss');
});
