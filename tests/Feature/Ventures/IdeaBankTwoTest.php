<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\IdeaBank\IdeaBank;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IdeaTeamInterest;
use App\Modules\Ventures\Models\IdeaUnlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S19.4 Idea Bank 2.0: readiness and guidance prices, royalty deals, "find me a team", settings and challenges first. */
class IdeaBankTwoTest extends TestCase
{
    use RefreshDatabase;

    private User $innovator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->innovator = User::factory()->create(['name' => 'Lerato Zulu']);
        $this->innovator->assignRole('student');
    }

    private function idea(string $deal): Idea
    {
        $this->actingAs($this->innovator)->post(route('ventures.ideas.store'), ['title' => 'Spaza stock app '.$deal, 'teaser' => 'Spaza shops reorder stock by WhatsApp from local wholesalers.',
            'body' => str_repeat('How it works: a WhatsApp bot reads the stock photo and drafts the order. ', 4), 'sector' => 'retail', 'deal' => $deal])->assertSessionHasNoErrors();
        $idea = Idea::latest('id')->firstOrFail();
        $this->actingAs($this->innovator)->post(route('ventures.ideas.register', $idea), ['ownership' => 'own', 'declare' => true, 'bank_holder' => 'T Seller', 'bank_name' => 'FNB', 'bank_account' => '62001234567', 'bank_branch' => '250655', 'bank_type' => 'Cheque'])->assertSessionHasNoErrors();

        return $idea->refresh();
    }

    public function test_readiness_sets_the_guidance_price_and_admins_set_commission_and_ranges(): void
    {
        $idea = $this->idea('either');
        $this->actingAs($this->innovator)->put(route('ventures.ideas.readiness', $idea), ['readiness' => 'validated', 'interviews' => 2])->assertSessionHasErrors('interviews');
        $this->actingAs($this->innovator)->put(route('ventures.ideas.readiness', $idea), ['readiness' => 'validated', 'interviews' => 12])->assertSessionHasNoErrors();
        $this->assertSame(['validated', 12], [$idea->fresh()?->readiness, $idea->fresh()?->interviews]);
        $this->actingAs($this->innovator)->get('/ideas/'.$idea->slug)->assertInertia(fn ($p) => $p->where('readiness.guidance.validated', [20000, 100000])
            ->where('commissionPercent', 10)->where('protection', IdeaBank::PROTECTION_NOTICE));

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $settings = ['commission_percent' => 8, 'guidance' => ['idea' => [1000, 10000], 'validated' => [10000, 60000], 'prototype' => [50000, 300000]]];
        $this->actingAs($moderator)->post(route('ventures.admin.idea-deals.settings'), $settings)->assertForbidden();
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.settings'), $settings)->assertSessionHasNoErrors();
        $this->assertSame([8.0, [10000, 60000]], [IdeaBank::commissionPercent(), IdeaBank::guidance('validated')]);
        $this->assertSame(800, IdeaBank::commission(10000));
    }

    public function test_royalty_offers_need_their_terms_and_put_them_in_the_agreement(): void
    {
        $idea = $this->idea('royalty');
        $buyer = User::factory()->create(['verified_at' => now()]);
        $buyer->assignRole('idea_buyer');
        IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'signed_at' => now()]);
        $this->actingAs($buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'royalty', 'amount' => 0, 'commission_seen' => true])
            ->assertSessionHasErrors(['royalty_percent', 'royalty_years']);
        $this->actingAs($buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'royalty', 'amount' => 0, 'royalty_percent' => 4, 'royalty_years' => 5, 'commission_seen' => true])
            ->assertSessionHasNoErrors();
        $offer = IdeaOffer::firstOrFail();
        $this->actingAs($this->innovator)->post(route('ventures.idea-offers.respond', $offer), ['action' => 'accept'])->assertSessionHasNoErrors();
        $document = LegalDocument::findOrFail($offer->fresh()?->legal_document_id);
        $this->assertStringContainsString('4% of the revenue', $document->body);
        $this->assertStringContainsString('LICENCE WITH ROYALTY', $document->body);
        $this->assertStringNotContainsString('escrow account', $document->body);
    }

    public function test_innovators_can_look_for_a_team_instead_of_a_buyer(): void
    {
        $idea = $this->idea('team');
        $buyer = User::factory()->create(['verified_at' => now()]);
        $buyer->assignRole('idea_buyer');
        $this->actingAs($buyer)->get('/idea-bank')->assertInertia(fn ($p) => $p->has('ideas', 0));
        IdeaUnlock::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'signed_at' => now()]);
        $this->actingAs($buyer)->post(route('ventures.idea-bank.offer', $idea), ['deal' => 'team', 'amount' => 5000, 'commission_seen' => true])->assertForbidden();

        $student = User::factory()->create(['name' => 'Thabo Ndlovu']);
        $student->assignRole('student');
        $this->actingAs($student)->get('/idea-teams')->assertInertia(fn ($p) => $p->component('ideas/teams')->where('ideas.0.slug', $idea->slug)->where('ideas.0.owner', 'Lerato'));
        $this->actingAs($student)->post(route('ventures.idea-teams.interest', $idea), ['role' => 'mentor', 'message' => str_repeat('I build things. ', 4)])->assertForbidden();
        $this->actingAs($student)->post(route('ventures.idea-teams.interest', $idea), ['role' => 'cofounder', 'message' => 'short'])->assertSessionHasErrors('message');
        $this->actingAs($student)->post(route('ventures.idea-teams.interest', $idea), ['role' => 'cofounder', 'message' => 'I write code and have sold to spaza shops for two years.'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $this->innovator->id)->where('title', 'like', 'Thabo Ndlovu would like to build%')->exists());

        $interest = IdeaTeamInterest::firstOrFail();
        $this->actingAs($student)->post(route('ventures.idea-teams.respond', $interest), ['decision' => 'accept'])->assertNotFound();
        $this->actingAs($this->innovator)->get('/ideas/'.$idea->slug)->assertInertia(fn ($p) => $p->where('interests.0.email', null));
        $this->actingAs($this->innovator)->post(route('ventures.idea-teams.respond', $interest), ['decision' => 'accept'])->assertSessionHasNoErrors();
        $team = Team::where('slug', 'idea-'.$idea->slug)->firstOrFail();
        $this->assertTrue($team->isLead($this->innovator) && $team->isMember($student));
        $this->actingAs($this->innovator)->get('/ideas/'.$idea->slug)->assertInertia(fn ($p) => $p->where('interests.0.email', $student->email));
    }

    public function test_the_idea_bank_opens_with_live_challenges(): void
    {
        $organisation = Organisation::create(['name' => 'Big Bank', 'slug' => 'big-bank', 'type' => OrganisationType::Incubator]);
        Challenge::create(['organisation_id' => $organisation->id, 'created_by' => $this->innovator->id, 'title' => 'Cash-free spaza payments', 'slug' => 'cash-free',
            'summary' => 'x', 'brief' => 'x', 'sector' => 'retail', 'prize_description' => 'R50 000 pilot', 'criteria' => [], 'pathways' => [], 'opens_at' => now()->subDay(), 'closes_at' => now()->addWeek(), 'published_at' => now()]);
        Challenge::create(['organisation_id' => $organisation->id, 'created_by' => $this->innovator->id, 'title' => 'Closed one', 'slug' => 'closed',
            'summary' => 'x', 'brief' => 'x', 'sector' => 'retail', 'prize_description' => 'R50 000 pilot', 'criteria' => [], 'pathways' => [], 'opens_at' => now()->subMonth(), 'closes_at' => now()->subDay(), 'published_at' => now()]);
        $this->actingAs($this->innovator)->get('/ideas')->assertInertia(fn ($p) => $p->has('challenges', 1)->where('challenges.0.title', 'Cash-free spaza payments')
            ->where('challenges.0.organisation', 'Big Bank'));
    }
}
