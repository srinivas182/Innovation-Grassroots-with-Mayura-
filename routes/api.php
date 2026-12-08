<?php

// S16 Mobile API, version 1. Every route is named "api.<module>." so module switches apply.

use App\Modules\Platform\Api\Http\Controllers\AuthController;
use App\Modules\Platform\Api\Http\Controllers\HandoffController;
use App\Modules\Platform\Api\Http\Controllers\MeController;
use App\Modules\Platform\Api\Http\Middleware\ApiGuards;
use App\Modules\Platform\Api\Http\Middleware\AuthenticateDevice;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.')->middleware([ApiGuards::class])->group(function () {
    Route::get('config', [AuthController::class, 'config'])->middleware('throttle:60,1,api-config')->name('platform.config');
    Route::post('auth/token', [AuthController::class, 'token'])->middleware('throttle:10,1,api-login')->name('platform.token');

    Route::middleware([AuthenticateDevice::class, 'throttle:240,1,api'])->group(function () {
        Route::delete('auth/token', [AuthController::class, 'destroy'])->name('platform.signout');
        Route::get('me', [MeController::class, 'show'])->name('platform.me');
        Route::post('handoff', [HandoffController::class, 'create'])->middleware('throttle:20,1,api-handoff')->name('platform.handoff');

        foreach (glob(__DIR__.'/api/*.php') ?: [] as $file) {
            require $file;
        }
    });
});
