<?php

// Ecosystem module routes (Team D). Loaded with the "web" middleware and the "ecosystem." name prefix.

use App\Modules\Ecosystem\Http\Controllers\Admin\CampusController;
use App\Modules\Ecosystem\Http\Controllers\Admin\FundingProgrammeController;
use App\Modules\Ecosystem\Http\Controllers\Admin\MediaController;
use App\Modules\Ecosystem\Http\Controllers\Admin\OrganisationVerificationController;
use App\Modules\Ecosystem\Http\Controllers\Admin\PageController as AdminPageController;
use App\Modules\Ecosystem\Http\Controllers\Admin\PlatformGoalController;
use App\Modules\Ecosystem\Http\Controllers\Admin\SettingsController;
use App\Modules\Ecosystem\Http\Controllers\Admin\StoryAdminController;
use App\Modules\Ecosystem\Http\Controllers\AmbassadorRewardsController;
use App\Modules\Ecosystem\Http\Controllers\ChallengeAdminController;
use App\Modules\Ecosystem\Http\Controllers\ChallengeController;
use App\Modules\Ecosystem\Http\Controllers\ChapterController;
use App\Modules\Ecosystem\Http\Controllers\CohortController;
use App\Modules\Ecosystem\Http\Controllers\EsdController;
use App\Modules\Ecosystem\Http\Controllers\EventController;
use App\Modules\Ecosystem\Http\Controllers\FundingApplicationController;
use App\Modules\Ecosystem\Http\Controllers\FundingHubController;
use App\Modules\Ecosystem\Http\Controllers\FundingReportController;
use App\Modules\Ecosystem\Http\Controllers\HubController;
use App\Modules\Ecosystem\Http\Controllers\OrganisationController;
use App\Modules\Ecosystem\Http\Controllers\PageController;
use App\Modules\Ecosystem\Http\Controllers\PilotCohortController;
use App\Modules\Ecosystem\Http\Controllers\PilotController;
use App\Modules\Ecosystem\Http\Controllers\ProviderController;
use App\Modules\Ecosystem\Http\Controllers\PublicSiteController;
use App\Modules\Ecosystem\Http\Controllers\ReferralController;
use App\Modules\Ecosystem\Http\Controllers\SponsorController;
use App\Modules\Ecosystem\Http\Controllers\StoryController;
use App\Modules\Ecosystem\Http\Controllers\SupplierController;
use Illuminate\Support\Facades\Route;

Route::get('impact', [PublicSiteController::class, 'impact'])->middleware('throttle:60,1')->name('impact');
// QA WEB-007 The help page the FAQ points to: answers, how to reach the team, and safety and status links.
Route::get('help', [PublicSiteController::class, 'help'])->middleware('throttle:60,1')->name('help');

// Content pages: legal pages have short addresses; everything else lives under /p/.
foreach (['privacy', 'terms', 'code-of-conduct'] as $slug) {
    Route::get($slug, [PageController::class, 'show'])->defaults('slug', $slug)->name('pages.'.$slug);
}
// S4-D Challenges are public once the organisation is verified and the challenge is published.
Route::get('challenges', [ChallengeController::class, 'index'])->middleware('throttle:60,1')->name('challenges.index');
Route::get('challenges/{challenge}', [ChallengeController::class, 'show'])->middleware('throttle:60,1')->name('challenges.show');

// SO-03 Branded organisation page (public once verified).
Route::get('o/{organisation}', [OrganisationController::class, 'show'])->middleware('throttle:60,1')->name('organisations.show');

