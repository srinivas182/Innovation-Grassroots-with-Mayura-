<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Enums\CourseLevel;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\QuizQuestion;
use App\Modules\Platform\Actions\RecordAuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Simple course builder for moderators and admins. */
class CourseBuilderController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage', Course::class);

        return Inertia::render('learning/manage/index', [
            'courses' => Course::withCount('lessons', 'enrollments')->orderBy('track')->orderBy('position')->get()
                ->map(fn (Course $c): array => [
                    'slug' => $c->slug, 'title' => $c->title, 'track' => $c->track->value,
                    'lessons' => $c->lessons_count, 'learners' => $c->enrollments_count, 'published' => $c->published_at !== null,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        $data = $this->validateCourse($request);

        $course = Course::create($data + [
            'slug' => $this->uniqueSlug($data['title']),
            'created_by' => $request->user()?->id,
        ]);
        app(RecordAuditEvent::class)->handle('learning.course_created', $course);

        return to_route('learning.manage.edit', $course);
    }

    public function edit(Course $course): Response
    {
        Gate::authorize('manage', Course::class);
        $course->load('lessons.questions');

        return Inertia::render('learning/manage/edit', [
            'course' => $course->only(['slug', 'title', 'summary', 'language', 'minutes', 'position']) + [
                'track' => $course->track->value, 'level' => $course->level->value, 'published' => $course->published_at !== null,
            ],
            'lessons' => $course->lessons->map(fn (Lesson $l): array => [
                'id' => $l->id, 'title' => $l->title, 'type' => $l->type->value, 'position' => $l->position,
                'body' => $l->body, 'videoUrl' => $l->video_url, 'summary' => $l->summary, 'minutes' => $l->minutes,
                'questions' => $l->questions->map(fn (QuizQuestion $q): array => $q->makeVisible(['correct_option', 'explanation'])->only(['id', 'prompt', 'options', 'correct_option', 'explanation'])),
            ]),
        ]);
    }

    public function update(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        $data = $this->validateCourse($request);
        $published = $request->boolean('published');

        if ($published && $course->lessons()->doesntExist()) {
            return back()->withErrors(['published' => 'Add at least one lesson before publishing.']);
        }

        $before = $course->only(array_keys($data)) + ['published' => $course->published_at !== null];
        $course->update($data + ['published_at' => $published ? ($course->published_at ?? now()) : null]);
        app(RecordAuditEvent::class)->handle('learning.course_updated', $course, $before, $data + ['published' => $published]);

        return back();
    }

    public function storeLesson(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        $data = $this->validateLesson($request);
        $course->lessons()->create($data + ['position' => (int) $course->lessons()->max('position') + 1]);
        $this->refreshMinutes($course);

        return back();
    }

    public function updateLesson(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        abort_unless($lesson->course_id === $course->id, 404);
        $lesson->update($this->validateLesson($request));
        $this->refreshMinutes($course);

        return back();
    }

    public function moveLesson(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        abort_unless($lesson->course_id === $course->id, 404);
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $ordered = $course->lessons()->get()->values();
        $from = (int) $ordered->search(fn (Lesson $l): bool => $l->id === $lesson->id);
        $to = $direction === 'up' ? $from - 1 : $from + 1;

        if ($to >= 0 && $to < $ordered->count()) {
            $items = $ordered->all();
            [$items[$from], $items[$to]] = [$items[$to], $items[$from]];
            foreach ($items as $i => $item) {
                $item->update(['position' => $i + 1]);
            }
        }

        return back();
    }

    public function destroyLesson(Course $course, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        abort_unless($lesson->course_id === $course->id, 404);
        $lesson->delete();
        $this->refreshMinutes($course);

        return back();
    }

    public function storeQuestion(Request $request, Course $course, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        abort_unless($lesson->course_id === $course->id && $lesson->type === LessonType::Quiz, 404);

        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:1000'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*' => ['required', 'string', 'max:300'],
            'correct_option' => ['required', 'integer', 'min:0', 'lt:'.count((array) $request->input('options', []))],
            'explanation' => ['nullable', 'string', 'max:1000'],
        ]);

        $lesson->questions()->create($data + ['position' => (int) $lesson->questions()->max('position') + 1]);

        return back();
    }

    public function destroyQuestion(Course $course, Lesson $lesson, QuizQuestion $question): RedirectResponse
    {
        Gate::authorize('manage', Course::class);
        abort_unless($lesson->course_id === $course->id && $question->lesson_id === $lesson->id, 404);
        $question->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function validateCourse(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'track' => ['required', Rule::enum(CourseTrack::class)],
            'level' => ['required', Rule::enum(CourseLevel::class)],
            'language' => ['required', 'string', 'max:40'],
            'position' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
    }

    /** @return array<string, mixed> */
    private function validateLesson(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::enum(LessonType::class)],
            'body' => ['nullable', 'string', 'max:50000'],
            'video_url' => ['nullable', 'url:https', 'max:500', 'required_if:type,video'],
            'summary' => ['nullable', 'string', 'max:5000', 'required_if:type,video'],
            'minutes' => ['required', 'integer', 'min:1', 'max:240'],
        ], ['summary.required_if' => 'Video lessons need a text summary for low-data mode.']);
    }

    private function refreshMinutes(Course $course): void
    {
        $course->update(['minutes' => (int) $course->lessons()->sum('minutes')]);
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'course';
        $slug = $base;
        $i = 2;
        while (Course::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
