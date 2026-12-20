<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Platform\Operations\OperationsOverview;
use App\Modules\Ventures\Models\Venture;
use App\Support\Labels;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Regression tests for the QA report of 19 December (GE-001 to GE-049). */
class QaDecemberFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoShowcaseSeeder::class);
    }

    private function demo(string $who): User
    {
        return User::where('email', $who.'@demo.grassroots.test')->firstOrFail();
    }

    public function test_moderators_are_kept_out_of_money_and_platform_set_up_with_a_branded_page(): void
    {
        // GE-013, GE-035
        foreach (['/admin/billing', '/admin/integrations', '/admin/escrow', '/admin/modules'] as $path) {
            $this->actingAs($this->demo('moderator'))->get($path)->assertForbidden()
                ->assertInertia(fn (Assert $p) => $p->component('error')->where('status', 403));
            $this->actingAs($this->demo('admin'))->get($path)->assertOk();
        }
        // Moderators keep their checking queues.
        $this->actingAs($this->demo('moderator'))->get('/admin/milestones')->assertOk();
        $this->actingAs($this->demo('learner'))->get('/admin')->assertForbidden()->assertInertia(fn (Assert $p) => $p->component('error'));
    }

    public function test_a_job_reported_as_a_scam_leaves_the_board_while_it_is_checked(): void
    {
        // GE-022
        $report = ContentReport::where('content_type', 'job')->where('reason', 'scam')->firstOrFail();
        $job = VentureJob::findOrFail($report->content_id);
        $this->actingAs($this->demo('learner'))->get('/jobs')
            ->assertInertia(fn (Assert $p) => $p->where('jobs', fn ($jobs) => collect($jobs)->doesntContain('id', $job->id)));
        $this->actingAs($this->demo('learner'))->get('/jobs/'.$job->getRouteKey())->assertNotFound();
        $this->actingAs($this->demo('moderator'))->get('/jobs/'.$job->getRouteKey())->assertOk();
    }

    public function test_mentor_links_open_the_mentor_and_the_directory_scores_for_your_team(): void
    {
        // GE-001, GE-019
        $mentor = $this->demo('mentor');
        $profile = MentorProfile::where('user_id', $mentor->id)->firstOrFail();
        $this->assertSame('/mentors/'.$profile->id, MentorProfile::urlForUser($mentor->id));
        $this->assertGreaterThanOrEqual(3, MentorProfile::count());
        $this->actingAs($this->demo('founder'))->get('/mentors')->assertInertia(fn (Assert $p) => $p
            ->where('filters.team', fn ($team) => $team !== '' && $team !== 'none')
            ->where('mentors.0.match', fn ($match) => $match !== null)
            ->where('mentors.0.match.score', fn ($score) => $score > 0));
        $this->actingAs($this->demo('founder'))->get('/mentors?team=none')->assertInertia(fn (Assert $p) => $p->where('mentors.0.match', null));
    }

    public function test_a_goal_that_will_miss_its_date_is_amber_not_green(): void
    {
        // GE-027
        $goal = TeamGoal::query()->first();
        $this->assertNotNull($goal);
        $goal->forceFill(['target' => 100, 'current' => 1, 'due_on' => now()->addMonths(2)->toDateString(), 'created_at' => now()->subMonths(2)])->save();
        $goal = $goal->fresh();
        $this->assertNotNull($goal);
        $this->assertFalse($goal->projection()['willMeet'] ?? true);
        $this->assertNotSame('green', $goal->light());
    }

    public function test_role_counts_use_one_set_of_labels_and_count_everyone(): void
    {
        // GE-017
        $counts = OperationsOverview::roleCounts();
        $this->assertArrayHasKey('Student / Learner', $counts->all());
        $this->assertArrayNotHasKey('student', $counts->all());
        $before = (int) $counts->get('No role yet', 0);
        User::factory()->create();
        $this->assertSame($before + 1, OperationsOverview::roleCounts()->get('No role yet'));
    }

    public function test_the_knowledge_check_shows_the_saved_answers_and_dates_read_the_south_african_way(): void
    {
        // GE-030, GE-025
        $this->actingAs($this->demo('investor'))->get('/investor/check')->assertInertia(fn (Assert $p) => $p
            ->where('saved.answers', fn ($answers) => count($answers) === 4)
            ->where('saved.passedOn', fn ($on) => $on === null || preg_match('/^\d{1,2} [A-Z][a-z]{2} \d{4}$/', $on) === 1));
    }

    public function test_stored_slugs_are_shown_as_words(): void
    {
        // GE-029, GE-045, GE-046
        $this->assertSame('Water and sanitation', Labels::of('water_sanitation'));
        $this->assertSame('KwaZulu-Natal', Labels::of('kwazulu_natal'));
    }

    public function test_the_commit_form_knows_the_valuation_so_investors_see_their_stake(): void
    {
        $investor = $this->demo('investor');
        $venture = Venture::where('slug', 'demo-kasi-solar')->firstOrFail();
        PitchLinkAnswer::create(['user_id' => $investor->id, 'venture_id' => $venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($investor)->get('/investor/pitches/demo-kasi-solar/workspace')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('venture.preMoney', 1700000));
    }
}
