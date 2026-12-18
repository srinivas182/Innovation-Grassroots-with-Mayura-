<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChallengesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('corporate_admin');
        $this->organisation = Organisation::create(['name' => 'Polokwane Municipality', 'slug' => 'polokwane', 'type' => 'municipality', 'registration_number' => '2019/123456/07', 'verified_at' => now()]);
        $this->organisation->members()->attach($this->admin->id, ['role' => 'admin']);
    }

    private function create(array $overrides = []): Challenge
    {
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.store', $this->organisation), $overrides + [
            'title' => 'Cleaner taxi ranks', 'summary' => 'Ideas to keep taxi ranks clean and safe.',
            'brief' => str_repeat('Our taxi ranks serve 80 000 commuters a day and waste collection cannot keep up. ', 3),
            'prize_description' => 'R50 000 and a paid pilot', 'prize_value' => 50000,
            'criteria' => [['name' => 'Impact', 'weight' => 60], ['name' => 'Cost', 'weight' => 40]],
            'pathways' => ['mentoring', 'pilot'], 'nda_required' => false,
            'opens_at' => now()->toDateString(), 'closes_at' => now()->addDays(14)->toDateString(),
        ])->assertSessionHasNoErrors();

        return Challenge::latest('id')->firstOrFail();
    }

    private function entrant(): User
    {
        $u = User::factory()->create();
        $u->assignRole('student');

        return $u;
    }

    private function enter(Challenge $challenge, User $who, string $title = 'Bin sensors'): ChallengeSubmission
    {
        $this->actingAs($who)->post(route('ecosystem.challenges.submit', $challenge), [
            'title' => $title, 'summary' => 'Solar bins that text the depot when full.', 'details' => str_repeat('Each bin has a cheap sensor and a SIM card. ', 4), 'nda' => true,
        ])->assertSessionHasNoErrors();

        return ChallengeSubmission::latest('id')->firstOrFail();
    }

    public function test_a_challenge_publishes_to_the_public_site_only_when_published_and_verified(): void
    {
        $challenge = $this->create();
        $this->get('/challenges/'.$challenge->slug)->assertOk()->assertInertia(fn ($p) => $p->where('challenge.phase', 'draft')->where('canManage', true));
        auth()->logout();
        $this->get('/challenges/'.$challenge->slug)->assertNotFound();
        $this->get('/challenges')->assertInertia(fn ($p) => $p->has('open', 0));

        $this->actingAs($this->entrant())->post(route('ecosystem.challenges.publish', $challenge))->assertForbidden();
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.publish', $challenge))->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/challenges')->assertInertia(fn ($p) => $p->component('challenges/index')->where('open.0.title', 'Cleaner taxi ranks'));
        $this->get('/challenges/'.$challenge->slug)->assertOk()->assertSee('"@type":"Event"', false)
            ->assertInertia(fn ($p) => $p->where('challenge.phase', 'open')->where('challenge.pathways.1', 'A paid pilot with the organisation'));
        $this->get('/sitemap.xml')->assertSee('/challenges/'.$challenge->slug, false);

        $unverified = Organisation::create(['name' => 'New Co', 'slug' => 'new-co', 'type' => 'corporate', 'registration_number' => '2020/123456/07']);
        $unverified->members()->attach($this->admin->id, ['role' => 'admin']);
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.store', $unverified), [
            'title' => 'X', 'summary' => 'Y', 'brief' => str_repeat('z ', 60), 'prize_description' => 'R1', 'criteria' => [['name' => 'A', 'weight' => 1]],
            'pathways' => ['pilot'], 'opens_at' => now()->toDateString(), 'closes_at' => now()->addDay()->toDateString(),
        ]);
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.publish', Challenge::latest('id')->firstOrFail()))->assertSessionHasErrors('publish');
    }

    public function test_an_empty_extra_criterion_gets_a_clear_message(): void
    {
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.store', $this->organisation), [
            'title' => 'Leak reports', 'summary' => 'Report water leaks.', 'brief' => str_repeat('Leaks take nine days to fix. ', 6),
            'prize_description' => 'A pilot', 'criteria' => [['name' => 'Fit', 'weight' => 50], ['name' => '', 'weight' => 10]],
            'pathways' => ['pilot'], 'opens_at' => now()->toDateString(), 'closes_at' => now()->addDay()->toDateString(),
        ])->assertSessionHasErrors(['criteria.1.name' => 'Give every criterion a name, or remove the empty one.']);
        $this->assertSame(0, Challenge::count());
    }

    public function test_entries_are_time_stamped_with_a_fingerprint_once_per_person(): void
    {
        $challenge = $this->create();
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.publish', $challenge));
        $student = $this->entrant();

        $entry = $this->enter($challenge, $student);
        $this->assertSame(64, strlen($entry->fingerprint));
        $this->assertTrue($entry->fresh()->verify());
        $entry->forceFill(['details' => 'changed later'])->save();
        $this->assertFalse($entry->fresh()->verify(), 'Any change to the entry breaks the fingerprint.');

        $this->actingAs($student)->post(route('ecosystem.challenges.submit', $challenge), ['title' => 'Again', 'summary' => 'x', 'details' => str_repeat('y', 120)])->assertSessionHasErrors('title');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $student->id, 'title' => 'Entry received: Cleaner taxi ranks']);

        $this->travel(15)->days();
        $this->actingAs($this->entrant())->post(route('ecosystem.challenges.submit', $challenge), ['title' => 'Late', 'summary' => 'x', 'details' => str_repeat('y', 120)])->assertStatus(422);
    }

    public function test_nda_judging_is_blind_and_scores_average_for_the_organisation(): void
    {
        $challenge = $this->create(['nda_required' => true, 'nda_text' => 'Keep entries confidential.']);
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.publish', $challenge));
        $a = $this->enter($challenge, $this->entrant(), 'Bin sensors');
        $b = $this->enter($challenge, $this->entrant(), 'Rank marshals');

        $judgeOne = User::factory()->create();
        $judgeTwo = User::factory()->create();
        foreach ([$judgeOne, $judgeTwo] as $j) {
            $this->actingAs($this->admin)->post(route('ecosystem.challenges.judges', $challenge), ['email' => $j->email])->assertSessionHasNoErrors();
        }

        // Judges and admins must accept the NDA before they see entries.
        $this->actingAs($judgeOne)->get(route('ecosystem.judging.show', $challenge))->assertInertia(fn ($p) => $p->where('ndaAccepted', false)->has('submissions', 0));
        $this->actingAs($this->admin)->get(route('ecosystem.challenges.manage', $challenge))->assertInertia(fn ($p) => $p->where('ndaAccepted', false)->has('submissions', 0));
        $this->actingAs($judgeOne)->post(route('ecosystem.challenges.nda', $challenge));
        $this->actingAs($judgeTwo)->post(route('ecosystem.challenges.nda', $challenge));
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.nda', $challenge));

        $this->actingAs($judgeOne)->post(route('ecosystem.judging.score', [$challenge, $a]), ['scores' => [8, 6]])->assertSessionHasErrors('scores');
        $this->travel(15)->days();

        $this->actingAs($judgeOne)->post(route('ecosystem.judging.score', [$challenge, $a]), ['scores' => [8, 6], 'comment' => 'Clever and cheap.'])->assertSessionHasNoErrors();
        $this->actingAs($judgeTwo)->post(route('ecosystem.judging.score', [$challenge, $a]), ['scores' => [10, 9]]);
        $this->actingAs($judgeOne)->post(route('ecosystem.judging.score', [$challenge, $b]), ['scores' => [5, 5]]);
        $this->actingAs($judgeTwo)->post(route('ecosystem.judging.score', [$challenge, $a]), ['scores' => [11, 9]])->assertSessionHasErrors();
        $this->actingAs($this->entrant())->post(route('ecosystem.judging.score', [$challenge, $a]), ['scores' => [10, 10]])->assertForbidden();

        // Judge one sees only their own scores.
        $this->actingAs($judgeOne)->get(route('ecosystem.judging.show', $challenge))->assertInertia(fn ($p) => $p->where('submissions.0.myScores', [8, 6])->missing('submissions.0.average'));

        // Weighted: judge one (8*60 + 6*40)/100 = 7.2; judge two (10*60 + 9*40)/100 = 9.6; average 8.4.
        $this->actingAs($this->admin)->get(route('ecosystem.challenges.manage', $challenge))->assertInertia(fn ($p) => $p
            ->where('submissions.0.title', 'Bin sensors')->where('submissions.0.average', 8.4)->where('submissions.0.judges', 2)
            ->where('submissions.1.average', 5));
    }

    public function test_winners_are_routed_to_a_pathway_and_results_export_for_reporting(): void
    {
        $challenge = $this->create();
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.publish', $challenge));
        $lead = $this->entrant();
        $team = Team::create(['name' => 'BinBot', 'slug' => 'binbot', 'created_by' => $lead->id, 'invite_code' => 'BINBOT']);
        $team->members()->attach($lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->actingAs($lead)->post(route('ecosystem.challenges.submit', $challenge), ['title' => 'Bin sensors', 'summary' => 's', 'details' => str_repeat('d', 120), 'team_id' => $team->id])->assertSessionHasNoErrors();
        $winner = ChallengeSubmission::firstOrFail();
        $other = $this->enter($challenge, $this->entrant(), 'Posters');

        $this->actingAs($this->admin)->post(route('ecosystem.challenges.announce', $challenge))->assertSessionHasErrors('announce');
        $this->travel(15)->days();
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.decide', [$challenge, $winner]), ['status' => 'winner', 'pathway' => 'showroom'])->assertSessionHasErrors('pathway');
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.decide', [$challenge, $winner]), ['status' => 'winner', 'pathway' => 'pilot', 'pathway_note' => 'Pilot at Mankweng rank.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.decide', [$challenge, $other]), ['status' => 'not_selected']);
        $this->actingAs($this->admin)->post(route('ecosystem.challenges.announce', $challenge))->assertSessionHasNoErrors();

        $this->assertSame('closed', $challenge->fresh()->phase());
        $won = UserNotification::where('user_id', $lead->id)->where('title', 'You won: Cleaner taxi ranks!')->firstOrFail();
        // S22.5 Winners get a verifiable certificate; entrants not selected do not.
        $this->assertDatabaseHas('achievements', ['user_id' => $lead->id, 'type' => 'challenge_winner', 'title' => 'Winner: Cleaner taxi ranks', 'subject_name' => 'BinBot']);
        $this->assertDatabaseMissing('achievements', ['user_id' => $other->user_id]);
        // ★ S5-D1: a winner on the pilot pathway is invited straight into a pilot, and accepts it.
        $pilot = Pilot::firstOrFail();
        $this->assertSame(['invited', $team->id, $this->organisation->id], [$pilot->status, $pilot->team_id, $pilot->organisation_id]);
        $this->assertSame('/pilots/'.$pilot->id, $won->action_url);
        $this->actingAs($other->user)->post(route('ecosystem.pilots.accept', $pilot))->assertForbidden();
        $this->actingAs($lead)->post(route('ecosystem.pilots.accept', $pilot))->assertSessionHasNoErrors();
        $this->assertSame('running', $pilot->fresh()?->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $other->user_id, 'title' => 'Results: Cleaner taxi ranks']);
        $this->get('/challenges/'.$challenge->slug)->assertInertia(fn ($p) => $p->where('winners.0.title', 'Bin sensors')->where('winners.0.team', 'BinBot'));

        $csv = $this->actingAs($this->admin)->get(route('ecosystem.challenges.export', $challenge))->assertOk()->streamedContent();
        $this->assertStringContainsString('Fingerprint (SHA-256)', $csv);
        $this->assertStringContainsString('winner,pilot', $csv);
        $this->actingAs($lead)->get(route('ecosystem.challenges.export', $challenge))->assertForbidden();
    }
}
