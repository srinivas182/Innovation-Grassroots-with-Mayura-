<?php

// Ventures module routes (Team C). Loaded with the "web" middleware and the "ventures." name prefix.

use App\Modules\Ventures\Http\Controllers\DataRoomController;
use App\Modules\Ventures\Http\Controllers\DocumentController;
use App\Modules\Ventures\Http\Controllers\PitchController;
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

    Route::get('ventures/{venture}/pitch', [PitchController::class, 'edit'])->name('pitch.edit');
    Route::patch('ventures/{venture}/pitch/story', [PitchController::class, 'updateStory'])->name('pitch.story');
    Route::patch('ventures/{venture}/pitch/deal', [PitchController::class, 'updateDeal'])->name('pitch.deal');
    Route::post('ventures/{venture}/pitch/deck', [PitchController::class, 'uploadDeck'])->middleware('throttle:10,1')->name('pitch.deck');
    Route::patch('ventures/{venture}/pitch/videos', [PitchController::class, 'updateVideos'])->name('pitch.videos');
    Route::post('ventures/{venture}/pitch/ready', [PitchController::class, 'markReady'])->name('pitch.ready');

    Route::get('ventures/{venture}/data-room', [DataRoomController::class, 'show'])->name('data-room');
    Route::post('ventures/{venture}/data-room/folders', [DataRoomController::class, 'storeFolder'])->name('folders.store');
    Route::patch('ventures/{venture}/data-room/folders/{folder}', [DataRoomController::class, 'updateFolder'])->name('folders.update');
    Route::delete('ventures/{venture}/data-room/folders/{folder}', [DataRoomController::class, 'destroyFolder'])->name('folders.destroy');
    Route::patch('ventures/{venture}/data-room/nda', [DataRoomController::class, 'updateNda'])->name('nda.update');
    Route::get('ventures/{venture}/nda', [DataRoomController::class, 'showNda'])->name('nda.show');
    Route::post('ventures/{venture}/nda', [DataRoomController::class, 'acceptNda'])->name('nda.accept');

    Route::post('ventures/{venture}/documents', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    // Signed, short-lived link; the policy is checked again on every download.
    Route::get('documents/{document}/download', [DocumentController::class, 'download'])->middleware(['signed', 'throttle:60,1'])->name('documents.download');
});
