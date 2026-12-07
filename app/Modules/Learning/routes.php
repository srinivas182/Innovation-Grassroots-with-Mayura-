<?php

// Learning module routes (Team B). Loaded with the "web" middleware and the "learning." name prefix.

use App\Modules\Learning\Http\Controllers\CertificateController;
use App\Modules\Learning\Http\Controllers\CourseBuilderController;
use App\Modules\Learning\Http\Controllers\LearnerController;
use App\Modules\Learning\Http\Controllers\LessonController;
use Illuminate\Support\Facades\Route;

// Public certificate check.
Route::get('certificates/{code}', CertificateController::class)->middleware('throttle:30,1')->name('certificates.verify');

Route::middleware(['auth', 'account.ready'])->group(function () {
    Route::get('learn', [LearnerController::class, 'home'])->name('home');
    Route::get('learn/courses', [LearnerController::class, 'catalogue'])->name('catalogue');
    Route::get('learn/courses/{course}', [LearnerController::class, 'show'])->name('courses.show');
    Route::post('learn/courses/{course}/enroll', [LearnerController::class, 'enroll'])->name('courses.enroll');
    Route::get('learn/courses/{course}/lessons/{lesson}', [LessonController::class, 'show'])->name('lessons.show');
    Route::post('learn/courses/{course}/lessons/{lesson}/complete', [LessonController::class, 'complete'])->name('lessons.complete');

    Route::prefix('learn/manage')->name('manage.')->group(function () {
        Route::get('/', [CourseBuilderController::class, 'index'])->name('index');
        Route::post('/', [CourseBuilderController::class, 'store'])->name('store');
        Route::get('{course}', [CourseBuilderController::class, 'edit'])->name('edit');
        Route::patch('{course}', [CourseBuilderController::class, 'update'])->name('update');
        Route::post('{course}/lessons', [CourseBuilderController::class, 'storeLesson'])->name('lessons.store');
        Route::patch('{course}/lessons/{lesson}', [CourseBuilderController::class, 'updateLesson'])->name('lessons.update');
        Route::patch('{course}/lessons/{lesson}/move', [CourseBuilderController::class, 'moveLesson'])->name('lessons.move');
        Route::delete('{course}/lessons/{lesson}', [CourseBuilderController::class, 'destroyLesson'])->name('lessons.destroy');
        Route::post('{course}/lessons/{lesson}/questions', [CourseBuilderController::class, 'storeQuestion'])->name('questions.store');
        Route::delete('{course}/lessons/{lesson}/questions/{question}', [CourseBuilderController::class, 'destroyQuestion'])->name('questions.destroy');
    });
});
