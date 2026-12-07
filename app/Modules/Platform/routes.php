<?php

// Platform module routes (Team A). Loaded with the "web" middleware and the "platform." name prefix.

use App\Modules\Platform\Http\Controllers\Admin\SafeguardingController;
use App\Modules\Platform\Http\Controllers\MessageController;
use App\Modules\Platform\Http\Controllers\NotificationController;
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

    Route::get('admin/safeguarding', [SafeguardingController::class, 'index'])->name('admin.safeguarding');
    Route::post('admin/safeguarding/{case}', [SafeguardingController::class, 'resolve'])->name('admin.safeguarding.resolve');
});
