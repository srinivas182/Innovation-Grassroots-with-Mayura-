<?php

// Ecosystem module routes (Team D). Loaded with the "web" middleware and the "ecosystem." name prefix.

use App\Modules\Ecosystem\Http\Controllers\Admin\FundingProgrammeController;
use App\Modules\Ecosystem\Http\Controllers\Admin\MediaController;
use App\Modules\Ecosystem\Http\Controllers\Admin\OrganisationVerificationController;
use App\Modules\Ecosystem\Http\Controllers\Admin\PageController as AdminPageController;
use App\Modules\Ecosystem\Http\Controllers\Admin\SettingsController;
use App\Modules\Ecosystem\Http\Controllers\CohortController;
use App\Modules\Ecosystem\Http\Controllers\FundingApplicationController;
use App\Modules\Ecosystem\Http\Controllers\FundingHubController;
use App\Modules\Ecosystem\Http\Controllers\OrganisationController;
use App\Modules\Ecosystem\Http\Controllers\PageController;
use App\Modules\Ecosystem\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

Route::get('impact', [PublicSiteController::class, 'impact'])->middleware('throttle:60,1')->name('impact');

// Content pages: legal pages have short addresses; everything else lives under /p/.
foreach (['privacy', 'terms', 'code-of-conduct'] as $slug) {
    Route::get($slug, [PageController::class, 'show'])->defaults('slug', $slug)->name('pages.'.$slug);
}
// SO-03 Branded organisation page (public once verified).
Route::get('o/{organisation}', [OrganisationController::class, 'show'])->middleware('throttle:60,1')->name('organisations.show');

Route::get('p/{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('pages.show');

Route::middleware(['auth', 'account.ready'])->group(function () {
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
    Route::get('join/{code}', [CohortController::class, 'join'])->where('code', '[A-Za-z0-9]{8}')->name('cohorts.join');

    Route::prefix('admin')->name('admin.')->group(function () {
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

        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->middleware('throttle:30,1')->name('media.store');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');

        Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
    });
});
