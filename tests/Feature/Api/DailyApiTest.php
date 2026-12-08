<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Platform\Api\Models\DeviceToken;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyApiTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->course = Course::create(['slug' => 'start-here', 'title' => 'Start here', 'summary' => 'Basics', 'track' => 'foundation', 'level' => 'beginner', 'language' => 'en', 'minutes' => 20, 'position' => 1, 'published_at' => now()]);
        $this->course->lessons()->create(['position' => 1, 'title' => 'Your idea', 'type' => 'text', 'body' => 'Write it down.', 'minutes' => 5]);
        $quiz = $this->course->lessons()->create(['position' => 2, 'title' => 'Check', 'type' => 'quiz', 'minutes' => 5]);
        $quiz->questions()->create(['position' => 1, 'prompt' => 'Who are your customers?', 'options' => ['Everyone', 'A group you can name'], 'correct_option' => 1, 'explanation' => 'Be specific.']);
        Course::create(['slug' => 'mentoring', 'title' => 'Mentoring well', 'track' => 'mentor', 'level' => 'beginner', 'language' => 'en', 'minutes' => 10, 'position' => 2, 'published_at' => now()]);
    }

    /** @return array<string, string> */
    private function as(User $user): array
    {
        [, $plain] = DeviceToken::issue($user, 'Phone', 'android', '1.0.0', null);

        return ['Authorization' => 'Bearer '.$plain];
    }

    private function person(string $role = 'student'): User
    {
        $user = User::factory()->create(['mobile_verified_at' => now()]);
        $user->assignRole($role);

        return $user;
    }

    public function test_a_learner_downloads_a_course_and_completes_it_offline(): void
    {
        $learner = $this->person();
        $h = $this->as($learner);
        $this->getJson('/api/v1/learning/courses', $h)->assertOk()->assertJsonCount(1, 'courses')->assertJsonPath('courses.0.lessons', 2);

        $pack = $this->getJson('/api/v1/learning/courses/start-here', $h)->assertOk()->assertJsonPath('lessons.1.questions.0.options.1', 'A group you can name');
        $this->assertArrayNotHasKey('correct_option', $pack->json('lessons.1.questions.0'));
        $this->assertArrayNotHasKey('correct', $pack->json('lessons.1.questions.0'));
        $etag = (string) $pack->headers->get('ETag');
        $this->get('/api/v1/learning/courses/start-here', $h + ['If-None-Match' => $etag, 'Accept' => 'application/json'])->assertStatus(304);
        $this->getJson('/api/v1/learning/courses/mentoring', $h)->assertForbidden();

        [$text, $quiz] = Lesson::orderBy('position')->get()->all();
        $this->postJson('/api/v1/learning/lessons/'.$text->id.'/complete', ['offline' => true], $h)->assertOk()->assertJsonPath('certificate', null);
        $this->postJson('/api/v1/learning/lessons/'.$quiz->id.'/complete', [], $h)->assertUnprocessable();
        $qid = $quiz->questions()->value('id');
        $this->postJson('/api/v1/learning/lessons/'.$quiz->id.'/complete', ['answers' => [$qid => 0]], $h)->assertOk()->assertJsonPath('passed', false)->assertJsonPath('results.0.explanation', 'Be specific.');
        $done = $this->postJson('/api/v1/learning/lessons/'.$quiz->id.'/complete', ['answers' => [$qid => 1], 'offline' => true], $h)->assertOk()->assertJsonPath('passed', true);
        $this->assertSame(Certificate::where('user_id', $learner->id)->value('code'), $done->json('certificate.code'));
        $this->getJson('/api/v1/learning/courses', $h)->assertJsonPath('courses.0.completed', true);
    }

    public function test_founder_and_mentor_homes(): void
    {
        $founder = $this->person('founder');
        $mentor = $this->person('mentor');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($founder->id, ['role' => 'lead', 'joined_at' => now()]);
        Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live']);
        TeamGoal::create(['team_id' => $team->id, 'title' => '100 customers', 'metric' => 'customers', 'target' => '100', 'current' => '100', 'due_on' => now()->addMonth()]);
        $mentorship = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]);
        Meeting::create(['team_id' => $team->id, 'mentorship_id' => $mentorship->id, 'starts_at' => now()->addDay(), 'minutes' => 30, 'join_url' => 'https://meet.jit.si/lima', 'provider' => 'jitsi', 'status' => 'scheduled']);

        $h = $this->as($founder);
        $this->getJson('/api/v1/me', $h)->assertJsonPath('homes', ['learner', 'founder'])->assertJsonPath('summary.founder.ventures', 1);
        $this->getJson('/api/v1/founder/goals', $h)->assertOk()->assertJsonPath('goals.0.light', 'green')->assertJsonPath('goals.0.progress', 100);
        $this->getJson('/api/v1/founder/ventures', $h)->assertOk()->assertJsonPath('ventures.0.name', 'Lima Water')->assertJsonPath('ventures.0.update', null);

        $m = $this->as($mentor);
        $this->getJson('/api/v1/me', $m)->assertJsonPath('summary.mentor.upcomingSessions', 1)->assertJsonPath('summary.mentor.teams', 1);
        $this->getJson('/api/v1/mentor/sessions', $m)->assertJsonPath('sessions.0.team', 'Lima')->assertJsonPath('sessions.0.joinUrl', 'https://meet.jit.si/lima');
        $this->getJson('/api/v1/mentor/teams', $m)->assertJsonPath('teams.0.goals.green', 1);
        $this->getJson('/api/v1/mentor/milestones', $m)->assertJsonCount(0, 'milestones');
    }

    public function test_notifications_preferences_and_module_switches(): void
    {
        $user = $this->person();
        $h = $this->as($user);
        foreach (['First', 'Second'] as $title) {
            UserNotification::create(['user_id' => $user->id, 'category' => 'funding', 'title' => $title, 'action_url' => '/investor/portfolio']);
        }
        $list = $this->getJson('/api/v1/notifications', $h)->assertOk()->assertJsonPath('unread', 2)->assertJsonPath('notifications.0.title', 'Second');
        $this->postJson('/api/v1/notifications/read', ['ids' => [$list->json('notifications.0.id')]], $h)->assertJsonPath('unread', 1);
        $this->postJson('/api/v1/notifications/read', [], $h)->assertJsonPath('unread', 0);

        $this->putJson('/api/v1/me/preferences', ['low_data_mode' => true], $h)->assertJsonPath('lowDataMode', true);
        $this->getJson('/api/v1/me', $h)->assertJsonPath('lowDataMode', true);

        SiteSettings::set('modules', ['learning' => false]);
        $this->getJson('/api/v1/learning/courses', $h)->assertNotFound()->assertJsonPath('reason', 'module_off')->assertJsonPath('module', 'learning');
    }
}
