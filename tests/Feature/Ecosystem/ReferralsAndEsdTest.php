<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\EsdContribution;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Support\Referrals;
use App\Modules\Investing\Models\VentureExit;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;
use ZipArchive;

class ReferralsAndEsdTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-03-10 10:00', 'Africa/Johannesburg'));
    }

    private function signUp(string $code, int $n, string $ip): User
    {
        $this->withCookie(ReferralCode::COOKIE, $code)->withServerVariables(['REMOTE_ADDR' => $ip])->post('/register', [
            'name' => 'Person '.$n.' Dlamini', 'email' => "p{$n}@example.co.za", 'mobile' => '08212300'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            'date_of_birth' => now()->subYears(25)->toDateString(), 'password' => 'Str0ng!Passw0rd#2027', 'password_confirmation' => 'Str0ng!Passw0rd#2027',
            'roles' => ['student'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertRedirect();
        auth()->logout();

        return User::where('email', "p{$n}@example.co.za")->firstOrFail();
    }

    public function test_everyone_gets_a_link_flagged_referrals_never_count_and_the_reward_follows_verification(): void
    {
        $thandi = User::factory()->create(['name' => 'Thandi Mokoena', 'mobile' => '+27829999999']);
        $page = $this->actingAs($thandi)->get('/referrals')->assertInertia(fn ($p) => $p->component('referrals/index')->where('counts.signedUp', 0));
        $code = ReferralCode::where('user_id', $thandi->id)->whereNull('organisation_id')->firstOrFail();
        $this->assertStringEndsWith('/r/'.$code->code, (string) $page->viewData('page')['props']['link']);
        // Clicking your own link sets nothing.
        $this->actingAs($thandi)->get('/r/'.$code->code)->assertRedirect('/referrals')->assertCookieMissing(ReferralCode::COOKIE);
        auth()->logout();

        // Two sign-ups from one address are fine; the third that day is flagged.
        $people = [$this->signUp($code->code, 1, '10.0.0.1'), $this->signUp($code->code, 2, '10.0.0.1'), $this->signUp($code->code, 3, '10.0.0.1')];
        $this->assertSame([null, null], [$people[0]->referral_flag, $people[1]->referral_flag]);
        $this->assertNotNull($people[2]->referral_flag);
        foreach (range(4, 6) as $n) {
            $people[] = $this->signUp($code->code, $n, '10.0.0.'.$n);
        }

        // Nothing counts until people verify.
        $this->actingAs($thandi)->get('/referrals')->assertInertia(fn ($p) => $p->where('counts.signedUp', 6)->where('counts.verified', 0)
            ->where('counts.flagged', 1)->where('reward.coupon', null));
        foreach ($people as $person) {
            $person->forceFill(['mobile_verified_at' => now()])->save();
        }
        // Five unflagged and verified: the reward is issued once.
        $this->assertSame(1, Coupon::where('code', 'like', 'REF-%')->count());
        $coupon = Coupon::where('code', 'like', 'REF-%')->firstOrFail();
        $this->assertSame([100, 1], [$coupon->percent_off, $coupon->max_redemptions]);
        $this->assertContains('investor_monthly', $coupon->plan_keys ?? []);
        $this->assertSame(1, UserNotification::where('user_id', $thandi->id)->where('title', 'like', 'Five people%')->count());
        $this->actingAs($thandi)->get('/referrals')->assertInertia(fn ($p) => $p->where('counts.verified', 5)->where('points', 50)
            ->where('badges', ['First sign-up', 'Connector: 5 verified'])->where('reward.coupon.code', $coupon->code)
            ->where('leaderboard.0.name', 'Thandi M.')->where('leaderboard.0.verified', 5));

        // Staff can clear a flag after checking; then it counts.
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($thandi)->post(route('ecosystem.admin.referrals.clear', $people[2]))->assertForbidden();
        $this->actingAs($moderator)->get('/admin/referrals')->assertInertia(fn ($p) => $p->has('flagged', 1)->where('flagged.0.referrer', 'Thandi Mokoena'));
        $this->actingAs($moderator)->post(route('ecosystem.admin.referrals.clear', $people[2]))->assertSessionHasNoErrors();
        $this->assertSame(6, Referrals::verifiedCount($thandi));
        $this->assertSame(1, Coupon::where('code', 'like', 'REF-%')->count());
    }

    public function test_alumni_badge_for_founders_with_a_confirmed_exit(): void
    {
        $founder = User::factory()->create(['verified_at' => now()]);
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima', 'slug' => 'lima', 'stage' => 'pilot', 'status' => 'live']);
        $profile = MentorProfile::create(['user_id' => $founder->id, 'headline' => 'Water mentor', 'bio' => str_repeat('Mentor. ', 12), 'capacity' => 2,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => ['agriculture']]);
        $this->actingAs($founder)->get('/referrals')->assertInertia(fn ($p) => $p->where('alumni', false));
        $exit = VentureExit::create(['venture_id' => $venture->id, 'kind' => 'acquisition', 'exit_on' => now()->subMonth(), 'details' => 'Bought by AquaCo.', 'status' => 'pending']);
        $this->actingAs($founder)->get('/referrals')->assertInertia(fn ($p) => $p->where('alumni', false));
        $exit->update(['status' => 'checked']);
        $this->actingAs($founder)->get('/referrals')->assertInertia(fn ($p) => $p->where('alumni', true));
        $this->assertTrue(Referrals::isAlumni($founder->fresh() ?? $founder));
        $this->assertNotNull($profile);
    }

    public function test_corporates_record_esd_contributions_and_export_the_report_to_excel(): void
    {
        $admin = User::factory()->create();
        $corporate = Organisation::create(['name' => 'Big Bank', 'slug' => 'big-bank', 'type' => 'corporate', 'verified_at' => now()]);
        $corporate->members()->attach($admin->id, ['role' => 'admin']);
        $chapter = Organisation::create(['name' => 'Wits', 'slug' => 'wits', 'type' => 'campus_chapter', 'verified_at' => now()]);
        $chapter->members()->attach($admin->id, ['role' => 'admin']);
        $venture = Venture::create(['created_by' => User::factory()->create()->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water',
            'legal_name' => 'Lima Water (Pty) Ltd', 'cipc_number' => '2021/123456/07', 'stage' => 'pilot', 'status' => 'live']);
        VentureUpdate::create(['venture_id' => $venture->id, 'period' => '2027-01-01', 'revenue' => 1, 'customers' => 1, 'jobs' => 7, 'cash' => 1,
            'highlights' => 'x', 'submitted_at' => now()]);

        $this->actingAs($admin)->get('/organisations/wits/esd')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/organisations/big-bank/esd')->assertForbidden();
        $entry = ['venture_id' => $venture->id, 'beneficiary' => 'Lima Water (Pty) Ltd', 'cipc_number' => '2021/123456/07', 'bbbee_level' => '1',
            'black_ownership' => 100, 'black_women_ownership' => 60, 'element' => 'enterprise_development', 'category' => 'grant', 'amount' => 250000, 'contributed_on' => '2026-06-15'];
        $this->actingAs($admin)->post(route('ecosystem.esd.store', $corporate), array_merge($entry, ['black_women_ownership' => 120]))->assertSessionHasErrors('black_women_ownership');
        $this->actingAs($admin)->post(route('ecosystem.esd.store', $corporate), $entry)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('ecosystem.esd.store', $corporate), ['beneficiary' => 'Kasi Bakery', 'element' => 'supplier_development', 'category' => 'shorter_payment_terms',
            'black_ownership' => 40, 'amount' => 50000, 'contributed_on' => '2026-12-01'])->assertSessionHasNoErrors();
        // Outside the financial year ending February 2027.
        $this->actingAs($admin)->post(route('ecosystem.esd.store', $corporate), array_merge($entry, ['contributed_on' => '2026-02-20', 'amount' => 999]))->assertSessionHasNoErrors();

        $this->actingAs($admin)->get('/organisations/big-bank/esd?year=2027&end=2')->assertInertia(fn ($p) => $p->component('organisations/esd')
            ->where('report.from', '2026-03-01')->where('report.to', '2027-02-28')->where('report.totals.spend', 300000)->where('report.totals.beneficiaries', 2)
            ->where('report.totals.blackOwnedSpend', 250000)->where('report.totals.blackWomenOwnedSpend', 250000)
            ->where('report.outcomes.linkedVentures', 1)->where('report.outcomes.jobsAtBeneficiaries', 7)->has('report.rows', 2));

        $response = $this->actingAs($admin)->get('/organisations/big-bank/esd.xlsx?year=2027&end=2')->assertOk();
        $path = (string) tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $response->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertStringContainsString('name="ESD contributions"', (string) $zip->getFromName('xl/workbook.xml'));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        foreach (['CIPC registration number', 'Black women ownership %', 'Lima Water (Pty) Ltd', 'Enterprise development', '<v>250000</v>', 'Shorter payment terms'] as $text) {
            $this->assertStringContainsString($text, $sheet);
        }
        $this->assertStringNotContainsString('<v>999</v>', $sheet);
        $this->assertStringContainsString('verification agency', (string) $zip->getFromName('xl/worksheets/sheet2.xml'));

        $contribution = EsdContribution::where('amount', 50000)->firstOrFail();
        $this->actingAs($admin)->delete(route('ecosystem.esd.destroy', [$corporate, $contribution]))->assertRedirect();
        $this->assertSame(2, EsdContribution::count());
    }
}
