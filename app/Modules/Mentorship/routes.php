<?php

// Mentorship module routes (Team B). Loaded with the "web" middleware and the "mentorship." name prefix.

use App\Modules\Mentorship\Http\Controllers\Admin\GoalsController;
use App\Modules\Mentorship\Http\Controllers\Admin\MentorVettingController;
use App\Modules\Mentorship\Http\Controllers\AdvisorController;
use App\Modules\Mentorship\Http\Controllers\ContributionController;
use App\Modules\Mentorship\Http\Controllers\FundController;
use App\Modules\Mentorship\Http\Controllers\MentorApplicationController;
use App\Modules\Mentorship\Http\Controllers\MentorDirectoryController;
use App\Modules\Mentorship\Http\Controllers\MentorInboxController;
use App\Modules\Mentorship\Http\Controllers\MentorMatchController;
use App\Modules\Mentorship\Http\Controllers\MentorOfferController;
use App\Modules\Mentorship\Http\Controllers\MentorPortfolioController;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController;
use App\Modules\Mentorship\Http\Controllers\MentorshipRequestController;
use App\Modules\Mentorship\Http\Controllers\MentorWorkController;
use App\Modules\Mentorship\Http\Controllers\MoneyRequestController;
use App\Modules\Mentorship\Http\Controllers\OrganisationMentorController;
use App\Modules\Mentorship\Http\Controllers\Talent\CofounderController;
use App\Modules\Mentorship\Http\Controllers\Talent\JobController;
use App\Modules\Mentorship\Http\Controllers\TeamController;
use App\Modules\Mentorship\Http\Controllers\TeamGoalController;
use App\Modules\Mentorship\Http\Controllers\Workspace\MarketController;
use App\Modules\Mentorship\Http\Controllers\Workspace\MentorSessionsController;
use App\Modules\Mentorship\Http\Controllers\Workspace\PlanController;
use App\Modules\Mentorship\Http\Controllers\Workspace\RecordController;
use App\Modules\Mentorship\Http\Controllers\Workspace\TeamworkController;
use App\Modules\Mentorship\Http\Controllers\Workspace\WorkspaceController;
use Illuminate\Support\Facades\Route;

