<?php

namespace Tests\Feature\Protection;

use App\Models\User;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Protection\InvestorProtection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Syndicates\SyndicateFixtures;
use Tests\TestCase;

class InvestorProtectionTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    private User $thandi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
        $this->thandi = $this->investor('Thandi Mokoena');
        InvestorProfile::where('user_id', $this->thandi->id)->update(['investor_category' => null, 'readiness_passed_at' => null]);
        PitchLinkAnswer::create(['user_id' => $this->thandi->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
    }

    /** @return list<int> */
    private function right(): array
    {
        return array_map(fn (array $q): int => $q[2], InvestorProtection::questions());
    }

    private function commit(array $extra = []): TestResponse
    {
        return $this->actingAs($this->thandi)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000, 'risks' => true, ...$extra]);
    }

    public function test_no_first_commitment_without_the_check(): void
    {
        $this->commit()->assertSessionHasErrors(['amount' => 'Before your first investment, complete the short investor check under "Before you invest".']);
        $this->actingAs($this->thandi)->get('/investor/pitches/lima-water/workspace')->assertInertia(fn (Assert $page) => $page->where('commitments.checkNeeded', true));

        // A sophisticated investor gives at least one reason.
        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'sophisticated', 'reasons' => [], 'answers' => $this->right()])->assertSessionHasErrors('reasons');
        // Every answer must be right; the explanations show which were not.
        $wrong = $this->right();
        $wrong[1] = 0;
        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'everyday', 'answers' => $wrong])->assertSessionHasErrors('answers');
        $this->commit()->assertSessionHasErrors('amount');
        $this->actingAs($this->thandi)->get('/investor/check')->assertInertia(fn (Assert $page) => $page->where('saved.passedOn', null));

        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'sophisticated', 'reasons' => ['unlisted'], 'answers' => $this->right(), 'back' => '/investor/pitches/lima-water/workspace'])
            ->assertRedirect('/investor/pitches/lima-water/workspace');
        $this->assertSame(['unlisted'], InvestorProfile::where('user_id', $this->thandi->id)->firstOrFail()->category_reasons);
        // Only paths on this site are followed.
        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'everyday', 'answers' => $this->right(), 'back' => 'https://evil.example'])->assertRedirect();
        $this->assertDatabaseHas('audit_events', ['action' => 'investor.check']);
        $this->commit()->assertSessionHasNoErrors();
        $this->assertSame(1, Commitment::where('user_id', $this->thandi->id)->count());
    }

    public function test_more_than_five_percent_of_net_worth_is_warned_not_blocked(): void
    {
        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'everyday', 'net_worth' => 600000, 'answers' => $this->right()])->assertSessionHasNoErrors();
        $this->actingAs($this->thandi)->get('/investor/pitches/lima-water/workspace')->assertInertia(fn (Assert $page) => $page->where('commitments.warnAbove', 30000));
        $this->commit()->assertSessionHasErrors(['large_ack']);
        $this->assertSame(0, Commitment::count());
        $this->commit(['large_ack' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, Commitment::count());

        // No net worth given: no warning (the band from onboarding is used when there is one).
        $sipho = $this->investor('Sipho Ndlovu');
        $this->assertNull(InvestorProtection::warning($sipho, 900000));
        InvestorProfile::where('user_id', $sipho->id)->update(['net_worth_band' => 'under_1m']);
        $this->assertNotNull(InvestorProtection::warning($sipho, 30000));
    }

    public function test_syndicate_backing_follows_the_same_rules(): void
    {
        $this->qualify($this->lead);
        $syndicate = $this->open();
        $this->actingAs($this->thandi)->post(route('investing.syndicates.back', $syndicate), ['amount' => 50000, 'risks' => true])->assertSessionHasErrors('amount');
        $this->actingAs($this->thandi)->post('/investor/check', ['category' => 'everyday', 'net_worth' => 600000, 'answers' => $this->right()]);
        $this->actingAs($this->thandi)->get('/syndicates/'.$syndicate->slug)->assertInertia(fn (Assert $page) => $page->where('checkNeeded', false)->where('warnAbove', 30000));
        $this->actingAs($this->thandi)->post(route('investing.syndicates.back', $syndicate), ['amount' => 50000, 'risks' => true])->assertSessionHasErrors('large_ack');
        $this->actingAs($this->thandi)->post(route('investing.syndicates.back', $syndicate), ['amount' => 50000, 'risks' => true, 'large_ack' => true])->assertRedirect();
        $this->assertSame(1, Commitment::where('syndicate_id', $syndicate->id)->count());
    }
}
