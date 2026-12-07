<?php

// Mentorship module routes (Team B). Loaded with the "web" middleware and the "mentorship." name prefix.

use App\Modules\Mentorship\Http\Controllers\Admin\MentorVettingController;
use App\Modules\Mentorship\Http\Controllers\MentorApplicationController;
use App\Modules\Mentorship\Http\Controllers\MentorDirectoryController;
use App\Modules\Mentorship\Http\Controllers\MentorProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('mentors', MentorDirectoryController::class)->name('directory');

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
