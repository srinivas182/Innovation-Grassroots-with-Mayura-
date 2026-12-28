<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\MentorshipEvidence;
use App\Modules\Mentorship\Support\VentureBuilder;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * S54 Minutes 28 Dec: without the Venture Builder certificate a learner or community innovator cannot reach investors
 * or idea buyers; with it the team sees matched investors, sends its pitch and accepts or declines interest.
 */
class VentureBuilderGateTest extends TestCase
{
    use RefreshDatabase;

    private User $nomsa;

    private User $mentor;

    private User $investor;

    private Team $team;

    private Mentorship $m;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ventures.venture_builder_gate' => true]);
        $this->seed(RolesSeeder::class);
        $this->nomsa = User::factory()->create(['name' => 'Nomsa']);
        $this->nomsa->syncRoles(['student', 'founder']);
        $this->mentor = User::factory()->create(['name' => 'Thandi']);
        $this->mentor->assignRole('mentor');
        $this->team = Team::create(['name' => 'EcoBricks', 'slug' => 'ecobricks', 'created_by' => $this->nomsa->id, 'invite_code' => 'ECO001']);
        $this->team->members()->attach($this->nomsa->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->m = Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()->subMonths(3), 'status' => 'active']);
        $this->venture = Venture::create(['team_id' => $this->team->id, 'created_by' => $this->nomsa->id, 'kind' => 'team_project', 'name' => 'EcoBricks', 'slug' => 'ecobricks',
            'stage' => 'pilot', 'status' => 'live', 'sector' => 'manufacturing', 'province' => 'kwazulu_natal', 'listed_at' => now(), 'description' => 'Pavers from plastic.']);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 250000]);
        $this->investor = User::factory()->create(['name' => 'Ubuntu Seed Fund', 'verified_at' => now()]);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now(), 'investor_type' => 'company',
            'sectors' => ['manufacturing'], 'stages' => ['pilot'], 'deal_types' => ['equity']]);
        PitchLinkAnswer::create(['user_id' => $this->investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
    }

    private function certify(): void
    {
        PrototypeEvidence::create(['venture_id' => $this->venture->id, 'level' => 4, 'created_by' => $this->nomsa->id, 'users_tested' => 25, 'summary' => '400 pavers laid.']);
        foreach (['confirm:prototype', 'confirm:venture'] as $item) {
            MentorshipEvidence::sign($this->m, $item, $this->nomsa, null, null);
            MentorshipEvidence::sign($this->m, $item, $this->mentor, null, null);
        }
    }

    public function test_investors_only_see_teams_with_the_certificate_and_ideas_stay_open_to_buyers(): void
    {
        $buyer = User::factory()->create(['verified_at' => now()]);
        $buyer->assignRole('idea_buyer');
        $idea = Idea::create(['owner_id' => $this->nomsa->id, 'slug' => 'paver-press', 'title' => 'Paver press', 'teaser' => 'A press for plastic pavers.',
            'body' => str_repeat('How the press works. ', 10), 'sector' => 'manufacturing', 'deal' => 'either', 'asking_price' => 80000, 'status' => 'listed', 'registered_at' => now()]);
        $direct = Venture::create(['created_by' => $buyer->id, 'kind' => 'market_ready', 'name' => 'Old Business', 'slug' => 'old-business', 'stage' => 'raise', 'status' => 'live',
            'sector' => 'retail', 'province' => 'gauteng', 'listed_at' => now(), 'market_access_at' => now()]);
        Pitch::create(['venture_id' => $direct->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 100000]);

        $this->actingAs($this->investor)->get('/investor/pitches')->assertInertia(fn (Assert $p) => $p->has('pitches.data', 1)->where('pitches.data.0.name', 'Old Business'));
        $this->actingAs($this->investor)->get('/investor/pitches/ecobricks')->assertNotFound();
        // S55 Pure ideas are sold without a prototype or certificate: buyers see them, with a badge once the seller is certified.
        $this->actingAs($buyer)->get('/idea-bank')->assertInertia(fn (Assert $p) => $p->has('ideas', 1)->where('ideas.0.certified', false));
        $this->actingAs($buyer)->get('/idea-bank/paver-press')->assertOk();

        $this->certify();
        $this->assertDatabaseHas('achievements', ['user_id' => $this->nomsa->id, 'type' => 'venture_builder']);
        $this->actingAs($this->investor)->get('/investor/pitches')->assertInertia(fn (Assert $p) => $p->has('pitches.data', 2));
        $this->actingAs($buyer)->get('/idea-bank')->assertInertia(fn (Assert $p) => $p->has('ideas', 1)->where('ideas.0.slug', $idea->slug)->where('ideas.0.certified', true));
    }

    public function test_the_certificate_follows_the_prototype_sign_off_and_registering_the_company_comes_after(): void
    {
        $steps = collect(JourneyCertificates::confirmable($this->m))->keyBy('key');
        $this->assertFalse($steps['confirm:venture']['ready']);
        $this->assertSame('Both sides sign "Prototype complete" first.', $steps['confirm:venture']['why']);
        $this->certify();
        $this->assertNotNull(VentureBuilder::certificate($this->team));
        // No CIPC number or market-ready venture was needed.
        $this->assertNull($this->venture->fresh()?->cipc_number);
    }

    public function test_a_team_without_the_certificate_cannot_list_or_send_its_pitch(): void
    {
        $draft = Venture::create(['team_id' => $this->team->id, 'created_by' => $this->nomsa->id, 'kind' => 'team_project', 'name' => 'Second', 'slug' => 'second',
            'stage' => 'idea', 'status' => 'draft', 'description' => 'Second idea.']);
        $draft->documents()->create(['disk' => 'documents', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime_type' => 'application/pdf', 'size' => 10, 'checksum' => str_repeat('a', 64), 'uploaded_by' => $this->nomsa->id]);
        $this->actingAs($this->nomsa)->post(route('ventures.submit', $draft))->assertSessionHasErrors('submit');

        $this->actingAs($this->nomsa)->get('/teams/ecobricks/workspace/market')->assertInertia(fn (Assert $p) => $p->component('workspace/market')
            ->where('unlocked', false)->where('certificate', null)->has('matches', 0)->where('journey.0.done', false));
        $this->actingAs($this->nomsa)->post('/teams/ecobricks/workspace/market/send', ['investor_id' => $this->investor->id])->assertForbidden();
    }

    public function test_a_certified_team_sends_its_pitch_to_a_matched_investor_and_answers_their_interest(): void
    {
        $this->certify();
        $this->actingAs($this->nomsa)->get('/teams/ecobricks/workspace/market')->assertInertia(fn (Assert $p) => $p->where('unlocked', true)
            ->where('certificate.issuedOn', now()->format('j M Y'))->has('matches', 1)->where('matches.0.id', $this->investor->id)
            ->where('matches.0.revealed', false)->where('matches.0.met', 3)->where('matches.0.reasons.0', 'Invests in Manufacturing'));

        // Mentors can see the tab but only the team sends.
        $this->actingAs($this->mentor)->post('/teams/ecobricks/workspace/market/send', ['investor_id' => $this->investor->id])->assertForbidden();
        $this->actingAs($this->nomsa)->post('/teams/ecobricks/workspace/market/send', ['investor_id' => $this->investor->id, 'message' => 'You back pilot-stage manufacturing.'])
            ->assertSessionHas('status', 'Pitch sent. The investor was told.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->investor->id, 'title' => 'EcoBricks sent you their pitch']);
        $this->actingAs($this->nomsa)->post('/teams/ecobricks/workspace/market/send', ['investor_id' => $this->investor->id])->assertSessionHasErrors('investor_id');

        // The investor opens it: seen, with the team's note and the certificate.
        $this->actingAs($this->investor)->get('/investor/pitches/ecobricks')->assertInertia(fn (Assert $p) => $p->component('investing/pitch')
            ->where('introduction.message', 'You back pilot-stage manufacturing.')->has('certificate.url'));
        $this->assertNotNull(PitchIntroduction::first()?->viewed_at);

        // No interest yet: nothing to accept.
        $this->actingAs($this->nomsa)->post("/teams/ecobricks/workspace/market/investors/{$this->investor->id}", ['response' => 'accepted'])->assertForbidden();
        $this->actingAs($this->investor)->post('/investor/pitches/ecobricks/decision', ['decision' => 'interested']);
        $this->actingAs($this->nomsa)->get('/teams/ecobricks/workspace/market')->assertInertia(fn (Assert $p) => $p
            ->where('replies.interested.0.name', 'Ubuntu Seed Fund')->where('matches.0.revealed', true));
        $this->actingAs($this->nomsa)->post("/teams/ecobricks/workspace/market/investors/{$this->investor->id}", ['response' => 'declined'])->assertSessionHasErrors('reason');
        $this->actingAs($this->nomsa)->post("/teams/ecobricks/workspace/market/investors/{$this->investor->id}", ['response' => 'accepted'])
            ->assertSessionHas('status', 'Accepted. The investor can now ask for a meeting.');
        $this->assertSame('accepted', PitchIntroduction::first()?->founder_response);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->investor->id, 'title' => 'EcoBricks would like to talk']);
        $this->assertSame('interested', InvestorDecision::latestFor($this->venture->id)[$this->investor->id]);
    }
}
