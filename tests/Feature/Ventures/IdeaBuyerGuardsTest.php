<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaUnlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S56 Anyone can buy ideas, with guards: verified first, mentors declare the relationship, and organisations buy in their own name. */
class IdeaBuyerGuardsTest extends TestCase
{
    use RefreshDatabase;

    private User $seller;

    private Idea $idea;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seller = User::factory()->create(['name' => 'Nomsa']);
        $this->idea = Idea::create(['owner_id' => $this->seller->id, 'slug' => 'paver-press', 'title' => 'Paver press', 'teaser' => str_repeat('A press for plastic pavers. ', 3),
            'body' => str_repeat('How the press works. ', 15), 'sector' => 'manufacturing', 'deal' => 'sale', 'asking_price' => 80000, 'status' => 'listed', 'registered_at' => now()]);
    }

    /** Unlock and sign: the NDA is done outside these checks. */
    private function unlocked(User $buyer): void
    {
        IdeaUnlock::create(['idea_id' => $this->idea->id, 'buyer_id' => $buyer->id, 'signed_at' => now()]);
    }

    private function offer(User $buyer, array $extra = []): TestResponse
    {
        return $this->actingAs($buyer)->post(route('ventures.idea-bank.offer', $this->idea), array_merge(['deal' => 'sale', 'amount' => 60000, 'commission_seen' => true], $extra));
    }

    public function test_an_unverified_member_can_browse_but_must_get_verified_before_unlocking_or_offering(): void
    {
        $investor = User::factory()->create();
        $investor->assignRole('investor');
        $this->actingAs($investor)->get('/idea-bank/paver-press')->assertOk()->assertInertia(fn (Assert $p) => $p->where('verified', false));
        $this->actingAs($investor)->post(route('ventures.idea-bank.unlock', $this->idea))->assertSessionHasErrors(['unlock' => IdeaBank::VERIFY_FIRST]);
        $this->assertSame(0, IdeaUnlock::count());

        $this->unlocked($investor);
        $this->offer($investor)->assertSessionHasErrors(['amount' => IdeaBank::VERIFY_FIRST]);

        $investor->forceFill(['verified_at' => now()])->save();
        $this->offer($investor)->assertRedirect();
        $this->assertSame(1, IdeaOffer::count());
    }

    public function test_a_mentor_buying_their_learners_idea_declares_it_and_hq_and_the_seller_see_it(): void
    {
        $mentor = User::factory()->create(['name' => 'Thandi', 'verified_at' => now()]);
        $mentor->assignRole('mentor');
        $team = Team::create(['name' => 'EcoBricks', 'slug' => 'ecobricks', 'created_by' => $this->seller->id, 'invite_code' => 'ECO001']);
        $team->members()->attach($this->seller->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'started_at' => now()->subMonths(2), 'status' => 'active']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->unlocked($mentor);

        $this->actingAs($mentor)->get('/idea-bank/paver-press')->assertInertia(fn (Assert $p) => $p->where('mentorsSeller', true));
        $this->offer($mentor)->assertSessionHasErrors('mentor_declared');
        $this->offer($mentor, ['mentor_declared' => true])->assertRedirect();
        $offer = IdeaOffer::firstOrFail();
        $this->assertNotNull($offer->mentor_declared_at);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'title' => "A mentor made an offer on their learner's idea"]);
        $this->actingAs($this->seller)->get('/idea-offers/'.$offer->id)->assertInertia(fn (Assert $p) => $p->where('mentorDeclared', true));

        // A mentor with no link to the seller sees no declaration.
        $other = User::factory()->create(['verified_at' => now()]);
        $other->assignRole('mentor');
        $this->actingAs($other)->get('/idea-bank/paver-press')->assertInertia(fn (Assert $p) => $p->where('mentorsSeller', false));
    }

    public function test_an_organisation_buys_in_its_own_name_and_the_name_goes_into_the_agreement(): void
    {
        $fund = User::factory()->create(['name' => 'Lerato', 'verified_at' => now()]);
        $fund->assignRole('investor');
        IdeaBuyerProfile::create(['user_id' => $fund->id, 'organisation' => 'Ubuntu Seed Fund', 'interests' => ['manufacturing']]);
        $this->unlocked($fund);
        $this->actingAs($fund)->get('/idea-bank/paver-press')->assertInertia(fn (Assert $p) => $p->where('organisation', 'Ubuntu Seed Fund'));

        $this->offer($fund, ['organisation' => 'Ubuntu Seed Fund (Pty) Ltd'])->assertRedirect();
        $offer = IdeaOffer::firstOrFail();
        $this->assertSame('Ubuntu Seed Fund (Pty) Ltd', $offer->organisation);
        $this->assertSame('Ubuntu Seed Fund (Pty) Ltd', IdeaBank::legalValues($this->idea, $fund, $offer)['{{buyer.organisation}}']);
        $this->actingAs($this->seller)->get('/idea-offers/'.$offer->id)->assertInertia(fn (Assert $p) => $p->where('organisation', 'Ubuntu Seed Fund (Pty) Ltd'));

        // Blank: the buyer acts in their own name.
        $person = User::factory()->create(['verified_at' => now()]);
        $this->unlocked($person);
        $this->offer($person, ['organisation' => ''])->assertRedirect();
        $this->assertNull(IdeaOffer::where('buyer_id', $person->id)->value('organisation'));
    }
}
