<?php

// S16.2 Notifications and preferences.

use App\Modules\Platform\Api\Http\Controllers\AccountController;
use App\Modules\Platform\Api\Http\Controllers\NotificationController;
use App\Modules\Platform\Api\Http\Controllers\PushController;
use Illuminate\Support\Facades\Route;

Route::get('notifications', [NotificationController::class, 'index'])->name('platform.notifications');
Route::post('notifications/read', [NotificationController::class, 'read'])->name('platform.notifications.read');
Route::put('me/preferences', [NotificationController::class, 'preferences'])->name('platform.preferences');
// S17.1 This phone's push address.
Route::put('push', [PushController::class, 'update'])->middleware('throttle:20,1,api-push')->name('platform.push');
// S17.2 Notification settings shared with the website.
Route::get('me/notification-settings', [NotificationController::class, 'settings'])->name('platform.notification-settings');
Route::put('me/notification-settings', [NotificationController::class, 'updateSettings'])->name('platform.notification-settings.update');
// S17.3 Delete my account (POPIA request), as Apple requires inside the app.
Route::get('me/deletion', [AccountController::class, 'deletion'])->name('platform.deletion');
Route::post('me/deletion', [AccountController::class, 'requestDeletion'])->middleware('throttle:5,60,api-deletion')->name('platform.deletion.request');