// S7-D founder stories, public venture pages and the SA Startup Funding Report.
Route::middleware('throttle:60,1')->group(function () {
    Route::get('stories', [StoryController::class, 'index'])->name('stories.index');
    Route::get('stories/{slug}', [StoryController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('stories.show');
    Route::get('startups', [StoryController::class, 'ventures'])->name('startups.index');
    Route::get('startups/{slug}', [StoryController::class, 'venture'])->where('slug', '[a-z0-9-]+')->name('startups.show');
    Route::get('funding-report', [FundingReportController::class, 'index'])->name('report.index');
    Route::get('funding-report/{quarter}', [FundingReportController::class, 'show'])->where('quarter', '\d{4}-q[1-4]')->name('report.show');
});
Route::get('funding-report/{quarter}.csv', [FundingReportController::class, 'csv'])->where('quarter', '\d{4}-q[1-4]')->middleware(['auth', 'throttle:20,1'])->name('report.csv');

Route::get('p/{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('pages.show');

// S7-B: chapter referral links, and the password link sent after an assisted sign-up at a hub.
Route::get('r/{code}/c/{challenge:slug}', [ChapterController::class, 'challenge'])->where('code', '[a-z0-9]+')->middleware('throttle:60,1')->name('referral.challenge');
Route::get('r/{code}', [ChapterController::class, 'referral'])->where('code', '[a-z0-9]+')->middleware('throttle:60,1')->name('referral');
Route::middleware(['guest', 'signed', 'throttle:10,1'])->group(function () {
    Route::get('welcome/{user}', [HubController::class, 'welcome'])->name('welcome');
    Route::post('welcome/{user}', [HubController::class, 'setPassword'])->name('welcome.store');
});

Route::middleware(['auth', 'account.ready'])->group(function () {
    // S11.2 Day-7 and day-30 check-ins, and the pilot cohort's health.
    Route::get('check-in', [PilotCohortController::class, 'checkin'])->name('checkin');
    Route::post('check-in/{survey}', [PilotCohortController::class, 'answer'])->middleware('throttle:10,1,checkin')->name('checkin.answer');
    Route::get('admin/pilot', [PilotCohortController::class, 'admin'])->name('admin.pilot');
    Route::get('admin/pilot/export', [PilotCohortController::class, 'export'])->middleware('throttle:10,1,pilot-export')->name('admin.pilot.export');
    Route::put('admin/pilot/cohorts/{cohort}', [PilotCohortController::class, 'toggle'])->name('admin.pilot.toggle');

    // S8-D: referrals for everyone and ESD reports.
    Route::get('referrals', [ReferralController::class, 'show'])->name('referrals.show');
    Route::get('organisations/{organisation}/esd', [EsdController::class, 'index'])->name('esd.index');
    Route::post('organisations/{organisation}/esd', [EsdController::class, 'store'])->name('esd.store');
    Route::delete('organisations/{organisation}/esd/{contribution}', [EsdController::class, 'destroy'])->name('esd.destroy');
    Route::get('organisations/{organisation}/esd.xlsx', [EsdController::class, 'export'])->middleware('throttle:20,1,esd-export')->name('esd.export');
    Route::get('organisations/{organisation}/chapter', [ChapterController::class, 'show'])->name('chapter.show');
    Route::post('organisations/{organisation}/ambassadors', [ChapterController::class, 'addAmbassador'])->name('chapter.ambassadors');
    Route::get('organisations/{organisation}/participation.csv', [ChapterController::class, 'export'])->name('chapter.export');
    // S22.4 Sponsor-funded ambassador rewards.
    Route::put('organisations/{organisation}/rewards', [AmbassadorRewardsController::class, 'settings'])->name('chapter.rewards');
    Route::put('ambassador/payout-details', [AmbassadorRewardsController::class, 'details'])->middleware('throttle:10,1')->name('ambassador.payout-details');
    Route::get('admin/ambassador-payouts', [AmbassadorRewardsController::class, 'index'])->name('admin.ambassador-payouts');
    Route::post('admin/ambassador-payouts', [AmbassadorRewardsController::class, 'build'])->name('admin.ambassador-payouts.build');
    Route::post('admin/ambassador-payouts/{run}/approve', [AmbassadorRewardsController::class, 'approve'])->name('admin.ambassador-payouts.approve');
    Route::get('admin/ambassador-payouts/{run}/statement.xlsx', [AmbassadorRewardsController::class, 'statement'])->name('admin.ambassador-payouts.statement');
    Route::post('admin/ambassador-payout-lines/{line}/hold', [AmbassadorRewardsController::class, 'hold'])->name('admin.ambassador-payouts.hold');
    Route::post('admin/ambassador-payout-lines/{line}/paid', [AmbassadorRewardsController::class, 'paid'])->name('admin.ambassador-payouts.paid');
    // S23.2 Sponsor organisations and the sponsor portal.
    Route::post('admin/ambassador-sponsors', [AmbassadorRewardsController::class, 'link'])->name('admin.ambassador-sponsors');
    // S23.3 Two keys and escrow payouts.
    Route::post('admin/ambassador-payouts/{run}/release', [AmbassadorRewardsController::class, 'release'])->name('admin.ambassador-payouts.release');
    Route::post('admin/ambassador-payouts/{run}/reopen', [AmbassadorRewardsController::class, 'reopen'])->name('admin.ambassador-payouts.reopen');
    Route::post('sponsor/runs/{run}/approve', [SponsorController::class, 'approve'])->middleware('throttle:10,1')->name('sponsor.runs.approve');
    Route::post('sponsor/runs/{run}/decline', [SponsorController::class, 'decline'])->name('sponsor.runs.decline');
    Route::post('sponsor/runs/{run}/check-payment', [SponsorController::class, 'checkPayment'])->middleware('throttle:20,1')->name('sponsor.runs.check-payment');
    Route::post('sponsor/runs/{run}/test-payment', [SponsorController::class, 'testPayment'])->name('sponsor.runs.test-payment');
    Route::get('sponsor', [SponsorController::class, 'index'])->name('sponsor.portal');
    Route::put('sponsor/{organisation}/profile', [SponsorController::class, 'profile'])->name('sponsor.profile');
    Route::put('sponsor/{organisation}/chapters/{chapter}', [SponsorController::class, 'chapter'])->name('sponsor.chapter');
    Route::get('organisations/{organisation}/assist', [HubController::class, 'show'])->name('hub.show');
    Route::post('organisations/{organisation}/assist', [HubController::class, 'store'])->middleware('throttle:30,60')->name('hub.store');
    Route::post('organisations/{organisation}/assist/{person}/resend', [HubController::class, 'resend'])->middleware('throttle:10,60')->name('hub.resend');

    Route::get('funding', [FundingHubController::class, 'index'])->name('funding');
    Route::post('funding/{programme}/track', [FundingApplicationController::class, 'store'])->name('funding.track');
    Route::patch('funding/applications/{application}', [FundingApplicationController::class, 'update'])->name('funding.applications.update');
    Route::delete('funding/applications/{application}', [FundingApplicationController::class, 'destroy'])->name('funding.applications.destroy');

    Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::post('organisations', [OrganisationController::class, 'store'])->middleware('throttle:10,1')->name('organisations.store');
    Route::get('organisations/{organisation}', [OrganisationController::class, 'dashboard'])->name('organisations.dashboard');
    Route::post('organisations/{organisation}', [OrganisationController::class, 'update'])->name('organisations.update');
    Route::post('organisations/{organisation}/admins', [OrganisationController::class, 'addAdmin'])->name('organisations.admins');
    Route::post('organisations/{organisation}/programmes', [CohortController::class, 'storeProgramme'])->name('programmes.store');
    Route::patch('programmes/{programme}', [CohortController::class, 'updateProgramme'])->name('programmes.update');
    Route::post('programmes/{programme}/cohorts', [CohortController::class, 'storeCohort'])->name('cohorts.store');
    Route::get('cohorts/{cohort}', [CohortController::class, 'show'])->name('cohorts.show');
    Route::post('cohorts/{cohort}/participants', [CohortController::class, 'importParticipants'])->middleware('throttle:20,1')->name('cohorts.participants');
    Route::post('cohorts/{cohort}/invites', [CohortController::class, 'sendInvites'])->middleware('throttle:5,1')->name('cohorts.invites');
    Route::post('cohorts/{cohort}/teams', [CohortController::class, 'addTeam'])->name('cohorts.teams');
    Route::post('cohorts/{cohort}/mentors', [CohortController::class, 'assignMentor'])->name('cohorts.mentors');
    Route::post('cohorts/{cohort}/goals', [CohortController::class, 'storeGoal'])->name('cohorts.goals');
    Route::get('cohorts/{cohort}/report.csv', [CohortController::class, 'export'])->name('cohorts.export');
    Route::post('cohorts/{cohort}/complete', [CohortController::class, 'complete'])->name('cohorts.complete');
    Route::post('challenges/{challenge}/entries', [ChallengeController::class, 'submit'])->middleware('throttle:10,1')->name('challenges.submit');
    Route::post('challenges/{challenge}/nda', [ChallengeController::class, 'acceptNda'])->name('challenges.nda');
    Route::get('judging', [ChallengeController::class, 'judging'])->name('judging.index');
    Route::get('judging/{challenge}', [ChallengeController::class, 'judge'])->name('judging.show');
    Route::post('judging/{challenge}/{submission}', [ChallengeController::class, 'score'])->name('judging.score');
    Route::get('organisations/{organisation}/challenges', [ChallengeAdminController::class, 'index'])->name('challenges.admin');
    Route::post('organisations/{organisation}/challenges', [ChallengeAdminController::class, 'store'])->name('challenges.store');
    Route::get('challenges/{challenge}/edit', [ChallengeAdminController::class, 'edit'])->name('challenges.edit');
    Route::put('challenges/{challenge}', [ChallengeAdminController::class, 'update'])->name('challenges.update');
    Route::post('challenges/{challenge}/publish', [ChallengeAdminController::class, 'publish'])->name('challenges.publish');
    Route::get('challenges/{challenge}/manage', [ChallengeAdminController::class, 'manage'])->name('challenges.manage');
    Route::post('challenges/{challenge}/judges', [ChallengeAdminController::class, 'addJudge'])->name('challenges.judges');
    Route::delete('challenges/{challenge}/judges/{judge}', [ChallengeAdminController::class, 'removeJudge'])->name('challenges.judges.remove');
    Route::post('challenges/{challenge}/entries/{submission}/decision', [ChallengeAdminController::class, 'decide'])->name('challenges.decide');
    Route::post('challenges/{challenge}/announce', [ChallengeAdminController::class, 'announce'])->name('challenges.announce');
    Route::post('challenges/{challenge}/close', [ChallengeAdminController::class, 'closeEarly'])->name('challenges.close');
    Route::get('challenges/{challenge}/results.csv', [ChallengeAdminController::class, 'export'])->name('challenges.export');
    // S6-D1 service providers.
    Route::get('providers', [ProviderController::class, 'index'])->name('providers.index');
    Route::get('providers/{provider}', [ProviderController::class, 'show'])->name('providers.show');
    Route::post('providers/{provider}/quotes', [ProviderController::class, 'requestQuote'])->middleware('throttle:20,60')->name('providers.request');
    Route::get('quotes', [ProviderController::class, 'quotes'])->name('quotes.index');
    Route::post('quotes/{quote}/respond', [ProviderController::class, 'respond'])->name('quotes.respond');
    Route::post('quotes/{quote}/review', [ProviderController::class, 'review'])->name('quotes.review');
    Route::post('quotes/{quote}/quote', [ProviderController::class, 'quote'])->name('quotes.quote');
    Route::get('provider', [ProviderController::class, 'dashboard'])->name('provider.dashboard');
    Route::post('provider/profile', [ProviderController::class, 'saveProfile'])->name('provider.save');
    Route::get('admin/providers', [ProviderController::class, 'admin'])->name('providers.admin');
    Route::post('admin/providers/{provider}', [ProviderController::class, 'verify'])->name('providers.verify');

    // S6-D2 events (managing and registering; the listing and pages are public below).
    Route::get('events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('events', [EventController::class, 'store'])->name('events.store');
    Route::put('events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::post('events/{event}/register', [EventController::class, 'register'])->name('events.register');
    Route::delete('events/{event}/register', [EventController::class, 'cancel'])->name('events.cancel');
    Route::put('events/{event}/pitches', [EventController::class, 'pitches'])->name('events.pitches');
    Route::put('events/{event}/attendance', [EventController::class, 'attendance'])->name('events.attendance');

    // S5-D1 pilots.
    Route::get('pilots', [PilotController::class, 'index'])->name('pilots.index');
    Route::get('pilots/briefs/{brief}', [PilotController::class, 'brief'])->name('pilots.brief');
    Route::post('pilots/briefs/{brief}/apply', [PilotController::class, 'apply'])->middleware('throttle:10,1')->name('pilots.apply');
    Route::post('pilots/briefs/{brief}/publish', [PilotController::class, 'publish'])->name('pilots.publish');
    Route::get('pilots/{pilot}', [PilotController::class, 'show'])->whereNumber('pilot')->name('pilots.show');
    Route::post('pilots/{pilot}/accept', [PilotController::class, 'accept'])->name('pilots.accept');
    Route::post('pilots/{pilot}/decision', [PilotController::class, 'decide'])->name('pilots.decide');
    Route::post('pilots/{pilot}/milestones', [PilotController::class, 'storeMilestone'])->name('pilots.milestones.store');
    Route::delete('pilots/{pilot}/milestones/{milestone}', [PilotController::class, 'destroyMilestone'])->name('pilots.milestones.destroy');
    Route::post('pilots/{pilot}/milestones/{milestone}/evidence', [PilotController::class, 'submitEvidence'])->middleware('throttle:20,1')->name('pilots.milestones.evidence');
    Route::post('pilots/{pilot}/milestones/{milestone}/sign-off', [PilotController::class, 'signOff'])->name('pilots.milestones.sign-off');
    Route::post('pilots/{pilot}/results', [PilotController::class, 'complete'])->name('pilots.complete');
    Route::post('pilots/{pilot}/agreement', [PilotController::class, 'prepareAgreement'])->middleware('throttle:10,1')->name('pilots.agreement');
    Route::delete('pilots/{pilot}/agreement', [PilotController::class, 'withdrawAgreement'])->name('pilots.agreement.withdraw');
    Route::get('organisations/{organisation}/pilots', [PilotController::class, 'manage'])->name('pilots.manage');
    Route::post('organisations/{organisation}/pilots', [PilotController::class, 'storeBrief'])->name('pilots.briefs.store');

    // S5-D2 supplier readiness.
    Route::get('ventures/{venture}/supplier', [SupplierController::class, 'show'])->name('supplier.show');
    Route::post('ventures/{venture}/supplier/{kind}', [SupplierController::class, 'store'])->middleware('throttle:20,1')->name('supplier.store');
    Route::get('organisations/{organisation}/suppliers', [SupplierController::class, 'search'])->name('suppliers.search');

    Route::get('join/{code}', [CohortController::class, 'join'])->where('code', '[A-Za-z0-9]{8}')->name('cohorts.join');

    Route::prefix('admin')->name('admin.')->group(function () {
        // S27 Campuses for campus ambassadors (one a campus).
        Route::get('campuses', [CampusController::class, 'index'])->name('campuses.index');
        Route::post('campuses', [CampusController::class, 'store'])->name('campuses.store');
        Route::post('campuses/import', [CampusController::class, 'import'])->middleware('throttle:10,1')->name('campuses.import');
        Route::patch('campuses/{campus}', [CampusController::class, 'update'])->name('campuses.update');
        Route::post('campuses/{campus}/release', [CampusController::class, 'release'])->name('campuses.release');
        Route::get('organisations', [OrganisationVerificationController::class, 'index'])->name('organisations.index');
        Route::post('organisations/{organisation}/verify', [OrganisationVerificationController::class, 'verify'])->name('organisations.verify');

        Route::get('funding', [FundingProgrammeController::class, 'index'])->name('funding.index');
        Route::get('funding/create', [FundingProgrammeController::class, 'create'])->name('funding.create');
        Route::post('funding', [FundingProgrammeController::class, 'store'])->name('funding.store');
        Route::get('funding/{programme}/edit', [FundingProgrammeController::class, 'edit'])->name('funding.edit');
        Route::put('funding/{programme}', [FundingProgrammeController::class, 'update'])->name('funding.update');
        Route::delete('funding/{programme}', [FundingProgrammeController::class, 'destroy'])->name('funding.destroy');

        Route::get('pages', [AdminPageController::class, 'index'])->name('pages.index');
        Route::get('pages/create', [AdminPageController::class, 'create'])->name('pages.create');
        Route::post('pages', [AdminPageController::class, 'store'])->name('pages.store');
        Route::get('pages/{page}/edit', [AdminPageController::class, 'edit'])->name('pages.edit');
        Route::put('pages/{page}', [AdminPageController::class, 'update'])->name('pages.update');
        Route::delete('pages/{page}', [AdminPageController::class, 'destroy'])->name('pages.destroy');

        Route::get('goals/platform', [PlatformGoalController::class, 'index'])->name('platform-goals.index');
        Route::post('goals/platform', [PlatformGoalController::class, 'store'])->name('platform-goals.store');
        Route::put('goals/platform/{goal}', [PlatformGoalController::class, 'update'])->name('platform-goals.update');
        Route::delete('goals/platform/{goal}', [PlatformGoalController::class, 'destroy'])->name('platform-goals.destroy');
        Route::get('referrals', [ReferralController::class, 'admin'])->name('referrals.index');
        Route::post('referrals/{person}/clear', [ReferralController::class, 'clear'])->name('referrals.clear');
        Route::get('stories', [StoryAdminController::class, 'index'])->name('stories.index');
        Route::get('stories/create', [StoryAdminController::class, 'create'])->name('stories.create');
        Route::post('stories', [StoryAdminController::class, 'store'])->name('stories.store');
        Route::get('stories/{story}/edit', [StoryAdminController::class, 'edit'])->name('stories.edit');
        Route::put('stories/{story}', [StoryAdminController::class, 'update'])->name('stories.update');
        Route::delete('stories/{story}', [StoryAdminController::class, 'destroy'])->name('stories.destroy');
        Route::get('funding-report', [FundingReportController::class, 'admin'])->name('report.admin');
        Route::post('funding-report', [FundingReportController::class, 'publish'])->name('report.publish');

        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});

// S6-D2 public event listing and pages (after "events/create" above, so it is not taken for a slug).
Route::get('events', [EventController::class, 'index'])->middleware('throttle:60,1')->name('events.index');
Route::get('events/{event}', [EventController::class, 'show'])->middleware('throttle:60,1')->name('events.show');
