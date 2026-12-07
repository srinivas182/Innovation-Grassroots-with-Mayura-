<?php

namespace App\Modules\Learning\WhatsApp;

use App\Models\User;
use App\Modules\Learning\Actions\CompleteLesson;
use App\Modules\Learning\Actions\GradeQuiz;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Learning\Models\QuizQuestion;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Messaging\Events\WhatsAppMessageReceived;
use App\Modules\Platform\Messaging\Models\WhatsAppSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * S6-A1 The WhatsApp learning bot. A learner can take a whole lesson here: the text in parts,
 * then the quiz one question at a time. Completion and certificates work exactly as on the web.
 *
 * States: menu · choose_course · lesson (part) · quiz (question, answers) · check_in (team).
 */
class LearningBot
{
    public const PART_LENGTH = 1000;

    public const MENU = "Grassroots Enterprise\nReply with:\nLEARN – continue your course\nPROGRESS – see how far you are\nHELP – this menu\nSTOP – stop all WhatsApp messages";

    public function __construct(
        private readonly WhatsAppGateway $whatsApp,
        private readonly CompleteLesson $complete,
        private readonly GradeQuiz $grade,
    ) {}

    public function handle(WhatsAppMessageReceived $event): void
    {
        $session = $event->session;
        $user = $session->user;
        if ($user === null) {
            return;
        }
        $text = $event->text;
        $command = mb_strtoupper($text);

        // A reply to the weekly check-in that is not a command becomes the team's weekly update.
        if ($session->state === 'check_in' && ! in_array($command, ['LEARN', 'NEXT', 'PROGRESS', 'HELP', 'MENU'], true)) {
            $this->saveCheckIn($session, $user, $text);

            return;
        }

        match (true) {
            in_array($command, ['HELP', 'MENU', 'HI', 'HELLO', 'HOLA', 'SAWUBONA', 'DUMELA'], true) => $this->menu($session),
            $command === 'LEARN' => $this->learn($session, $user),
            $command === 'PROGRESS' => $this->progress($session, $user),
            $command === 'NEXT' => $this->next($session, $user),
            $session->state === 'choose_course' && ctype_digit($text) => $this->chooseCourse($session, $user, (int) $text),
            $session->state === 'quiz' && ctype_digit($text) => $this->answer($session, $user, (int) $text),
            default => $this->reply($session, "Sorry, I didn't get that.\n\n".self::MENU),
        };
    }

    private function menu(WhatsAppSession $session): void
    {
        $session->moveTo('menu');
        $this->reply($session, self::MENU);
    }

    private function learn(WhatsAppSession $session, User $user): void
    {
        $courses = $this->courses($user);
        $current = $courses->first(fn (Course $c): bool => $this->nextLesson($user, $c) !== null
            && Enrollment::where('user_id', $user->id)->where('course_id', $c->id)->exists());

        if ($current !== null) {
            $this->startLesson($session, $user, $current);

            return;
        }
        if ($courses->isEmpty()) {
            $this->reply($session, 'There are no courses for you yet. Have a look on the website: '.url('/learning'));

            return;
        }
        $session->moveTo('choose_course', ['courses' => $courses->pluck('id')->all()]);
        $list = $courses->values()->map(fn (Course $c, int $i): string => ($i + 1).'. '.$c->title.' ('.$c->minutes.' min)')->implode("\n");
        $this->reply($session, "Which course? Reply with the number.\n".$list);
    }

    private function chooseCourse(WhatsAppSession $session, User $user, int $number): void
    {
        /** @var list<int> $ids */
        $ids = $session->get('courses', []);
        $course = isset($ids[$number - 1]) ? Course::find($ids[$number - 1]) : null;
        if ($course === null || ! Gate::forUser($user)->allows('view', $course)) {
            $this->reply($session, 'Please reply with one of the numbers in the list.');

            return;
        }
        Enrollment::firstOrCreate(['user_id' => $user->id, 'course_id' => $course->id]);
        $this->startLesson($session, $user, $course);
    }

    private function startLesson(WhatsAppSession $session, User $user, Course $course): void
    {
        $lesson = $this->nextLesson($user, $course);
        if ($lesson === null) {
            $this->reply($session, "You have finished {$course->title}. Well done! Reply LEARN to choose another course.");
            $session->moveTo('menu');

            return;
        }
        $session->moveTo('lesson', ['lesson' => $lesson->id, 'part' => 0]);
        $this->sendPart($session, $lesson, 0);
    }

