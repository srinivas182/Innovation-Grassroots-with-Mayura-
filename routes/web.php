<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');
});

// Development-only page showing every shared UI component.
if (app()->environment(['local', 'testing'])) {
    Route::get('ui-kit', fn () => Inertia::render('dev/ui-kit'))->name('ui-kit');
}

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