// S5-B2 Public mentor portfolios (vetted mentors only).
// S43 Public check of a Mentorship Record (the QR on the PDF).
Route::get('records/{code}', [RecordController::class, 'check'])->where('code', '[A-Za-z0-9]{6,16}')->middleware('throttle:30,1')->name('records.check');
Route::get('mentors/{mentor}', MentorPortfolioController::class)->where('mentor', '[0-9]+')->middleware('throttle:60,1')->name('portfolio');

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('mentors', MentorDirectoryController::class)->name('directory');
    // S25 Part C Mentors matched to a student's idea, with one-click apply.
    Route::get('mentors/for-you', [MentorMatchController::class, 'index'])->name('for-you');
    // S37 One application as a conversation.
    Route::get('mentors/applications/{mentorshipRequest}', [MentorMatchController::class, 'application'])->name('application');
    Route::post('mentors/for-you/{mentor}', [MentorMatchController::class, 'apply'])->middleware('throttle:20,1')->name('for-you.apply');

    // S7-B2 optional advisor agreements.
    Route::get('ventures/{venture}/advisor', [AdvisorController::class, 'show'])->name('advisor.show');
    Route::post('ventures/{venture}/advisor', [AdvisorController::class, 'propose'])->name('advisor.propose');

    // S6-B1 co-founder matching.
    Route::get('cofounders', [CofounderController::class, 'index'])->name('cofounders.index');
    Route::put('cofounders/profile', [CofounderController::class, 'save'])->name('cofounders.save');
    Route::post('cofounders/{person}/intro', [CofounderController::class, 'introduce'])->middleware('throttle:10,60')->name('cofounders.intro');
    Route::post('cofounder-intros/{intro}', [CofounderController::class, 'respond'])->name('cofounders.respond');

    // S6-B2 jobs and learnerships.
    Route::get('jobs', [JobController::class, 'index'])->name('jobs.index');
    Route::get('jobs/{job}', [JobController::class, 'show'])->name('jobs.show');
    Route::post('jobs/{job}/apply', [JobController::class, 'apply'])->middleware('throttle:20,60')->name('jobs.apply');
    Route::post('jobs/{job}/close', [JobController::class, 'close'])->name('jobs.close');
    Route::get('ventures/{venture}/jobs', [JobController::class, 'manage'])->name('jobs.manage');
    Route::post('ventures/{venture}/jobs', [JobController::class, 'store'])->name('jobs.store');
    Route::post('job-applications/{application}/stage', [JobController::class, 'stage'])->name('jobs.stage');
    Route::post('job-applications/{application}/confirm', [JobController::class, 'confirm'])->name('jobs.confirm');
    Route::post('mentor/outcomes', [MentorPortfolioController::class, 'storeOutcome'])->name('outcomes.store');
    Route::delete('mentor/outcomes/{outcome}', [MentorPortfolioController::class, 'destroyOutcome'])->name('outcomes.destroy');

    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::post('teams/join', [TeamController::class, 'join'])->middleware('throttle:10,1')->name('teams.join');
    Route::get('teams/{team}', [TeamController::class, 'show'])->name('teams.show');
    Route::post('teams/{team}/goals', [TeamGoalController::class, 'store'])->name('teams.goals.store');

    // S4-B Team workspace: members and the active mentor (staff can look).
    Route::prefix('teams/{team}/workspace')->name('workspace.')->group(function () {
        Route::get('/', [WorkspaceController::class, 'overview'])->name('overview');
        // S41b Plan: milestones with tasks, comments, review and signatures.
        Route::get('plan', [PlanController::class, 'index'])->name('plan');
        Route::post('plan', [PlanController::class, 'store'])->middleware('throttle:60,1')->name('plan.store');
        Route::post('plan/sign', [PlanController::class, 'signPlan'])->name('plan.sign');
        Route::post('plan/template', [PlanController::class, 'template'])->middleware('throttle:10,1')->name('plan.template');
        Route::post('plan/draft', [PlanController::class, 'draft'])->middleware('throttle:5,1')->name('plan.draft');
        Route::post('plan/draft/{interaction}', [PlanController::class, 'decideDraft'])->name('plan.draft.decide');
        Route::get('plan/{milestone}', [PlanController::class, 'show'])->name('plan.show');
        Route::patch('plan/{milestone}', [PlanController::class, 'update'])->name('plan.update');
        Route::delete('plan/{milestone}', [PlanController::class, 'destroy'])->name('plan.destroy');
        Route::post('plan/{milestone}/tasks', [PlanController::class, 'addTask'])->middleware('throttle:120,1')->name('plan.tasks.store');
        Route::post('plan/{milestone}/comments', [PlanController::class, 'comment'])->middleware('throttle:30,1')->name('plan.comment');
        Route::post('plan/{milestone}/sign', [PlanController::class, 'signMilestone'])->name('plan.milestone.sign');
        Route::post('plan/{milestone}/review', [PlanController::class, 'review'])->name('plan.review');
        Route::patch('tasks/{task}', [PlanController::class, 'updateTask'])->name('plan.tasks.update');
        Route::delete('tasks/{task}', [PlanController::class, 'destroyTask'])->name('plan.tasks.destroy');
        Route::get('team', [TeamController::class, 'show'])->name('team');
        // S42–S43 The signed record of the mentorship.
        Route::get('record', [RecordController::class, 'index'])->name('record');
        // S54 Investors & buyers: matches, send pitch, accept or decline interest, idea buyer offers.
        Route::get('market', [MarketController::class, 'index'])->name('market');
        Route::post('market/send', [MarketController::class, 'send'])->middleware('throttle:30,60')->name('market.send');
        Route::post('market/investors/{investor}', [MarketController::class, 'respond'])->middleware('throttle:30,60')->name('market.respond');
        Route::post('record/sign', [RecordController::class, 'sign'])->middleware('throttle:30,1')->name('record.sign');
        // S58 Issues 30 Dec: the team adds its working prototype here, so both sides can sign "Prototype complete".
        Route::post('record/prototype', [RecordController::class, 'prototype'])->middleware('throttle:20,1')->name('record.prototype');
        Route::post('record/issue', [RecordController::class, 'issue'])->middleware('throttle:6,1')->name('record.issue');
        Route::get('record/acceptance', [RecordController::class, 'acceptance'])->name('record.acceptance');
        // S53 Minutes 28 Dec: the agreement and plan as their own PDFs, and every project document in one ZIP.
        Route::get('record/agreement.pdf', [RecordController::class, 'agreement'])->middleware('throttle:20,1')->name('record.agreement');
        Route::get('record/plan.pdf', [RecordController::class, 'plan'])->middleware('throttle:20,1')->name('record.plan');
        Route::get('record/everything.zip', [RecordController::class, 'everything'])->middleware('throttle:6,1')->name('record.everything');
        Route::get('record/{code}', [RecordController::class, 'download'])->name('record.download');
        Route::get('money', [MentorOfferController::class, 'ledger'])->name('money');
        Route::get('meetings', [WorkspaceController::class, 'meetings'])->name('meetings');
        Route::post('meetings', [WorkspaceController::class, 'book'])->middleware('throttle:10,1')->name('meetings.book');
        Route::post('meetings/{meeting}/cancel', [WorkspaceController::class, 'cancel'])->name('meetings.cancel');
        Route::get('meetings/{meeting}', [WorkspaceController::class, 'session'])->name('session');
        Route::get('meetings/{meeting}/calendar.ics', [WorkspaceController::class, 'calendar'])->name('meetings.calendar');
        Route::put('meetings/{meeting}/log', [WorkspaceController::class, 'saveLog'])->name('session.save');
        Route::post('meetings/{meeting}/summary', [WorkspaceController::class, 'draftSummary'])->middleware('throttle:10,1')->name('session.draft');
        Route::post('meetings/{meeting}/summary/{interaction}', [WorkspaceController::class, 'decideDraft'])->name('session.decide');
        Route::post('goals/{goal}/suggest', [WorkspaceController::class, 'suggest'])->middleware('throttle:10,1')->name('goals.suggest');
        Route::post('goals/{goal}/suggest/{interaction}', [WorkspaceController::class, 'shareSuggestion'])->name('goals.share');
        Route::post('actions', [TeamworkController::class, 'storeAction'])->name('actions.store');
        Route::patch('actions/{action}', [TeamworkController::class, 'toggleAction'])->name('actions.toggle');
        Route::get('questions', [TeamworkController::class, 'questions'])->name('questions');
        Route::post('questions', [TeamworkController::class, 'ask'])->middleware('throttle:20,1')->name('questions.ask');
        Route::post('questions/{question}/answer', [TeamworkController::class, 'answer'])->name('questions.answer');
        Route::get('files', [TeamworkController::class, 'files'])->name('files');
        Route::post('files', [TeamworkController::class, 'upload'])->middleware('throttle:20,1')->name('files.upload');
        Route::post('feedback', [TeamworkController::class, 'feedback'])->name('feedback');
        Route::get('updates', [TeamworkController::class, 'updates'])->name('updates');
        Route::post('updates', [TeamworkController::class, 'storeUpdate'])->name('updates.store');
        Route::post('updates/{update}/confirm', [TeamworkController::class, 'confirmUpdate'])->name('updates.confirm');
    });
    // S44–S45 Funds that back mentors.
    Route::get('funds', [FundController::class, 'index'])->name('funds.index');
    Route::post('funds', [FundController::class, 'store'])->middleware('throttle:10,1')->name('funds.store');
    Route::get('funds/{fund}', [FundController::class, 'show'])->name('funds.show');
    Route::post('funds/{fund}/mentors', [FundController::class, 'invite'])->middleware('throttle:30,1')->name('funds.invite');
    Route::post('funds/{fund}/close', [FundController::class, 'close'])->name('funds.close');
    Route::get('funds/{fund}/export.csv', [FundController::class, 'csv'])->middleware('throttle:20,1')->name('funds.csv');
    // S48 A mentor's contribution: their own, or (for their organisation, funder or staff) any mentor's.
    Route::get('mentor/contribution', [ContributionController::class, 'show'])->name('contribution');
    Route::get('mentor/contribution.csv', [ContributionController::class, 'csv'])->middleware('throttle:20,1')->name('contribution.csv');
    Route::get('mentors/{mentor}/contribution', [ContributionController::class, 'show'])->whereNumber('mentor')->name('contribution.of');
    Route::get('mentors/{mentor}/contribution.csv', [ContributionController::class, 'csv'])->whereNumber('mentor')->middleware('throttle:20,1')->name('contribution.of.csv');
    Route::post('fund-memberships/{membership}', [FundController::class, 'respond'])->name('funds.respond');
    Route::get('mentor/sessions', [MentorSessionsController::class, 'sessions'])->name('mentor.sessions');
    Route::put('mentor/meeting-link', [MentorSessionsController::class, 'updateLink'])->name('mentor.meeting-link');
    Route::get('mentor/questions', [MentorSessionsController::class, 'questions'])->name('mentor.questions');
    Route::get('admin/goals', GoalsController::class)->name('admin.goals');
    Route::patch('teams/{team}/goals/{goal}', [TeamGoalController::class, 'update'])->name('teams.goals.update');
    Route::delete('teams/{team}/goals/{goal}', [TeamGoalController::class, 'destroy'])->name('teams.goals.destroy');
    Route::patch('teams/{team}', [TeamController::class, 'update'])->name('teams.update');
    Route::delete('teams/{team}/members/{member}', [TeamController::class, 'removeMember'])->name('teams.members.remove');
    Route::patch('teams/{team}/members/{member}/lead', [TeamController::class, 'makeLead'])->name('teams.members.lead');
    Route::get('teams/{team}/apply/{mentor}', [MentorshipRequestController::class, 'create'])->name('requests.create');
    Route::post('teams/{team}/apply/{mentor}', [MentorshipRequestController::class, 'store'])->middleware('throttle:10,1')->name('requests.store');
    Route::post('mentor-requests/{mentorshipRequest}/answer', [MentorshipRequestController::class, 'answer'])->name('requests.answer');
    Route::post('mentor-requests/{mentorshipRequest}/withdraw', [MentorshipRequestController::class, 'withdraw'])->name('requests.withdraw');

    Route::get('mentor/dashboard', [MentorInboxController::class, 'dashboard'])->name('dashboard');
    Route::get('mentor/inbox', [MentorInboxController::class, 'index'])->name('inbox');
    Route::get('mentor/inbox/{mentorshipRequest}', [MentorInboxController::class, 'show'])->name('inbox.show');
    Route::post('mentor/inbox/{mentorshipRequest}', [MentorInboxController::class, 'decide'])->name('inbox.decide');

    Route::get('mentor/apply', [MentorApplicationController::class, 'create'])->name('apply');
    Route::post('mentor/apply', [MentorApplicationController::class, 'store'])->middleware('throttle:5,1')->name('apply.store');
    Route::get('mentor/status', [MentorApplicationController::class, 'status'])->name('status');
    // S19.3 organisation mentor communities and team ratings of their mentoring.
    Route::post('organisations/{organisation}/finalists/{submission}', [OrganisationMentorController::class, 'matchFinalist'])->name('organisations.finalists.match');
    Route::get('organisations/{organisation}/mentors', [OrganisationMentorController::class, 'index'])->name('organisation.mentors');
    Route::post('organisations/{organisation}/mentors', [OrganisationMentorController::class, 'invite'])->middleware('throttle:30,60')->name('organisation.mentors.invite');
    Route::post('organisations/{organisation}/mentors/code', [OrganisationMentorController::class, 'code'])->name('organisation.mentors.code');
    Route::delete('organisations/{organisation}/mentors/{membership}', [OrganisationMentorController::class, 'remove'])->name('organisation.mentors.remove');
    Route::post('organisations/{organisation}/join-requests/{joinRequest}', [OrganisationMentorController::class, 'decideJoin'])->name('organisation.join-requests.decide');
    Route::get('mentor/organisations', [OrganisationMentorController::class, 'mine'])->name('organisations');
    Route::post('mentor/organisations/join', [OrganisationMentorController::class, 'join'])->middleware('throttle:10,1')->name('organisations.join');
    Route::post('mentor/organisations/{membership}', [OrganisationMentorController::class, 'respond'])->name('organisations.respond');
    Route::post('teams/{team}/mentor-rating', [OrganisationMentorController::class, 'rate'])->middleware('throttle:10,1')->name('rating');

    // S19.2 Mentor Offer cards, the investment ledger and the fair-terms rules.
    Route::get('mentor/offer', [MentorOfferController::class, 'edit'])->name('offer');
    Route::put('mentor/offer', [MentorOfferController::class, 'save'])->name('offer.save');
    Route::get('mentors/compare', [MentorOfferController::class, 'compare'])->name('compare');
    // QA GE-012 Mentor menu entries for the ledger and milestone recommendations.
    Route::get('mentor/investments', [MentorWorkController::class, 'ledger'])->name('mentor.investments');
    Route::get('mentor/milestones', [MentorWorkController::class, 'milestones'])->name('mentor.milestones');
    Route::get('teams/{team}/mentor-investment', [MentorOfferController::class, 'ledger'])->name('ledger');
    Route::post('teams/{team}/mentor-investment', [MentorOfferController::class, 'record'])->middleware('throttle:30,1')->name('ledger.record');
    Route::delete('teams/{team}/mentor-investment/{investment}', [MentorOfferController::class, 'forget'])->name('ledger.forget');
    // S30 Money requests: the team asks, the mentor approves and pays outside the platform, the team confirms.
    Route::post('teams/{team}/money', [MoneyRequestController::class, 'store'])->middleware('throttle:20,1')->name('money.store');
    Route::post('teams/{team}/money/{money}/decide', [MoneyRequestController::class, 'decide'])->name('money.decide');
    Route::post('teams/{team}/money/{money}/paid', [MoneyRequestController::class, 'paid'])->middleware('throttle:20,1')->name('money.paid');
    Route::post('teams/{team}/money/{money}/confirm', [MoneyRequestController::class, 'confirm'])->name('money.confirm');
    Route::post('teams/{team}/money/{money}/cancel', [MoneyRequestController::class, 'cancel'])->name('money.cancel');
    Route::get('teams/{team}/money/{money}/{kind}', [MoneyRequestController::class, 'file'])->whereIn('kind', ['invoice', 'proof'])->name('money.file');
    Route::post('teams/{team}/mentor-investment/share', [MentorOfferController::class, 'share'])->name('ledger.share');
    Route::get('admin/mentor-investments', [MentorOfferController::class, 'admin'])->name('admin.investments');
    Route::post('admin/mentor-investments/{investment}', [MentorOfferController::class, 'verify'])->name('admin.investments.verify');
    Route::get('admin/mentor-investments/{investment}/receipt', [MentorOfferController::class, 'receipt'])->name('admin.investments.receipt');
    Route::put('admin/mentor-terms', [MentorOfferController::class, 'saveRules'])->name('admin.terms');
    Route::get('mentor/profile', [MentorProfileController::class, 'edit'])->name('profile');
    Route::put('mentor/profile', [MentorProfileController::class, 'update'])->name('profile.update');
    Route::post('mentor/profile/draft', [MentorProfileController::class, 'draft'])->middleware('throttle:10,1')->name('profile.draft');

    Route::prefix('admin/mentors')->name('admin.')->group(function () {
        Route::get('/', [MentorVettingController::class, 'index'])->name('index');
        Route::post('remind/{user}', [MentorVettingController::class, 'remind'])->middleware('throttle:30,1')->name('remind');
        Route::get('{application}', [MentorVettingController::class, 'show'])->name('show');
        Route::patch('{application}/references/{reference}', [MentorVettingController::class, 'checkReference'])->name('reference');
        Route::patch('{application}/background', [MentorVettingController::class, 'background'])->name('background');
        Route::post('{application}/decision', [MentorVettingController::class, 'decide'])->name('decide');
    });
});
