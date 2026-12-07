<?php

// Platform module routes (Team A). Loaded with the "web" middleware and the "platform." name prefix.

use App\Modules\Platform\Http\Controllers\Admin\CaseController;
use App\Modules\Platform\Http\Controllers\ConflictController;
use App\Modules\Platform\Http\Controllers\MessageController;
use App\Modules\Platform\Http\Controllers\NotificationController;
use App\Modules\Platform\Http\Controllers\SupportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::get('settings/notifications', [NotificationController::class, 'settings'])->name('notifications.settings');
    Route::put('settings/notifications', [NotificationController::class, 'updateSettings'])->name('notifications.settings.update');

    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:20,1')->name('messages.store');
    Route::get('messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [MessageController::class, 'send'])->middleware('throttle:60,1')->name('messages.send');
    Route::delete('messages/item/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
    Route::post('messages/item/{message}/report', [MessageController::class, 'report'])->name('messages.report');
    Route::post('people/{person}/block', [MessageController::class, 'block'])->name('people.block');

    Route::get('support', [SupportController::class, 'index'])->name('support.index');
    Route::post('support', [SupportController::class, 'store'])->middleware('throttle:5,1')->name('support.store');
    Route::get('support/{case}/download', [SupportController::class, 'download'])->middleware('throttle:5,1')->name('support.download');

    Route::get('settings/conflicts', [ConflictController::class, 'index'])->name('conflicts.index');
    Route::post('settings/conflicts', [ConflictController::class, 'store'])->name('conflicts.store');
    Route::delete('settings/conflicts/{declaration}', [ConflictController::class, 'withdraw'])->name('conflicts.withdraw');

    // PT-07 One case queue. The Sprint 3 address still works.
    Route::redirect('admin/safeguarding', '/admin/cases?kind=safeguarding')->name('admin.safeguarding');
    Route::prefix('admin/cases')->name('admin.cases.')->group(function () {
        Route::get('/', [CaseController::class, 'index'])->name('index');
        Route::get('{case}', [CaseController::class, 'show'])->name('show');
        Route::post('{case}/assign', [CaseController::class, 'assign'])->name('assign');
        Route::post('{case}/notes', [CaseController::class, 'note'])->name('note');
        Route::post('{case}/escalate', [CaseController::class, 'escalate'])->name('escalate');
        Route::post('{case}/close', [CaseController::class, 'close'])->name('close');
    });
});
