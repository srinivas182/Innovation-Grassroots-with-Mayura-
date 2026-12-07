<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Support\LearningRecord;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearningAcademyTest extends TestCase
{
    use RefreshDatabase;

    private Course $foundation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, FoundationTrackSeeder::class]);
        $this->foundation = Course::where('track', 'foundation')->firstOrFail();
    }

    private function learner(): User
    {
        $user = User::factory()->create(['active_role' => 'student']);
        $user->assignRole('student');

        return $user;
    }

    /** @return array<int, int> question id => correct option */
    private function correctAnswers(Lesson $quiz): array
    {
        return $quiz->questions->mapWithKeys(fn ($q) => [$q->id => $q->correct_option])->all();
    }

    public function test_the_seeded_foundation_track_covers_the_south_african_topics(): void
    {
        $titles = $this->foundation->lessons->pluck('title')->all();

        foreach (['Registering with CIPC and SARS', 'CSD and B-BBEE basics', 'Grants and funding', 'Pitching'] as $topic) {
            $this->assertContains($topic, $titles);
        }
        $this->assertSame('quiz', $this->foundation->lessons->last()->type->value);
    }

    public function test_learner_home_suggests_the_foundation_track(): void
    {
        $this->actingAs($this->learner())->get('/learn')->assertOk()
            ->assertInertia(fn ($page) => $page->component('learning/home')->where('foundation.slug', $this->foundation->slug)->where('continue', null));
    }

    public function test_catalogue_lists_foundation_first_and_filters(): void
    {
        $user = $this->learner();

        $this->actingAs($user)->get('/learn/courses')->assertOk()
            ->assertInertia(fn ($page) => $page->component('learning/catalogue')->has('courses', 2)->where('courses.0.track', 'foundation'));

        $this->actingAs($user)->get('/learn/courses?level=advanced')
            ->assertInertia(fn ($page) => $page->has('courses', 0));
    }

    public function test_drafts_are_hidden_from_learners(): void
    {
        $draft = Course::create(['slug' => 'draft', 'title' => 'Draft', 'track' => 'elective', 'level' => 'beginner', 'language' => 'English']);
        $user = $this->learner();

        $this->actingAs($user)->get('/learn/courses')->assertInertia(fn ($page) => $page->has('courses', 2));
        $this->actingAs($user)->get(route('learning.courses.show', $draft))->assertForbidden();
    }

    public function test_quiz_answers_are_never_sent_before_submitting(): void
    {
        $user = $this->learner();
        $quiz = $this->foundation->lessons->last();

        $this->actingAs($user)->get(route('learning.lessons.show', [$this->foundation, $quiz]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('learning/lesson')
                ->has('lesson.questions', 5)
                ->missing('lesson.questions.0.correct_option')
                ->missing('lesson.questions.0.explanation'));
    }

    public function test_completing_every_lesson_issues_a_verifiable_certificate(): void
    {
        $user = $this->learner();
        $this->actingAs($user)->post(route('learning.courses.enroll', $this->foundation));

        $lessons = $this->foundation->lessons;
        foreach ($lessons->where('type.value', 'text') as $lesson) {
            $this->actingAs($user)->post(route('learning.lessons.complete', [$this->foundation, $lesson]))->assertSessionHasNoErrors();
        }

        $this->assertFalse(LearningRecord::hasFoundationCertificate($user));

        $quiz = $lessons->last();
        $wrong = array_map(fn ($c) => ($c + 1) % 4, $this->correctAnswers($quiz));
        $this->actingAs($user)->post(route('learning.lessons.complete', [$this->foundation, $quiz]), ['answers' => $wrong])
            ->assertSessionHas('quizResult', fn ($r) => $r['passed'] === false && $r['score'] === 0);
        $this->assertSame(0, Certificate::count());

        $this->actingAs($user)->post(route('learning.lessons.complete', [$this->foundation, $quiz]), ['answers' => $this->correctAnswers($quiz)])
            ->assertSessionHas('certificateCode');

        $certificate = Certificate::firstOrFail();
        $this->assertTrue(LearningRecord::hasFoundationCertificate($user));
        $this->assertDatabaseHas('audit_events', ['action' => 'learning.certificate_issued']);

        $this->get(route('learning.certificates.verify', strtolower($certificate->code)))->assertOk()
            ->assertInertia(fn ($page) => $page->component('learning/certificate')
                ->where('certificate.name', $user->name)
                ->where('certificate.course', $this->foundation->title)
                ->missing('certificate.email'));

        $this->actingAs($user)->get('/settings/profile')
            ->assertInertia(fn ($page) => $page->where('certificates.0.code', $certificate->code));
    }

    public function test_unknown_certificate_codes_say_not_found(): void
    {
        $this->get(route('learning.certificates.verify', 'GE-NOPE-NOPE'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('certificate', null));
    }

    public function test_low_data_mode_hides_video_and_shows_the_summary(): void
    {
        $user = $this->learner();
        $video = $this->foundation->lessons()->create([
            'title' => 'Watch', 'type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'summary' => 'Text version', 'position' => 99,
        ]);

        $this->actingAs($user)->get(route('learning.lessons.show', [$this->foundation, $video]))
            ->assertInertia(fn ($page) => $page->where('lesson.videoUrl', 'https://youtu.be/dQw4w9WgXcQ'));

        $user->forceFill(['low_data_mode' => true])->save();
        $this->actingAs($user)->get(route('learning.lessons.show', [$this->foundation, $video]))
            ->assertInertia(fn ($page) => $page->where('lesson.videoUrl', null)->where('lesson.summary', 'Text version')->where('lowData', true));
    }

    public function test_lessons_must_belong_to_the_course_in_the_address(): void
    {
        $other = Course::where('track', 'elective')->firstOrFail();
        $lesson = $other->lessons->first();

        $this->actingAs($this->learner())->get(route('learning.lessons.show', [$this->foundation, $lesson]))->assertNotFound();
    }

    public function test_only_moderators_and_admins_use_the_course_builder(): void
    {
        $this->actingAs($this->learner())->get('/learn/manage')->assertForbidden();

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->actingAs($moderator)->get('/learn/manage')->assertOk();
        $this->actingAs($moderator)->post('/learn/manage', ['title' => 'Selling online', 'track' => 'elective', 'level' => 'beginner', 'language' => 'isiZulu'])
            ->assertRedirect(route('learning.manage.edit', 'selling-online'));

        $course = Course::where('slug', 'selling-online')->firstOrFail();

        $this->actingAs($moderator)->patch(route('learning.manage.update', $course), ['title' => 'Selling online', 'track' => 'elective', 'level' => 'beginner', 'language' => 'isiZulu', 'published' => true])
            ->assertSessionHasErrors('published');

        $this->actingAs($moderator)->post(route('learning.manage.lessons.store', $course), ['title' => 'Video', 'type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'minutes' => 6])
            ->assertSessionHasErrors('summary');
        $this->actingAs($moderator)->post(route('learning.manage.lessons.store', $course), ['title' => 'Intro', 'type' => 'text', 'body' => 'Hello', 'minutes' => 6])
            ->assertSessionHasNoErrors();
        $this->actingAs($moderator)->post(route('learning.manage.lessons.store', $course), ['title' => 'Check', 'type' => 'quiz', 'minutes' => 3]);

        $quiz = $course->lessons()->where('type', 'quiz')->firstOrFail();
        $this->actingAs($moderator)->post(route('learning.manage.questions.store', [$course, $quiz]), ['prompt' => 'Q?', 'options' => ['A', 'B'], 'correct_option' => 5])
            ->assertSessionHasErrors('correct_option');
        $this->actingAs($moderator)->post(route('learning.manage.questions.store', [$course, $quiz]), ['prompt' => 'Q?', 'options' => ['A', 'B'], 'correct_option' => 1])
            ->assertSessionHasNoErrors();

        $this->actingAs($moderator)->patch(route('learning.manage.lessons.move', [$course, $quiz]), ['direction' => 'up']);
        $this->assertSame('Check', $course->lessons()->first()->title);

        $this->actingAs($moderator)->patch(route('learning.manage.update', $course), ['title' => 'Selling online', 'track' => 'elective', 'level' => 'beginner', 'language' => 'isiZulu', 'published' => true])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($course->fresh()->published_at);
        $this->assertSame(9, $course->fresh()->minutes);
    }
}
