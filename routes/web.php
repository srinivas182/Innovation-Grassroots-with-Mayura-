<?php

use App\Modules\Ecosystem\Http\Controllers\PublicSiteController;
use App\Modules\Identity\Http\Controllers\DashboardController;
use App\Modules\Identity\Http\Controllers\InboxController;
use App\Modules\Identity\Http\Controllers\SearchController;
use App\Modules\Identity\Http\Controllers\WelcomeController;
use App\Modules\Platform\Api\Http\Controllers\HandoffController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [PublicSiteController::class, 'landing'])->name('home');
Route::get('robots.txt', [PublicSiteController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [PublicSiteController::class, 'sitemap'])->name('sitemap');

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('dashboard/welcome-seen', WelcomeController::class)->name('welcome.seen');
    // S36 The Inbox and Me tabs, the same for every role.
    Route::get('inbox', [InboxController::class, 'index'])->name('inbox');
    Route::get('me', [InboxController::class, 'me'])->name('me');
    // S21.1 Top-bar search (Ctrl K).
    Route::get('search', SearchController::class)->middleware('throttle:60,1')->name('search');
});

// Development-only page showing every shared UI component.
if (app()->environment(['local', 'testing'])) {
    Route::get('ui-kit', fn () => Inertia::render('dev/ui-kit'))->name('ui-kit');
}

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// S16.1 The app opens a website page signed in, through a one-time link.
Route::get('handoff/{token}', [HandoffController::class, 'consume'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1,handoff')->name('handoff');