    private function next(WhatsAppSession $session, User $user): void
    {
        $lesson = Lesson::find($session->get('lesson'));
        if ($lesson === null || ! in_array($session->state, ['lesson', 'quiz'], true)) {
            $this->learn($session, $user);

            return;
        }
        if ($session->state === 'quiz') {
            $this->askQuestion($session, $lesson, (int) $session->get('question', 0));

            return;
        }

        $part = (int) $session->get('part', 0) + 1;
        $parts = $this->parts($lesson);
        if ($part < count($parts)) {
            $session->moveTo('lesson', ['lesson' => $lesson->id, 'part' => $part]);
            $this->sendPart($session, $lesson, $part);

            return;
        }

        if ($lesson->type === LessonType::Quiz && $lesson->questions()->exists()) {
            $session->moveTo('quiz', ['lesson' => $lesson->id, 'question' => 0, 'answers' => []]);
            $this->askQuestion($session, $lesson, 0);

            return;
        }

        $this->finish($session, $user, $lesson, null);
    }

    private function sendPart(WhatsAppSession $session, Lesson $lesson, int $part): void
    {
        $parts = $this->parts($lesson);
        $total = count($parts);
        $header = $part === 0 ? "*{$lesson->course->title}*\n*{$lesson->title}*\n\n" : '';
        $last = $part === $total - 1;
        $footer = match (true) {
            ! $last => "\n\n({$this->of($part + 1, $total)}) Reply NEXT to continue.",
            $lesson->type === LessonType::Quiz && $lesson->questions()->exists() => "\n\nReply NEXT to start the quiz.",
            default => "\n\nReply NEXT to finish this lesson.",
        };
        $this->reply($session, $header.$parts[$part].$footer);
    }

    private function askQuestion(WhatsAppSession $session, Lesson $lesson, int $index): void
    {
        $questions = $lesson->questions()->orderBy('position')->orderBy('id')->get();
        /** @var QuizQuestion|null $question */
        $question = $questions->get($index);
        if ($question === null) {
            return;
        }
        $options = collect($question->options)->values()->map(fn (string $o, int $i): string => ($i + 1).'. '.$o)->implode("\n");
        $this->reply($session, 'Question '.($index + 1).' of '.$questions->count().":\n{$question->prompt}\n\n{$options}\n\nReply with the number.");
    }

    private function answer(WhatsAppSession $session, User $user, int $number): void
    {
        $lesson = Lesson::find($session->get('lesson'));
        if ($lesson === null) {
            $this->menu($session);

            return;
        }
        $questions = $lesson->questions()->orderBy('position')->orderBy('id')->get();
        $index = (int) $session->get('question', 0);
        /** @var QuizQuestion|null $question */
        $question = $questions->get($index);
        if ($question === null || $number < 1 || $number > count($question->options)) {
            $this->reply($session, 'Please reply with one of the option numbers.');

            return;
        }

        /** @var array<string, int> $answers */
        $answers = $session->get('answers', []);
        $answers[(string) $question->id] = $number - 1;
        $right = $number - 1 === $question->correct_option;
        $feedback = $right ? 'Correct ✅' : 'Not quite. The answer is '.($question->correct_option + 1).'.';
        if ($question->explanation) {
            $feedback .= ' '.$question->explanation;
        }

        if ($index + 1 < $questions->count()) {
            $session->moveTo('quiz', ['lesson' => $lesson->id, 'question' => $index + 1, 'answers' => $answers]);
            $this->reply($session, $feedback);
            $this->askQuestion($session, $lesson, $index + 1);

            return;
        }

        $result = $this->grade->handle($lesson, $answers);
        $this->reply($session, $feedback);
        if (! $result['passed']) {
            $session->moveTo('quiz', ['lesson' => $lesson->id, 'question' => 0, 'answers' => []]);
            $this->reply($session, "You scored {$result['score']}%. You need ".GradeQuiz::PASS_MARK.'% to pass. Reply NEXT to try the quiz again.');

            return;
        }
        $this->finish($session, $user, $lesson, $result['score']);
    }

