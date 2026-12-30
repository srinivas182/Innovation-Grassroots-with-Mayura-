<?php

// Ventures module routes (Team C). Loaded with the "web" middleware and the "ventures." name prefix.

use App\Modules\Ventures\Http\Controllers\Admin\DueDiligenceController;
use App\Modules\Ventures\Http\Controllers\Admin\IdeaDealsController;
use App\Modules\Ventures\Http\Controllers\BbbeeReportController;
use App\Modules\Ventures\Http\Controllers\CopilotController;
use App\Modules\Ventures\Http\Controllers\DataRoomController;
use App\Modules\Ventures\Http\Controllers\DocumentController;
use App\Modules\Ventures\Http\Controllers\Growth\GrowController;
use App\Modules\Ventures\Http\Controllers\Growth\IncubationController;
use App\Modules\Ventures\Http\Controllers\Growth\ReferralAdminController;
use App\Modules\Ventures\Http\Controllers\IdeaBankController;
use App\Modules\Ventures\Http\Controllers\IdeaController;
use App\Modules\Ventures\Http\Controllers\IdeaMarketController;
use App\Modules\Ventures\Http\Controllers\IdeaOfferController;
use App\Modules\Ventures\Http\Controllers\IdeaTeamController;
use App\Modules\Ventures\Http\Controllers\MentorApprovalController;
use App\Modules\Ventures\Http\Controllers\PitchController;
use App\Modules\Ventures\Http\Controllers\PrototypeController;
use App\Modules\Ventures\Http\Controllers\ReviewController;
use App\Modules\Ventures\Http\Controllers\VentureController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('ventures', [VentureController::class, 'index'])->name('index');
    Route::get('ventures/create', [VentureController::class, 'create'])->name('create');
    Route::post('ventures', [VentureController::class, 'store'])->name('store');
    Route::get('ventures/{venture}/setup/{step}', [VentureController::class, 'setup'])->name('setup');
    Route::patch('ventures/{venture}', [VentureController::class, 'update'])->name('update');
    Route::put('ventures/{venture}/people', [VentureController::class, 'updatePeople'])->name('people.update');
    Route::post('ventures/{venture}/submit', [VentureController::class, 'submit'])->name('submit');

    Route::get('ventures/{venture}/pitch', [PitchController::class, 'edit'])->name('pitch.edit');
    Route::patch('ventures/{venture}/pitch/story', [PitchController::class, 'updateStory'])->name('pitch.story');
    Route::patch('ventures/{venture}/pitch/deal', [PitchController::class, 'updateDeal'])->name('pitch.deal');
    Route::post('ventures/{venture}/pitch/deck', [PitchController::class, 'uploadDeck'])->middleware('throttle:10,1')->name('pitch.deck');
    Route::patch('ventures/{venture}/pitch/videos', [PitchController::class, 'updateVideos'])->name('pitch.videos');
    // S19.1 prototype evidence for the venture passport.
    Route::post('ventures/{venture}/prototype', [PrototypeController::class, 'store'])->middleware('throttle:20,1')->name('prototype.store');
    Route::delete('ventures/{venture}/prototype/{evidence}', [PrototypeController::class, 'destroy'])->name('prototype.destroy');
    // S23.4 B-BBEE profile of ventures (reporting only).
    Route::get('admin/reports/bbbee', [BbbeeReportController::class, 'index'])->name('admin.bbbee');
    Route::get('admin/reports/bbbee.xlsx', [BbbeeReportController::class, 'export'])->middleware('throttle:10,1')->name('admin.bbbee.export');
    Route::get('admin/prototypes', [PrototypeController::class, 'index'])->name('admin.prototypes');
    Route::post('admin/prototypes/{evidence}', [PrototypeController::class, 'verify'])->name('admin.prototypes.verify');
    Route::post('ventures/{venture}/pitch/ready', [PitchController::class, 'markReady'])->name('pitch.ready');
    Route::post('ventures/{venture}/pitch/gaps', [PitchController::class, 'explainGaps'])->middleware('throttle:10,1')->name('pitch.gaps');
    Route::delete('ventures/{venture}/pitch/gaps/{interaction}', [PitchController::class, 'dismissGaps'])->name('pitch.gaps.dismiss');
    Route::post('ventures/{venture}/approval/request', [MentorApprovalController::class, 'request'])->name('approval.request');
    Route::get('ventures/{venture}/approval', [MentorApprovalController::class, 'show'])->name('approval');
    Route::post('ventures/{venture}/approval', [MentorApprovalController::class, 'approve'])->name('approval.approve');

    // S60 Grow: the five stages after registration (pitching, market access, incubation, commercialisation, referral support).
    Route::get('ventures/{venture}/grow', [GrowController::class, 'show'])->name('grow');
    Route::post('ventures/{venture}/grow/incubation/{intake}', [GrowController::class, 'apply'])->middleware('throttle:10,1')->name('grow.apply');
    Route::post('ventures/{venture}/grow/incubation-applications/{application}/withdraw', [GrowController::class, 'withdraw'])->name('grow.withdraw');
    Route::post('ventures/{venture}/grow/traction', [GrowController::class, 'traction'])->middleware('throttle:30,1')->name('grow.traction');
    Route::post('ventures/{venture}/grow/referrals', [GrowController::class, 'refer'])->middleware('throttle:10,1')->name('grow.refer');
    Route::post('ventures/{venture}/grow/referrals/{referral}', [GrowController::class, 'outcome'])->name('grow.outcome');
    Route::get('organisations/{organisation}/incubation', [IncubationController::class, 'index'])->name('incubation.index');
    Route::post('organisations/{organisation}/incubation', [IncubationController::class, 'store'])->middleware('throttle:20,1')->name('incubation.store');
    Route::post('incubation-intakes/{intake}/close', [IncubationController::class, 'close'])->name('incubation.close');
    Route::post('incubation-applications/{application}/decide', [IncubationController::class, 'decide'])->name('incubation.decide');
    Route::get('admin/venture-referrals', [ReferralAdminController::class, 'index'])->name('admin.referrals');
    Route::post('admin/venture-referrals/{referral}', [ReferralAdminController::class, 'act'])->name('admin.referrals.act');

    // S4-C Review status, submission, questions, listing preview and AI copilot (founders).
    Route::get('ventures/{venture}/review', [ReviewController::class, 'status'])->name('review');
    Route::post('ventures/{venture}/review', [ReviewController::class, 'submit'])->name('review.submit');
    Route::post('ventures/{venture}/review/messages', [ReviewController::class, 'message'])->middleware('throttle:20,1')->name('review.message');
    Route::get('ventures/{venture}/preview', [ReviewController::class, 'preview'])->name('preview');
    Route::get('ventures/{venture}/copilot', [CopilotController::class, 'index'])->name('copilot');
    Route::post('ventures/{venture}/copilot', [CopilotController::class, 'draft'])->middleware('throttle:10,1')->name('copilot.draft');
    Route::post('ventures/{venture}/copilot/{interaction}', [CopilotController::class, 'decide'])->name('copilot.decide');

    // S4-C Due-diligence queue and workspace (staff).
    Route::prefix('admin/reviews')->name('admin.reviews.')->group(function () {
        Route::get('/', [DueDiligenceController::class, 'index'])->name('index');
        Route::get('{review}', [DueDiligenceController::class, 'show'])->name('show');
        Route::post('{review}/assign', [DueDiligenceController::class, 'assign'])->name('assign');
        Route::post('{review}/documents/{document}', [DueDiligenceController::class, 'document'])->name('document');
        Route::patch('{review}/items/{item}', [DueDiligenceController::class, 'updateItem'])->name('items');
        Route::patch('{review}/assessment', [DueDiligenceController::class, 'assess'])->name('assess');
        Route::post('{review}/thesis-draft', [DueDiligenceController::class, 'draftThesis'])->middleware('throttle:10,1')->name('thesis.draft');
        Route::post('{review}/thesis-draft/{interaction}', [DueDiligenceController::class, 'decideDraft'])->name('thesis.decide');
        Route::post('{review}/messages', [DueDiligenceController::class, 'message'])->name('message');
        Route::post('{review}/decision', [DueDiligenceController::class, 'decide'])->name('decide');
    });

    Route::get('ventures/{venture}/data-room', [DataRoomController::class, 'show'])->name('data-room');
    Route::post('ventures/{venture}/data-room/folders', [DataRoomController::class, 'storeFolder'])->name('folders.store');
    Route::patch('ventures/{venture}/data-room/folders/{folder}', [DataRoomController::class, 'updateFolder'])->name('folders.update');
    Route::delete('ventures/{venture}/data-room/folders/{folder}', [DataRoomController::class, 'destroyFolder'])->name('folders.destroy');
    Route::patch('ventures/{venture}/data-room/nda', [DataRoomController::class, 'updateNda'])->name('nda.update');
    Route::get('ventures/{venture}/nda', [DataRoomController::class, 'showNda'])->name('nda.show');
    Route::post('ventures/{venture}/nda/code', [DataRoomController::class, 'sendNdaCode'])->middleware('throttle:5,10')->name('nda.code');
    Route::post('ventures/{venture}/nda', [DataRoomController::class, 'acceptNda'])->middleware('throttle:10,1')->name('nda.accept');

    Route::post('ventures/{venture}/documents', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    // Signed, short-lived link; the policy is checked again on every download.
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->middleware(['signed', 'throttle:60,1'])->name('documents.download');
});

