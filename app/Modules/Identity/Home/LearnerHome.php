<?php

namespace App\Modules\Identity\Home;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\CohortParticipant;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Ventures\Models\Idea;
use Illuminate\Support\Carbon;

/** S21.3 Learner home: keep learning (streak, courses), then turn it into an idea, a team and a venture. */
final class LearnerHome
{
    /** @return array<string, mixed> */
    public static function build(User $user): array
    {
        $enrollments = Enrollment::with('course:id,slug,title,minutes,track')->where('user_id', $user->id)->latest('updated_at')->get();
        $done = LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->get(['lesson_id', 'completed_at']);
        $doneIds = $done->pluck('lesson_id')->all();
        // QA GE-003 Course and process certificates together, as listed under Learn → My certificates.
        $certificates = Certificate::where('user_id', $user->id)->count() + Achievement::where('user_id', $user->id)->whereNull('revoked_at')->count();
        $streak = self::streak($done->pluck('completed_at')->filter()->all());
        $week = $done->filter(fn ($p): bool => $p->completed_at !== null && $p->completed_at->gte(now()->startOfWeek()))->count();
        $courses = $enrollments->map(function (Enrollment $e) use ($doneIds): array {
            $lessons = Lesson::where('course_id', $e->course_id)->pluck('id');
            $finished = $lessons->intersect($doneIds)->count();
            // QA GE-003 A course is finished (100%) only once it is completed, as the journey and certificates count it.
            // QA E2E-10 The same figure as /learn: lessons done out of lessons in the course.
            $pct = $e->completed_at !== null ? 100 : ($lessons->isEmpty() ? 0 : (int) round($finished / $lessons->count() * 100));

            return ['title' => $e->course->title, 'href' => '/learn/courses/'.$e->course->slug, 'pct' => $pct,
                'text' => $e->completed_at !== null ? 'Finished '.$e->completed_at->format('j M Y') : $finished.' of '.$lessons->count().' lessons · about '.$e->course->minutes.' min',
                'chip' => $e->completed_at !== null ? ['text' => 'Finished', 'tone' => 'green'] : null];
        });
        $current = $courses->first(fn (array $c): bool => $c['pct'] < 100);
        $finished = $enrollments->whereNotNull('completed_at')->count();
        $team = Team::whereHas('members', fn ($q) => $q->where('users.id', $user->id))->first();
        $idea = Idea::where('owner_id', $user->id)->latest('id')->first();
        $mentored = $team !== null && Mentorship::where('team_id', $team->id)->where('status', 'active')->exists();
        $byMonth = Home::months($done->map(fn ($p): array => [$p->completed_at, 1])->all(), false, 8);
        $suggest = Course::whereNotNull('published_at')->whereNotIn('track', ['mentor', 'investor'])->whereNotIn('id', $enrollments->pluck('course_id'))->orderBy('position')->limit(2)->get();

        $steps = [
            ['Learn', $finished > 0 ? $finished.' course'.($finished === 1 ? '' : 's').' finished' : 'Finish a course', $finished > 0],
            ['Idea', $idea ? 'Registered: '.$idea->title : 'Register it in the Idea Bank', $idea !== null],
            ['Team', $team ? $team->name : 'Create or join a team', $team !== null],
            ['Mentor', $mentored ? 'Mentor matched' : 'Apply to a mentor', $mentored],
            ['Venture', 'Register your venture', false],
        ];
        $journey = [];
        $now = false;
        foreach ($steps as [$label, $sub, $isDone]) {
            $state = $isDone && ! $now ? 'done' : (! $now ? 'now' : 'todo');
            $now = $now || $state === 'now';
            $journey[] = ['label' => $label, 'sub' => $sub, 'state' => $state];
        }

        $opportunities = [];
        foreach (Challenge::whereNotNull('published_at')->where('closes_at', '>', now())->orderBy('closes_at')->limit(2)->get() as $c) {
            $opportunities[] = Home::item('flag', 'amber', $c->title, $c->prize_description.' · closes '.$c->closes_at->format('M j'), null, '/challenges/'.$c->slug);
        }
        foreach (Event::whereNotNull('published_at')->where('starts_at', '>', now())->orderBy('starts_at')->limit(2)->get() as $e) {
            $opportunities[] = Home::item('calendar', 'blue', $e->title, $e->starts_at->copy()->setTimezone('Africa/Johannesburg')->format('D j M, H:i').($e->online ? ' · online' : ''), null, '/events/'.$e->slug);
        }

        // QA E2E-12 Programmes a support organisation enrolled this learner in, with their status.
        $programmes = CohortParticipant::with('cohort.programme.organisation')->where('user_id', $user->id)->latest('id')->limit(3)->get()
            ->filter(fn (CohortParticipant $p): bool => $p->cohort?->programme !== null)
            ->map(fn (CohortParticipant $p): array => Home::item('users', 'teal', $p->cohort->programme->name.' · '.$p->cohort->name,
                'Run by '.$p->cohort->programme->organisation->name,
                $p->completed_at !== null ? 'Certified' : ($p->joined_at !== null ? 'Joined' : 'Invited'),
                '/organisations/'.$p->cohort->programme->organisation->slug))->values()->all();

        // QA E2E-52 An under-18 sees that a guardian gave permission, and when, on their own dashboard.
        $guardian = $user->date_of_birth !== null && $user->date_of_birth->age < 18
            ? GuardianConsent::where('minor_id', $user->id)->latest('id')->first() : null;
        $guardianBadge = $guardian === null ? null : ($guardian->status === GuardianConsent::CONSENTED && $guardian->consented_at !== null
            ? 'Under 18 · guardian consent given '.$guardian->consented_at->format('j M Y') : 'Under 18 · waiting for guardian consent');

        return [
            'hero' => [
                'greeting' => Home::greeting($user),
                'subtitle' => $streak > 1 ? 'You are on a '.$streak.'-day learning streak. Keep it going today.' : 'Free business courses on your phone, then build it with a mentor.',
                'badges' => array_values(array_filter([$guardianBadge, $certificates > 0 ? $certificates.' certificate'.($certificates === 1 ? '' : 's') : null, $streak > 1 ? '🔥 '.$streak.'-day streak' : null])),
                'actions' => [Home::action($current ? 'Continue learning' : 'Browse courses', $current['href'] ?? '/learn/courses', true), Home::action('Idea Bank', '/ideas')],
            ],
            'next' => $current !== null
                ? ['label' => 'Continue where you left off', 'title' => $current['title'], 'text' => $current['text'], 'progress' => $current['pct'], 'actions' => [Home::action('Continue', $current['href'], true)]]
                : ($idea === null && $finished > 0
                    ? ['label' => 'Your next step', 'title' => 'Register your idea', 'text' => 'It is time-stamped, so you can prove it is yours. Buyers and teams can find it.', 'actions' => [Home::action('Register idea', '/ideas', true)]]
                    : ['label' => 'Your next step', 'title' => $enrollments->isEmpty() ? 'Start your first free course' : 'Pick your next course', 'text' => 'Short lessons, quizzes and a certificate at the end.',
                        'actions' => [Home::action('Browse courses', '/learn/courses', true)]]),
            'kpis' => [
                Home::kpi('Learning streak', $streak.' '.($streak === 1 ? 'day' : 'days'), 'spark', 'amber', $streak > 0 ? 'Learn today to keep it' : 'Finish a lesson to start one'),
                Home::kpi('Lessons this week', (string) $week, 'book', 'green', count($doneIds).' lessons in total', ['trend' => $byMonth['values']]),
                Home::kpi('Courses in progress', (string) $courses->where('pct', '<', 100)->count(), 'target', 'blue', $courses->where('pct', 100)->count().' finished'),
                Home::kpi('Certificates', (string) $certificates, 'star', 'violet', 'Shareable, with a check code'),
            ],
            'rows' => [
                ['panels' => [['type' => 'journey', 'title' => 'From learner to founder', 'subtitle' => 'Each step unlocks the next.', 'steps' => $journey]]],
                ['widths' => [1.3, 1], 'panels' => [
                    ['type' => 'progress', 'title' => 'My courses', 'link' => ['label' => 'All courses', 'href' => '/learn/courses'], 'items' => $courses->take(4)->values()->all(),
                        'suggest' => $suggest->map(fn (Course $c): array => ['title' => $c->title, 'href' => '/learn/courses/'.$c->slug, 'text' => 'About '.$c->minutes.' min · free'])->values()->all(),
                        'empty' => 'You have not started a course yet.'],
                    ['type' => 'list', 'title' => $programmes === [] ? 'Opportunities for you' : 'Your programmes and opportunities', 'link' => ['label' => 'Challenges', 'href' => '/challenges'],
                        'items' => [...$programmes, ...$opportunities], 'empty' => 'New challenges and events appear here.'],
                ]],
            ],
            'attention' => $team === null && $finished > 0 ? [Home::item('users', 'blue', 'Build a team', 'Teams apply to mentors together', null, '/teams')] : [],
        ];
    }

    /** @param list<Carbon> $dates */
    private static function streak(array $dates): int
    {
        $days = array_unique(array_map(fn (Carbon $d): string => $d->copy()->setTimezone('Africa/Johannesburg')->toDateString(), $dates));
        $day = now('Africa/Johannesburg');
        if (! in_array($day->toDateString(), $days, true)) {
            $day = $day->subDay();
        }
        $streak = 0;
        while (in_array($day->toDateString(), $days, true)) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }
}
