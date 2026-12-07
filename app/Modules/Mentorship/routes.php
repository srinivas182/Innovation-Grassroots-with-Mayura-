<?php

// Mentorship module routes (Team B). Loaded with the "web" middleware and the "mentorship." name prefix.

use App\Modules\Mentorship\Http\Controllers\Admin\MentorVettingController;
use App\Modules\Mentorship\Http\Controllers\MentorApplicationController;
use App\Modules\Mentorship\Http\Controllers\MentorDirectoryController;
use App\Modules\Mentorship\Http\Controllers\MentorInboxController;
use App\Modules\Mentorship\Http\Controllers\MentorPortfolioController;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController;
use App\Modules\Mentorship\Http\Controllers\MentorshipRequestController;
use App\Modules\Mentorship\Http\Controllers\TeamController;
use App\Modules\Mentorship\Http\Controllers\TeamGoalController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('mentors', MentorDirectoryController::class)->name('directory');
    Route::get('mentors/{mentor}', MentorPortfolioController::class)->name('portfolio');

    Route::get('teams', [TeamController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamController::class, 'store'])->name('teams.store');
    Route::post('teams/join', [TeamController::class, 'join'])->middleware('throttle:10,1')->name('teams.join');
    Route::get('teams/{team}', [TeamController::class, 'show'])->name('teams.show');
    Route::post('teams/{team}/goals', [TeamGoalController::class, 'store'])->name('teams.goals.store');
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
    Route::get('mentor/profile', [MentorProfileController::class, 'edit'])->name('profile');
    Route::put('mentor/profile', [MentorProfileController::class, 'update'])->name('profile.update');

    Route::prefix('admin/mentors')->name('admin.')->group(function () {
        Route::get('/', [MentorVettingController::class, 'index'])->name('index');
        Route::get('{application}', [MentorVettingController::class, 'show'])->name('show');
        Route::patch('{application}/references/{reference}', [MentorVettingController::class, 'checkReference'])->name('reference');
        Route::patch('{application}/background', [MentorVettingController::class, 'background'])->name('background');
        Route::post('{application}/decision', [MentorVettingController::class, 'decide'])->name('decide');
    });
});
