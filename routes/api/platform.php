<?php

// S16.2 Notifications and preferences.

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
