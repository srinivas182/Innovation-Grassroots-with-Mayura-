<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Learning\Enums\CourseLevel;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Platform\Achievements\Achievements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Learner home (ST-01), catalogue (ST-02) and course overview. */
class LearnerController extends Controller
{
    public function home(Request $request): Response
    {
        $user = $this->user($request);

        $enrollments = Enrollment::with('course.lessons:id,course_id,title,position')
            ->where('user_id', $user->id)->latest('updated_at')->get();

        $courses = $enrollments->map(fn (Enrollment $e): array => $this->courseCard($e->course, $user) + [
            'completed' => $e->completed_at !== null,
            'nextLesson' => $this->nextLesson($e->course, $user)?->only(['id', 'title']),
        ])->values();

        $continue = $courses->first(fn (array $c): bool => ! $c['completed'] && $c['nextLesson'] !== null);
        // QA 23 Dec: someone viewing as a mentor is pointed at Mentor onboarding (needed to be shown to students), not the
        // Foundation course that students need.
        $asMentor = $user->hasRole(Role::Mentor->value) && in_array($user->active_role, [Role::Mentor->value, null], true);
        $foundation = Course::published()->where('track', ($asMentor ? CourseTrack::Mentor : CourseTrack::Foundation)->value)->orderBy('position')->first();

        return Inertia::render('learning/home', [
            'continue' => $continue,
            'courses' => $courses,
            'asMentor' => $asMentor,
            'foundation' => $foundation !== null && ! $enrollments->contains(fn (Enrollment $e): bool => $e->course_id === $foundation->id && $e->completed_at !== null)
                ? $this->courseCard($foundation->load('lessons:id,course_id'), $user)
                : null,
            'certificates' => Certificate::with('course:id,title')->where('user_id', $user->id)->latest('issued_at')
                ->get()->map(fn (Certificate $c): array => ['code' => $c->code, 'course' => $c->course->title, 'issuedAt' => $c->issued_at->format('j M Y')])
                // S22.5 Process certificates (mentor accreditation, pilots, challenges, programmes) sit beside course certificates.
                ->concat(collect(Achievements::for($user))->map(fn (array $a): array => ['code' => $a['code'], 'course' => $a['title'], 'issuedAt' => $a['issuedAt']]))->values(),
        ]);
    }

    public function catalogue(Request $request): Response
    {
        $user = $this->user($request);
        $filters = $request->validate([
            'level' => ['nullable', Rule::enum(CourseLevel::class)],
            'language' => ['nullable', 'string', 'max:40'],
        ]);

        $courses = Course::published()->with('lessons:id,course_id,video_url,summary')
            ->when(! $user->hasRole(Role::Mentor->value), fn ($q) => $q->where('track', '!=', CourseTrack::Mentor->value))
            ->when($filters['level'] ?? null, fn ($q, $level) => $q->where('level', $level))
            ->when($filters['language'] ?? null, fn ($q, $lang) => $q->where('language', $lang))
            ->orderByRaw("case when track = 'foundation' then 0 else 1 end")
            ->orderBy('position')->orderBy('title')
            ->get();

        return Inertia::render('learning/catalogue', [
            'courses' => $courses->map(fn (Course $c): array => $this->courseCard($c, $user))->values(),
            'filters' => ['level' => $filters['level'] ?? '', 'language' => $filters['language'] ?? ''],
            'languages' => Course::published()->distinct()->orderBy('language')->pluck('language'),
        ]);
    }

    public function show(Request $request, Course $course): Response
    {
        Gate::authorize('view', $course);
        $user = $this->user($request);
        $course->load('lessons:id,course_id,title,type,minutes,position');

        $done = $this->completedLessonIds($course, $user);

        return Inertia::render('learning/course', [
            'course' => $this->courseCard($course, $user),
            'lessons' => $course->lessons->map(fn (Lesson $l): array => [
                'id' => $l->id, 'title' => $l->title, 'type' => $l->type->value, 'minutes' => $l->minutes,
                'completed' => in_array($l->id, $done, true),
            ]),
            'enrolled' => Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->exists(),
            'nextLessonId' => $this->nextLesson($course, $user)?->id,
        ]);
    }

    public function enroll(Request $request, Course $course): RedirectResponse
    {
        Gate::authorize('view', $course);
        $user = $this->user($request);

        Enrollment::firstOrCreate(['user_id' => $user->id, 'course_id' => $course->id]);
        $first = $course->lessons()->first();

        return $first !== null
            ? to_route('learning.lessons.show', [$course, $first])
            : to_route('learning.courses.show', $course);
    }

    /** @return array<string, mixed> */
    private function courseCard(Course $course, User $user): array
    {
        $total = $course->lessons->count();
        $done = count($this->completedLessonIds($course, $user));

        return [
            'slug' => $course->slug,
            'title' => $course->title,
            'summary' => $course->summary,
            'track' => $course->track->value,
            'level' => $course->level->value,
            'language' => $course->language,
            'minutes' => $course->minutes,
            'lessonCount' => $total,
            'progress' => $total > 0 ? (int) round($done / $total * 100) : 0,
            'lowData' => $course->isLowData(),
        ];
    }

    /** @return list<int> */
    private function completedLessonIds(Course $course, User $user): array
    {
        return LessonProgress::where('user_id', $user->id)
            ->whereIn('lesson_id', $course->lessons->pluck('id'))
            ->whereNotNull('completed_at')
            ->pluck('lesson_id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    private function nextLesson(Course $course, User $user): ?Lesson
    {
        $done = $this->completedLessonIds($course, $user);

        return $course->lessons->first(fn (Lesson $l): bool => ! in_array($l->id, $done, true));
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
