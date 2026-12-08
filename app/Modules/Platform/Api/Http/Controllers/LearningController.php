<?php

namespace App\Modules\Platform\Api\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Learning\Actions\CompleteLesson;
use App\Modules\Learning\Actions\GradeQuiz;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Models\QuizQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * S16.2 Learning in the app: the courses someone can take, a course download for offline use (quiz
 * answers stay on the server), and completing lessons, including answers given while offline.
 */
class LearningController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $courses = Course::withCount('lessons')->whereNotNull('published_at')->orderBy('position')->get()->filter(fn (Course $c): bool => Gate::forUser($user)->allows('view', $c));
        $done = LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->selectRaw('lessons.course_id, count(*) as n')->groupBy('lessons.course_id')->pluck('n', 'course_id');
        $enrolled = Enrollment::where('user_id', $user->id)->get()->keyBy('course_id');

        return response()->json(['courses' => $courses->map(fn (Course $c): array => [
            'slug' => $c->slug, 'title' => $c->title, 'summary' => $c->summary, 'track' => $c->track->value, 'level' => $c->level->value, 'language' => $c->language,
            'minutes' => $c->minutes, 'lessons' => $c->lessons_count, 'completedLessons' => (int) ($done[$c->id] ?? 0),
            'enrolled' => $enrolled->has($c->id), 'completed' => $enrolled->get($c->id)?->completed_at !== null, 'version' => self::version($c),
        ])->values()]);
    }

    /** The whole course for offline use. The version lets the app skip a download that has not changed. */
    public function show(Request $request, Course $course): JsonResponse|Response
    {
        $user = $this->user($request);
        Gate::forUser($user)->authorize('view', $course);
        $version = self::version($course);
        if ($request->header('If-None-Match') === '"'.$version.'"') {
            return response('', 304)->header('ETag', '"'.$version.'"');
        }
        $course->load('lessons.questions');
        $completed = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $course->lessons->pluck('id'))->whereNotNull('completed_at')->pluck('lesson_id');

        return response()->json([
            'slug' => $course->slug, 'title' => $course->title, 'summary' => $course->summary, 'version' => $version,
            'completedLessonIds' => $completed->values(),
            'lessons' => $course->lessons->map(fn (Lesson $l): array => [
                'id' => $l->id, 'position' => $l->position, 'title' => $l->title, 'type' => $l->type->value, 'body' => $l->body, 'summary' => $l->summary,
                'minutes' => $l->minutes, 'videoUrl' => $l->video_url,
                // Only the questions: answers are marked on the server.
                'questions' => $l->type === LessonType::Quiz ? $l->questions->map(fn (QuizQuestion $q): array => ['id' => $q->id, 'prompt' => $q->prompt, 'options' => $q->options])->values() : [],
            ])->values(),
        ])->header('ETag', '"'.$version.'"');
    }

    public function complete(Request $request, Lesson $lesson, CompleteLesson $complete, GradeQuiz $grade): JsonResponse
    {
        $user = $this->user($request);
        Gate::forUser($user)->authorize('view', $lesson->course);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:9'], 'offline' => ['boolean']]);
        $result = null;
        $score = null;
        if ($lesson->type === LessonType::Quiz) {
            if (! isset($data['answers'])) {
                return response()->json(['message' => 'Answer the questions first.', 'errors' => ['answers' => ['Answer the questions first.']]], 422);
            }
            $result = $grade->handle($lesson, $data['answers']);
            if (! $result['passed']) {
                return response()->json(['passed' => false, 'score' => $result['score'], 'results' => $result['results']]);
            }
            $score = $result['score'];
        }
        $certificate = $complete->handle($user, $lesson, $score);

        return response()->json(['passed' => true, 'score' => $score, 'results' => $result['results'] ?? [],
            'certificate' => $certificate === null ? null : ['code' => $certificate->code, 'url' => '/certificates/'.$certificate->code]]);
    }

    private static function version(Course $course): string
    {
        $latest = Lesson::where('course_id', $course->id)->max('updated_at');

        return substr(hash('sha256', $course->id.'|'.(string) $course->getAttribute('updated_at').'|'.$latest.'|'.Lesson::where('course_id', $course->id)->count()), 0, 16);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
