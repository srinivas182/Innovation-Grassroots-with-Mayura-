<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\FakePayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Rewards\PayoutDriver;
use App\Modules\Ecosystem\Rewards\PayoutRun;
use App\Modules\Ecosystem\Sponsors\SponsorProfile;
use App\Modules\Identity\Support\TwoStep;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S23.2 Sponsor organisations: linked by staff, fund chapters, see ambassadors who agreed, and set their profile. */
class SponsorPortalTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $chapter;

    private Organisation $department;

    private User $admin;

    private User $chair;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->chapter = Organisation::create(['name' => 'Wits Enactus', 'slug' => 'wits-enactus', 'type' => 'campus_chapter', 'verified_at' => now()]);
        $this->department = Organisation::create(['name' => 'Gauteng Department of Economic Development', 'slug' => 'gauteng-ded', 'type' => 'government_department', 'verified_at' => now()]);
        $this->chair = User::factory()->create();
        $this->chapter->members()->attach($this->chair->id, ['role' => 'admin']);
        $this->officer = User::factory()->create(['name' => 'Thandi Officer']);
        $this->department->members()->attach($this->officer->id, ['role' => 'admin']);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->app->instance(PayoutDriver::class, new FakePayoutDriver);
    }

    private function ambassador(string $name, int $verifiedLastMonth): User
    {
        $person = User::factory()->create(['name' => $name, 'mobile' => '+2782'.random_int(1000000, 9999999), 'mobile_verified_at' => now()]);
        $person->assignRole('campus_ambassador');
        ReferralCode::create(['user_id' => $person->id, 'organisation_id' => $this->chapter->id, 'code' => strtolower(substr($name, 0, 4)).random_int(1000, 9999)]);
        foreach (range(1, $verifiedLastMonth) as $i) {
            User::factory()->create(['referred_by' => $person->id, 'referred_organisation_id' => $this->chapter->id, 'mobile_verified_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(2)]);
        }

        return $person;
    }

    public function test_staff_link_a_sponsor_who_funds_the_chapter_and_sees_ambassadors_who_agreed(): void
    {
        $this->assertFalse(TwoStep::isRequiredFor(User::factory()->create()));
        $this->actingAs($this->officer)->get('/sponsor')->assertForbidden();
        $this->actingAs($this->chair)->post('/admin/ambassador-sponsors', ['chapter' => 'wits-enactus', 'sponsor' => 'gauteng-ded'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/ambassador-sponsors', ['chapter' => 'wits-enactus', 'sponsor' => 'gauteng-ded'])->assertSessionHasNoErrors();
        $this->assertSame($this->department->id, ChapterReward::where('organisation_id', $this->chapter->id)->value('sponsor_organisation_id'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->officer->id]);

        // The department's officer now has the sponsor portal and two-step login.
        $this->assertTrue(TwoStep::isRequiredFor($this->officer));
        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/chapters/wits-enactus', ['enabled' => true, 'rand_per_point' => 2, 'monthly_cap' => 100])->assertSessionHasNoErrors();
        $this->assertTrue(ChapterReward::where('organisation_id', $this->chapter->id)->value('enabled'));

        // The chapter keeps only its default payout once a sponsor organisation sets the funding.
        $this->actingAs($this->chair)->put('/organisations/wits-enactus/rewards', ['enabled' => false, 'rand_per_point' => 9, 'monthly_cap' => 9, 'default_method' => 'eft'])->assertSessionHasNoErrors();
        $settings = ChapterReward::where('organisation_id', $this->chapter->id)->sole();
        $this->assertSame([true, 200, 100, 'eft'], [$settings->enabled, $settings->cents_per_point, $settings->monthly_cap, $settings->default_method]);

        $kamo = $this->ambassador('Kamo Agreed', 3);
        $this->ambassador('Lindi Private', 4);
        $this->actingAs($kamo)->put('/ambassador/payout-details', ['method' => 'eft', 'holder' => 'K M', 'bank' => 'FNB', 'account' => '62000000001', 'branch' => '250655',
            'share_with_sponsor' => true])->assertSessionHasNoErrors();
        $this->assertNotNull(PayoutDetail::where('user_id', $kamo->id)->value('share_with_sponsor_at'));

        $this->artisan('ambassadors:payout-runs')->assertSuccessful();
        $run = PayoutRun::sole();
        $this->assertSame($this->department->id, $run->sponsor_organisation_id);
        $this->assertSame('Gauteng Department of Economic Development', $run->sponsor_name);
        $lines = $run->lines()->with('user')->get()->keyBy(fn ($l) => $l->user->name);
        $this->assertSame('pending', $lines['Kamo Agreed']->status);
        $this->assertSame('held', $lines['Lindi Private']->status);

        $this->actingAs($this->officer)->get('/sponsor')->assertOk()->assertInertia(fn ($page) => $page->component('sponsor/portal')
            ->where('sponsor.isAdmin', true)
            ->where('chapters.0.ambassadors', fn ($a) => collect($a)->pluck('name')->filter()->values()->all() === ['Kamo Agreed'] && count($a) === 2)
            ->where('chapters.0.totals.signups', 7)
            ->where('impact.total', 'under 5')
            ->where('runs.0.id', $run->id));
        // Names only, never contact or bank details.
        $page = $this->actingAs($this->officer)->get('/sponsor')->getContent();
        $this->assertStringNotContainsString((string) $kamo->mobile, (string) $page);
        $this->assertStringNotContainsString('62000000001', (string) $page);
        $this->actingAs($this->officer)->get('/admin/ambassador-payouts/'.$run->id.'/statement.xlsx')->assertOk();

        $this->actingAs($this->officer)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => true, 'finance_email' => 'finance@ded.gov.za', 'monthly_budget' => 5000])->assertSessionHasNoErrors();
        $this->assertTrue(SponsorProfile::where('organisation_id', $this->department->id)->value('auto_approve'));

        // Other organisations' staff see nothing.
        $other = User::factory()->create();
        $this->actingAs($other)->get('/sponsor?o=gauteng-ded')->assertForbidden();
        $this->actingAs($other)->put('/sponsor/gauteng-ded/profile', ['auto_approve' => false])->assertForbidden();
        $this->actingAs($other)->get('/admin/ambassador-payouts/'.$run->id.'/statement.xlsx')->assertForbidden();
    }
}
