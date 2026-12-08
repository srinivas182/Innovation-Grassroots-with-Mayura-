<?php

// S16.2 Notifications and preferences.

use App\Modules\Platform\Api\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('notifications', [NotificationController::class, 'index'])->name('platform.notifications');
Route::post('notifications/read', [NotificationController::class, 'read'])->name('platform.notifications.read');
Route::put('me/preferences', [NotificationController::class, 'preferences'])->name('platform.preferences');
