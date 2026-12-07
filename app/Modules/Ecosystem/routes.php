<?php

// Ecosystem module routes (Team D). Loaded with the "web" middleware and the "ecosystem." name prefix.

use App\Modules\Ecosystem\Http\Controllers\PublicSiteController;
use Illuminate\Support\Facades\Route;

Route::get('impact', [PublicSiteController::class, 'impact'])->middleware('throttle:60,1')->name('impact');