// S8-C Idea Bank: innovators register ideas; buyers unlock them with an NDA, make offers and negotiate.
Route::get('idea-bank/verify', [IdeaController::class, 'verify'])->middleware('throttle:30,1,idea-verify')->name('idea-bank.verify');
// S55 The public idea marketplace: categories, featured ideas and teasers, no account needed.
// S59 Anyone can check a transaction completion certificate (no names shown).
Route::get('idea-deals/verify/{code}', [IdeaMarketController::class, 'verify'])->middleware('throttle:30,1')->name('idea-deals.verify');
Route::get('idea-market', [IdeaMarketController::class, 'index'])->middleware('throttle:120,1')->name('idea-market');
Route::get('idea-market/{idea:slug}', [IdeaMarketController::class, 'show'])->middleware('throttle:120,1')->name('idea-market.show');
Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('ideas', [IdeaController::class, 'index'])->name('ideas.index');
    Route::post('ideas', [IdeaController::class, 'store'])->middleware('throttle:20,60,ideas-store')->name('ideas.store');
    Route::get('ideas/{idea}', [IdeaController::class, 'show'])->name('ideas.show');
    Route::put('ideas/{idea}', [IdeaController::class, 'update'])->name('ideas.update');
    Route::post('ideas/{idea}/register', [IdeaController::class, 'register'])->name('ideas.register');
    Route::post('idea-bank/payout-account', [IdeaController::class, 'bank'])->middleware('throttle:10,1')->name('ideas.bank');
    Route::post('ideas/{idea}/withdraw', [IdeaController::class, 'withdraw'])->name('ideas.withdraw');
    // S55 a featured spot at the top of the category.
    Route::post('ideas/{idea}/feature', [IdeaController::class, 'feature'])->middleware('throttle:10,60')->name('ideas.feature');
    Route::get('ideas/{idea}/certificate', [IdeaController::class, 'certificate'])->name('ideas.certificate');

    // S19.4 readiness, "find me a team" and escrow for idea deals.
    Route::put('ideas/{idea}/readiness', [IdeaController::class, 'readiness'])->name('ideas.readiness');
    Route::get('idea-teams', [IdeaTeamController::class, 'index'])->name('idea-teams.index');
    Route::post('idea-teams/{idea}', [IdeaTeamController::class, 'interest'])->middleware('throttle:20,60')->name('idea-teams.interest');
    Route::post('idea-team-interests/{interest}', [IdeaTeamController::class, 'respond'])->name('idea-teams.respond');
    Route::get('admin/idea-deals', [IdeaDealsController::class, 'index'])->name('admin.idea-deals');
    Route::post('admin/idea-deals/settings', [IdeaDealsController::class, 'settings'])->name('admin.idea-deals.settings');
    Route::post('admin/idea-deals/market', [IdeaDealsController::class, 'market'])->name('admin.idea-deals.market');
    Route::post('admin/idea-deals/ideas/{idea:id}', [IdeaDealsController::class, 'idea'])->name('admin.idea-deals.idea');
    Route::post('admin/idea-deals/{offer}', [IdeaDealsController::class, 'act'])->name('admin.idea-deals.act');
    Route::get('idea-bank', [IdeaBankController::class, 'index'])->name('idea-bank.index');
    Route::get('idea-bank/profile', [IdeaBankController::class, 'profile'])->name('idea-bank.profile');
    Route::put('idea-bank/profile', [IdeaBankController::class, 'saveProfile'])->name('idea-bank.profile.update');
    Route::get('idea-bank/deals', [IdeaBankController::class, 'deals'])->name('idea-bank.deals');
    Route::post('idea-bank/unlocks', [IdeaBankController::class, 'buyUnlocks'])->middleware('throttle:10,60')->name('idea-bank.unlocks');
    Route::get('idea-bank/{idea}', [IdeaBankController::class, 'show'])->name('idea-bank.show');
    Route::post('idea-bank/{idea}/unlock', [IdeaBankController::class, 'unlock'])->middleware('throttle:20,60,idea-unlock')->name('idea-bank.unlock');
    Route::post('idea-bank/{idea}/offers', [IdeaOfferController::class, 'store'])->middleware('throttle:20,60,idea-offer')->name('idea-bank.offer');
    Route::get('idea-offers/{offer}', [IdeaOfferController::class, 'show'])->name('idea-offers.show');
    Route::get('idea-offers/{offer}/files/{kind}', [IdeaOfferController::class, 'file'])->whereIn('kind', ['proof', 'receipt', 'payout', 'invoice', 'certificate'])
        ->middleware('throttle:60,1')->name('idea-offers.file');
    Route::post('idea-offers/{offer}/paid', [IdeaOfferController::class, 'paid'])->middleware('throttle:10,60,idea-paid')->name('idea-offers.paid');
    Route::post('idea-offers/{offer}/respond', [IdeaOfferController::class, 'respond'])->middleware('throttle:60,60,idea-respond')->name('idea-offers.respond');
});
