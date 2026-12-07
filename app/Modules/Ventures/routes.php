<?php

// Ventures module routes (Team C). Loaded with the "web" middleware and the "ventures." name prefix.

use App\Modules\Ventures\Http\Controllers\DocumentController;
use App\Modules\Ventures\Http\Controllers\VentureController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('ventures', [VentureController::class, 'index'])->name('index');
    Route::get('ventures/create', [VentureController::class, 'create'])->name('create');
    Route::post('ventures', [VentureController::class, 'store'])->name('store');
    Route::get('ventures/{venture}/setup/{step}', [VentureController::class, 'setup'])->name('setup');
    Route::patch('ventures/{venture}', [VentureController::class, 'update'])->name('update');
    Route::put('ventures/{venture}/people', [VentureController::class, 'updatePeople'])->name('people.update');
    Route::post('ventures/{venture}/submit', [VentureController::class, 'submit'])->name('submit');

    Route::post('ventures/{venture}/documents', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    // Signed, short-lived link; the policy is checked again on every download.
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->middleware(['signed', 'throttle:60,1'])->name('documents.download');
});
