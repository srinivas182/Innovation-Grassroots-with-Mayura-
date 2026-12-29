<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Learning\Actions\CompleteLesson;
use App\Modules\Learning\Actions\GradeQuiz;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Models\QuizQuestion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Lesson player (ST-03): text, video (or its summary in low-data mode) and quizzes with instant feedback. */
class LessonController extends Controller
{
    public function show(Request $request, Course $course, Lesson $lesson): Response
    {
        abort_unless($lesson->course_id === $course->id, 404);
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $lowData = $user->low_data_mode;
        $lessons = $course->lessons()->get(['id', 'title', 'position']);
        $index = (int) $lessons->search(fn (Lesson $l): bool => $l->id === $lesson->id);
        $progress = LessonProgress::where('user_id', $user->id)->where('lesson_id', $lesson->id)->first();

        return Inertia::render('learning/lesson', [
            'course' => ['slug' => $course->slug, 'title' => $course->title],
            'lesson' => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'type' => $lesson->type->value,
                'body' => $lesson->body,
                // Low-data mode: no video is loaded; the text summary is shown instead.
                'videoUrl' => $lowData ? null : $lesson->video_url,
                'summary' => $lesson->summary,
                'minutes' => $lesson->minutes,
                'questions' => $lesson->type === LessonType::Quiz
                    ? $lesson->questions->map(fn (QuizQuestion $q): array => ['id' => $q->id, 'prompt' => $q->prompt, 'options' => $q->options])
                    : [],
            ],
            'lowData' => $lowData,
            'completed' => $progress?->completed_at !== null,
            'position' => ['index' => $index + 1, 'total' => $lessons->count()],
            'previousId' => $lessons->get($index - 1)?->id,
            'nextId' => $lessons->get($index + 1)?->id,
            'quizResult' => $request->session()->get('quizResult'),
            'certificateCode' => $request->session()->get('certificateCode'),
            // S57 once every lesson is done, the last lesson always offers the certificate and the way back to the academy.
            'courseComplete' => ($done = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $lessons->pluck('id'))->whereNotNull('completed_at')->count()) > 0
                && $done >= $lessons->count(),
            'earnedCode' => Certificate::where('user_id', $user->id)->where('course_id', $course->id)->value('code'),
        ]);
    }

    public function complete(Request $request, Course $course, Lesson $lesson, CompleteLesson $complete, GradeQuiz $grade): RedirectResponse
    {
        abort_unless($lesson->course_id === $course->id, 404);
        Gate::authorize('view', $course);

        /** @var User $user */
        $user = $request->user();
        $score = null;

        if ($lesson->type === LessonType::Quiz) {
            /** @var array<int|string, int|string|null> $answers */
            $answers = $request->validate(['answers' => ['required', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:9']])['answers'];
            $result = $grade->handle($lesson, $answers);
            $request->session()->flash('quizResult', $result);

            if (! $result['passed']) {
                return back();
            }
            $score = $result['score'];
        }

        $certificate = $complete->handle($user, $lesson, $score);

        if ($certificate !== null) {
            return to_route('learning.lessons.show', [$course, $lesson])->with('certificateCode', $certificate->code);
        }

        $next = $course->lessons()->where('position', '>', $lesson->position)->first()
            ?? $course->lessons()->where('position', $lesson->position)->where('id', '>', $lesson->id)->first();

        return $next !== null && $lesson->type !== LessonType::Quiz
            ? to_route('learning.lessons.show', [$course, $next])
            : to_route('learning.lessons.show', [$course, $lesson]);
    }
}