    private function finish(WhatsAppSession $session, User $user, Lesson $lesson, ?int $score): void
    {
        $certificate = $this->complete->handle($user, $lesson, $score);
        $session->moveTo('menu');
        $done = ($score !== null ? "You scored {$score}%. " : '')."Lesson complete ✅: {$lesson->title}.";

        if ($certificate !== null) {
            $this->reply($session, $done."\n\nYou finished {$lesson->course->title} and earned your certificate 🎓 ".url('/certificates/'.$certificate->code)."\n\nReply LEARN to choose another course.");

            return;
        }
        $session->moveTo('lesson_done', ['course' => $lesson->course_id]);
        $this->reply($session, $done.' Reply LEARN for the next lesson.');
    }

    private function progress(WhatsAppSession $session, User $user): void
    {
        $lines = Enrollment::with('course')->where('user_id', $user->id)->get()->map(function (Enrollment $e) use ($user): string {
            $ids = $e->course->lessons()->pluck('id');
            $done = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $ids)->whereNotNull('completed_at')->count();

            return '• '.$e->course->title.': '.$done.' of '.$ids->count().' lessons'.($e->completed_at !== null ? ' 🎓' : '');
        });
        $this->reply($session, $lines->isEmpty() ? 'You have not started a course yet. Reply LEARN to start.' : "Your progress:\n".$lines->implode("\n")."\n\nReply LEARN to continue.");
    }

    private function saveCheckIn(WhatsAppSession $session, User $user, string $text): void
    {
        $teamId = (int) $session->get('team');
        WeeklyUpdate::updateOrCreate(
            ['team_id' => $teamId, 'week_of' => now()->startOfWeek()->toDateString()],
            ['author_id' => $user->id, 'wins' => mb_substr($text, 0, 2000)],
        );
        $session->moveTo('menu');
        $this->reply($session, 'Thanks! Your update is saved for your team and mentor. Reply LEARN to continue your course.');
    }

    /** @return Collection<int, Course> */
    private function courses(User $user): Collection
    {
        return Course::published()->orderBy('position')->get()
            ->filter(fn (Course $c): bool => Gate::forUser($user)->allows('view', $c) && Enrollment::where('user_id', $user->id)->where('course_id', $c->id)->whereNotNull('completed_at')->doesntExist())
            ->values()->toBase();
    }

    private function nextLesson(User $user, Course $course): ?Lesson
    {
        $done = LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->pluck('lesson_id');

        return $course->lessons()->whereNotIn('id', $done)->orderBy('position')->orderBy('id')->first();
    }

    /**
     * ★ Low data: the lesson as plain text in parts of up to 1 000 characters, split between paragraphs or sentences.
     *
     * @return list<string>
     */
    private function parts(Lesson $lesson): array
    {
        $text = trim((string) preg_replace(['/^#+\s*/m', '/\*\*(.+?)\*\*/', '/\n{3,}/'], ['', '*$1*', "\n\n"], (string) ($lesson->body ?? '')));
        if ($lesson->type === LessonType::Video && $lesson->video_url) {
            $text = trim(($lesson->summary ?? '')."\n\n".$text)."\n\n🎬 Watch the video (uses mobile data): ".$lesson->video_url;
        }
        if ($text === '') {
            $text = $lesson->summary ?? $lesson->title;
        }

        $parts = [];
        $current = '';
        foreach (preg_split('/(?<=\n\n)|(?<=[.!?])\s+/', $text) ?: [] as $piece) {
            if ($current !== '' && mb_strlen($current.' '.$piece) > self::PART_LENGTH) {
                $parts[] = trim($current);
                $current = '';
            }
            $current .= ($current === '' || str_ends_with($current, "\n") ? '' : ' ').$piece;
            while (mb_strlen($current) > self::PART_LENGTH) {
                $parts[] = trim(mb_substr($current, 0, self::PART_LENGTH));
                $current = mb_substr($current, self::PART_LENGTH);
            }
        }
        if (trim($current) !== '') {
            $parts[] = trim($current);
        }

        return $parts === [] ? [Str::limit($lesson->title, self::PART_LENGTH)] : $parts;
    }

    private function of(int $part, int $total): string
    {
        return $part.'/'.$total;
    }

    private function reply(WhatsAppSession $session, string $text): void
    {
        $this->whatsApp->sendText($session->phone, $text);
    }
}
