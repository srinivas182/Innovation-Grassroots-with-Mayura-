<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Mentorship\Models\Mentorship;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * S61 Township jobs story: a city runs a sponsored challenge, a campus ambassador brings entrants,
 * the sponsor sees the reach as totals, and a support organisation matches finalists with mentors.
 */
class TownshipJobsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoShowcaseSeeder::class);
    }

    private function demo(string $name): User
    {
        return User::where('email', $name.'@demo.grassroots.test')->firstOrFail();
    }

    public function test_the_challenge_names_its_prize_sponsor(): void
    {
        $this->get('/challenges/demo-township-jobs')->assertInertia(fn (Assert $p) => $p->component('challenges/show')
            ->where('challenge.sponsor', 'Demo Department of Economic Development'));
    }

    public function test_an_ambassador_link_remembers_the_ambassador_and_entries_earn_points(): void
    {
        // A visitor who is not signed in follows the share link.
        $code = ReferralCode::where('user_id', $this->demo('ambassador')->id)->value('code');
        $this->get('/r/'.$code.'/c/demo-township-jobs')->assertRedirect('/challenges/demo-township-jobs')->assertCookie(ReferralCode::COOKIE);

        $this->actingAs($this->demo('ambassador'))->get('/organisations/demo-uj-chapter/chapter')
            ->assertInertia(fn (Assert $p) => $p->where('challenges.0.link', fn ($link) => str_contains($link, '/c/demo-township-jobs'))
                ->where('points.entry', 15));
    }

    public function test_the_sponsor_sees_totals_only_and_small_groups_are_hidden(): void
    {
        $this->actingAs($this->demo('sponsor'))->get('/sponsor')->assertInertia(fn (Assert $p) => $p
            ->where('challenges.0.entries', 3)
            ->where('challenges.0.byChapter.0.people', 'under 5')
            ->where('challenges.0.winners', []));
    }

    public function test_after_winners_are_announced_the_support_organisation_matches_a_finalist(): void
    {
        $challenge = Challenge::where('slug', 'demo-township-jobs')->firstOrFail();
        $corporate = $this->demo('corporate');
        $this->actingAs($corporate)->post("/challenges/{$challenge->slug}/close")->assertRedirect();
        $entry = ChallengeSubmission::where('challenge_id', $challenge->id)->where('user_id', $this->demo('thabang')->id)->firstOrFail();
        $this->actingAs($corporate)->post("/challenges/{$challenge->slug}/entries/{$entry->id}/decision", ['status' => 'shortlisted'])->assertRedirect();
        $winner = ChallengeSubmission::where('challenge_id', $challenge->id)->where('user_id', $this->demo('palesa')->id)->firstOrFail();
        $this->actingAs($corporate)->post("/challenges/{$challenge->slug}/entries/{$winner->id}/decision", ['status' => 'winner', 'pathway' => 'pilot'])->assertRedirect();
        $this->actingAs($corporate)->post("/challenges/{$challenge->slug}/announce")->assertRedirect();

        $partner = $this->demo('partner');
        $this->actingAs($partner)->get('/organisations/demo-big-bank/mentors')
            ->assertInertia(fn (Assert $p) => $p->where('finalists', fn ($f) => collect($f)->pluck('id')->contains($entry->id)));

        // A stranger to the organisation cannot match.
        $mentor = $this->demo('mentor3');
        $this->actingAs($this->demo('palesa'))->post("/organisations/demo-big-bank/finalists/{$entry->id}", ['mentor_id' => $mentor->id])->assertForbidden();

        $this->actingAs($partner)->post("/organisations/demo-big-bank/finalists/{$entry->id}", ['mentor_id' => $mentor->id])->assertRedirect();
        $this->assertTrue(Mentorship::where('mentor_id', $mentor->id)->where('team_id', $entry->team_id)->where('status', 'active')->exists());
        $this->actingAs($partner)->get('/organisations/demo-big-bank/mentors')->assertInertia(fn (Assert $p) => $p->where('finalists', fn ($f) => ! collect($f)->pluck('id')->contains($entry->id)));
    }
}
