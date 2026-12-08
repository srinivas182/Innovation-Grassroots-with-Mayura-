<?php

// S16.2 Founders' goals and ventures, and the mentor's home.

use App\Modules\Platform\Api\Http\Controllers\FounderController;
use App\Modules\Platform\Api\Http\Controllers\MentorController;
use Illuminate\Support\Facades\Route;

Route::get('founder/goals', [FounderController::class, 'goals'])->name('mentorship.founder.goals');
Route::get('founder/ventures', [FounderController::class, 'ventures'])->name('mentorship.founder.ventures');
Route::get('mentor/sessions', [MentorController::class, 'sessions'])->name('mentorship.mentor.sessions');
Route::get('mentor/teams', [MentorController::class, 'teams'])->name('mentorship.mentor.teams');
Route::get('mentor/milestones', [MentorController::class, 'milestones'])->name('mentorship.mentor.milestones');
Route::post('mentor/milestones/{milestone}/recommend', [MentorController::class, 'recommend'])->whereNumber('milestone')->name('mentorship.mentor.recommend');
