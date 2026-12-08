<?php

// S16.3 The investor's home in the app.

use App\Modules\Platform\Api\Http\Controllers\InvestorController;
use Illuminate\Support\Facades\Route;

Route::get('investing/feed', [InvestorController::class, 'feed'])->name('investing.feed');
Route::get('investing/pitches/{slug}', [InvestorController::class, 'pitch'])->where('slug', '[a-z0-9-]+')->name('investing.pitch');
Route::get('investing/portfolio', [InvestorController::class, 'portfolio'])->name('investing.portfolio');
Route::get('investing/escrow', [InvestorController::class, 'payments'])->name('investing.escrow');
Route::get('investing/escrow/{reference}', [InvestorController::class, 'payment'])->where('reference', 'GE-[A-Z0-9]{8}')->name('investing.payment');
Route::post('investing/milestones/{milestone}/vote', [InvestorController::class, 'vote'])->whereNumber('milestone')->middleware('throttle:20,1,api-vote')->name('investing.vote');
Route::get('investing/check', [InvestorController::class, 'check'])->name('investing.check');
Route::post('investing/check', [InvestorController::class, 'submitCheck'])->middleware('throttle:20,60,api-check')->name('investing.check.store');
