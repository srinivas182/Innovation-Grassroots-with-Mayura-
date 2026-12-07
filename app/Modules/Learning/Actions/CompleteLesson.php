<?php

namespace App\Modules\Learning\Actions;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;

/** Marks a lesson done; finishing the last lesson completes the course and issues the certificate. */
class CompleteLesson
{
    public function __construct(private readonly IssueCertificate $issue) {}

    public function handle(User $user, Lesson $lesson, ?int $quizScore = null): ?Certificate
    {
        $course = $lesson->course;
        $enrollment = Enrollment::firstOrCreate(['user_id' => $user->id, 'course_id' => $course->id]);

        LessonProgress::updateOrCreate(
            ['user_id' => $user->id, 'lesson_id' => $lesson->id],
            ['completed_at' => now(), 'quiz_score' => $quizScore],
        );

        $lessonIds = $course->lessons()->pluck('id');
        $done = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->whereNotNull('completed_at')->count();

        if ($done < $lessonIds->count()) {
            return null;
        }

        if ($enrollment->completed_at === null) {
            $enrollment->update(['completed_at' => now()]);
        }

        return $this->issue->handle($user, $course);
    }
}
