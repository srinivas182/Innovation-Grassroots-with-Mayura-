<?php

// S16.2 Learning in the app.

use App\Modules\Platform\Api\Http\Controllers\LearningController;
use Illuminate\Support\Facades\Route;

Route::get('learning/courses', [LearningController::class, 'index'])->name('learning.courses');
Route::get('learning/courses/{course}', [LearningController::class, 'show'])->name('learning.course');
Route::post('learning/lessons/{lesson}/complete', [LearningController::class, 'complete'])->whereNumber('lesson')->middleware('throttle:60,1,api-lessons')->name('learning.complete');
