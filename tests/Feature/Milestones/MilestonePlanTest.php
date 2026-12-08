<?php

namespace Tests\Feature\Milestones;

use App\Modules\Investing\Escrow\Escrow;
use App\Modules\Investing\Milestones\Milestones;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Ventures\Models\Pitch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Syndicates\SyndicateFixtures;
use Tests\TestCase;

class MilestonePlanTest extends TestCase
{
    use RefreshDatabase;
    use SyndicateFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSyndicates();
        $this->goLive();
        Pitch::where('venture_id', $this->venture->id)->update(['amount' => 800000]);
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return [
            ['title' => 'Round verified', 'evidence_required' => '-', 'percent' => 40],
            ['title' => '100 paying households', 'evidence_required' => 'Customer list and bank statements', 'percent' => 35, 'due_on' => now()->addMonths(4)->toDateString()],
            ['title' => 'Second pump station', 'evidence_required' => 'Photos and municipal sign-off', 'percent' => 25, 'due_on' => now()->addMonths(9)->toDateString()],
        ];
    }

    public function test_large_raises_need_a_published_plan_before_anyone_commits(): void
    {
        $this->assertTrue(Milestones::required($this->venture));
        $investor = $this->investor('Thandi Mokoena');
        PitchLinkAnswer::create(['user_id' => $investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000, 'risks' => true])
            ->assertSessionHasErrors(['amount' => 'The founders are publishing their milestone plan. You can commit once it is published.']);

        // A smaller raise does not need one.
        Pitch::where('venture_id', $this->venture->id)->update(['amount' => 300000]);
        $this->assertFalse(Milestones::required($this->venture));
    }

    public function test_the_plan_follows_the_limits_and_locks_once_anyone_commits(): void
    {
        $url = '/ventures/lima-water/milestones';
        $this->actingAs($this->investor('Stranger'))->put($url, ['milestones' => $this->rows()])->assertForbidden();
        $bad = $this->rows();
        $bad[0]['percent'] = 60;
        $bad[1]['percent'] = 15;
        $this->actingAs($this->founder)->put($url, ['milestones' => $bad])->assertSessionHasErrors(['milestones' => 'At most 50% can be released when the round is verified.']);
        $bad = $this->rows();
        $bad[2]['percent'] = 30;
        $this->actingAs($this->founder)->put($url, ['milestones' => $bad])->assertSessionHasErrors(['milestones' => 'The shares must add up to 100% (now 105%).']);
        $bad = $this->rows();
        $bad[2]['due_on'] = now()->addMonth()->toDateString();
        $this->actingAs($this->founder)->put($url, ['milestones' => $bad])->assertSessionHasErrors('milestones');
        $five = [...$this->rows(), ['title' => 'x', 'evidence_required' => 'y', 'percent' => 0, 'due_on' => now()->addYear()->toDateString()], ['title' => 'x', 'evidence_required' => 'y', 'percent' => 0, 'due_on' => now()->addYears(2)->toDateString()]];
        $this->actingAs($this->founder)->put($url, ['milestones' => $five])->assertSessionHasErrors('milestones');

        $this->actingAs($this->founder)->put($url, ['milestones' => $this->rows()])->assertSessionHasNoErrors();
        $this->assertNull(Milestones::published($this->venture));
        $this->actingAs($this->founder)->put($url, ['milestones' => $this->rows(), 'publish' => true])->assertSessionHasNoErrors();
        $plan = Milestones::published($this->venture);
        $this->assertSame(['Round verified', '100 paying households', 'Second pump station'], $plan?->milestones->pluck('title')->all());
        $this->assertNull(Milestones::blocksCommitments($this->venture));

        $investor = $this->investor('Thandi Mokoena');
        PitchLinkAnswer::create(['user_id' => $investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($investor)->get('/investor/pitches/lima-water/workspace')->assertInertia(fn (Assert $page) => $page
            ->where('milestones.milestones.1.title', '100 paying households')->where('milestones.milestones.0.percent', 40));
        $this->actingAs($investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000, 'risks' => true])->assertSessionHasNoErrors();

        $this->actingAs($this->founder)->put($url, ['milestones' => $this->rows(), 'publish' => true])->assertSessionHasErrors(['milestones' => 'Investors have committed to this plan, so it can no longer change.']);
        $this->actingAs($this->founder)->get($url)->assertInertia(fn (Assert $page) => $page->component('ventures/milestones')->where('locked', true));
        $this->actingAs($this->founder)->get('/ventures/lima-water/investors')->assertInertia(fn (Assert $page) => $page->where('milestonesRequired', true)->where('milestones.status', 'published'));
    }

    public function test_tradesafe_gets_one_allocation_per_milestone_in_its_milestone_workflow(): void
    {
        $this->actingAs($this->founder)->put('/ventures/lima-water/milestones', ['milestones' => $this->rows(), 'publish' => true]);
        $tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $tradesafe->update(['enabled' => true, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent']]);
        Partners::assign('escrow', $tradesafe);
        $this->venture->forceFill(['escrow_token' => 'seller-tok'])->save();
        $graph = [];
        Http::fake([
            'auth.tradesafe.co.za/*' => Http::response(['access_token' => 't']),
            'api-developer.tradesafe.dev/*' => function ($request) use (&$graph) {
                $graph[] = json_decode($request->body(), true);

                return Http::response(['data' => str_contains((string) $request['query'], 'tokenCreate') ? ['tokenCreate' => ['id' => 'buyer']]
                    : ['transactionCreate' => ['id' => 'tx', 'state' => 'CREATED', 'allocations' => [['id' => 'a1'], ['id' => 'a2'], ['id' => 'a3']]]]]);
            },
        ]);
        $commitment = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor('Thandi')->id, 'amount' => 100001, 'status' => 'countersigned']);
        $payment = app(Escrow::class)->open($commitment);

        $input = collect($graph)->first(fn ($g) => str_contains($g['query'], 'transactionCreate'))['variables']['input'];
        $this->assertSame('MILESTONE', $input['workflow']);
        $this->assertSame([40000, 35000, 25001], array_column($input['allocations']['create'], 'value'));
        $plan = Milestones::published($this->venture);
        $this->assertSame(array_combine($plan?->milestones->pluck('id')->map(fn ($id) => (string) $id)->all() ?? [], ['a1', 'a2', 'a3']), $payment?->fresh()?->allocation_ids);
    }
}
