<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\FakePayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutLine;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S22.4 Sponsor-funded ambassador rewards: verified points only, rate and cap, staff approval, airtime and EFT. */
class AmbassadorRewardsTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $chapter;

    private User $chair;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->chapter = Organisation::create(['name' => 'Wits Enactus', 'slug' => 'wits-enactus', 'type' => 'campus_chapter', 'verified_at' => now()]);
        $this->chair = User::factory()->create();
        $this->chapter->members()->attach($this->chair->id, ['role' => 'admin']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->app->instance(PayoutDriver::class, new FakePayoutDriver);
    }

    private function ambassador(string $name, int $verifiedLastMonth, int $flagged = 0): User
    {
        $person = User::factory()->create(['name' => $name, 'mobile' => '+2782'.random_int(1000000, 9999999), 'mobile_verified_at' => now()]);
        $person->assignRole('campus_ambassador');
        ReferralCode::create(['user_id' => $person->id, 'organisation_id' => $this->chapter->id, 'code' => strtolower(substr($name, 0, 4)).random_int(1000, 9999)]);
        $lastMonth = now()->subMonthNoOverflow()->startOfMonth()->addDays(3);
        foreach (range(1, $verifiedLastMonth + $flagged) as $i) {
            User::factory()->create(['referred_by' => $person->id, 'referred_organisation_id' => $this->chapter->id, 'mobile_verified_at' => $lastMonth,
                'referral_flag' => $i > $verifiedLastMonth ? 'same_network' : null]);
        }

        return $person;
    }

    public function test_chapter_switches_rewards_on_and_a_run_pays_verified_points_up_to_the_cap(): void
    {
        $this->actingAs($this->chair)->put('/organisations/wits-enactus/rewards', ['enabled' => true, 'rand_per_point' => 2, 'monthly_cap' => 100, 'default_method' => 'airtime'])
            ->assertSessionHasErrors('sponsor_name');
        $this->actingAs($this->chair)->put('/organisations/wits-enactus/rewards', [
            'enabled' => true, 'sponsor_name' => 'Wits Innovation Fund', 'rand_per_point' => 2, 'monthly_cap' => 100, 'default_method' => 'airtime',
        ])->assertSessionHasNoErrors();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->put('/organisations/wits-enactus/rewards', ['enabled' => false, 'rand_per_point' => 0, 'monthly_cap' => 0, 'default_method' => 'airtime'])->assertForbidden();

        $kamo = $this->ambassador('Kamo', 3, flagged: 2);   // 3 verified x 10 pts = 30 pts = R60; flagged ones never count
        $lindi = $this->ambassador('Lindi', 8);            // 80 pts = R160, capped at R100
        $this->actingAs($lindi)->put('/ambassador/payout-details', ['method' => 'eft', 'holder' => 'L Dube', 'bank' => 'Capitec', 'account' => '12'])->assertSessionHasErrors('account');
        $this->actingAs($lindi)->put('/ambassador/payout-details', ['method' => 'eft', 'holder' => 'L Dube', 'bank' => 'Capitec', 'account' => '1234567890', 'branch' => '470010'])->assertSessionHasNoErrors();
        $this->assertSame('Capitec ••••7890', PayoutDetail::where('user_id', $lindi->id)->sole()->maskedAccount());
        $this->assertStringNotContainsString('1234567890', (string) PayoutDetail::where('user_id', $lindi->id)->toBase()->value('bank'));

        $this->artisan('ambassadors:payout-runs')->assertSuccessful();
        $run = PayoutRun::sole();
        $lines = $run->lines()->get()->keyBy('user_id');
        $this->assertSame([30, 60, false, 'airtime'], [$lines[$kamo->id]->points, $lines[$kamo->id]->amount, $lines[$kamo->id]->capped, $lines[$kamo->id]->method]);
        $this->assertSame([80, 100, true, 'eft'], [$lines[$lindi->id]->points, $lines[$lindi->id]->amount, $lines[$lindi->id]->capped, $lines[$lindi->id]->method]);
        $this->assertSame(160, $run->total);
        // Running again does not double up.
        $this->artisan('ambassadors:payout-runs')->assertSuccessful();
        $this->assertSame(1, PayoutRun::count());

        $this->actingAs($this->chair)->post("/admin/ambassador-payouts/{$run->id}/approve")->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/ambassador-payouts?run='.$run->id)->assertInertia(fn ($p) => $p->where('run.total', 160)->has('run.lines', 2));
        $this->actingAs($this->admin)->post("/admin/ambassador-payouts/{$run->id}/approve")->assertSessionHasNoErrors();

        $this->assertSame('sent', $lines[$kamo->id]->fresh()?->status);
        $this->assertSame(60, app(PayoutDriver::class)->sent[0]['rand']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $kamo->id, 'title' => 'Your ambassador reward: R60 airtime']);
        $eft = $lines[$lindi->id]->fresh();
        $this->assertSame('awaiting_eft', $eft?->status);
        $this->assertSame('approved', $run->fresh()?->status);
        $this->actingAs($this->admin)->post("/admin/ambassador-payout-lines/{$eft?->id}/paid", ['reference' => ''])->assertSessionHasErrors('reference');
        $this->actingAs($this->admin)->post("/admin/ambassador-payout-lines/{$eft?->id}/paid", ['reference' => 'WIF-0042'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $run->fresh()?->status);

        $this->actingAs($this->chair)->get("/admin/ambassador-payouts/{$run->id}/statement.xlsx")->assertOk();
        $this->actingAs($stranger)->get("/admin/ambassador-payouts/{$run->id}/statement.xlsx")->assertForbidden();
        $this->actingAs($kamo)->get('/organisations/wits-enactus/chapter')->assertInertia(fn ($p) => $p->where('rewards.mine.statement.0.amount', 60)->where('rewards.sponsor', 'Wits Innovation Fund'));
    }

    public function test_held_lines_are_not_sent_and_chapters_without_rewards_get_no_run(): void
    {
        $this->artisan('ambassadors:payout-runs')->assertSuccessful();
        $this->assertSame(0, PayoutRun::count());

        $this->actingAs($this->chair)->put('/organisations/wits-enactus/rewards', ['enabled' => true, 'sponsor_name' => 'Wits', 'rand_per_point' => 1, 'monthly_cap' => 500, 'default_method' => 'data']);
        $kamo = $this->ambassador('Kamo', 2);
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts', ['organisation' => 'wits-enactus', 'month' => now()->format('Y-m')])->assertSessionHasErrors('month');
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts', ['organisation' => 'wits-enactus', 'month' => now()->subMonthNoOverflow()->format('Y-m')])->assertRedirect();
        $line = PayoutLine::sole();
        $this->assertSame(['data', 20], [$line->method, $line->amount]);
        $this->actingAs($this->admin)->post("/admin/ambassador-payout-lines/{$line->id}/hold")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/ambassador-payouts/'.$line->payout_run_id.'/approve');
        $this->assertSame('held', $line->fresh()?->status);
        $this->assertSame([], app(PayoutDriver::class)->sent);
    }
}
