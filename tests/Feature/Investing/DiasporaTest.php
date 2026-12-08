<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Models\ExchangeRate;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Support\Fx;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiasporaTest extends TestCase
{
    use RefreshDatabase;

    private User $investor;

    private User $admin;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->investor = User::factory()->create(['name' => 'Naledi in London', 'verified_at' => now(), 'mobile' => '+27823334444', 'mobile_verified_at' => now()]);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $founder = User::factory()->create();
        $this->venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'tagline' => 'Clean water for farms',
            'stage' => 'pilot', 'status' => 'live', 'sector' => 'agriculture', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 470000]);
        PitchLinkAnswer::create(['user_id' => $this->investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
    }

    public function test_non_residents_confirm_the_guidance_and_see_amounts_in_their_currency_and_rand(): void
    {
        $this->actingAs($this->investor)->put(route('investing.residency.update'), ['residency' => 'non_resident', 'country' => 'GB', 'currency' => 'GBP'])->assertSessionHasErrors('acknowledge');
        $this->actingAs($this->investor)->put(route('investing.residency.update'), ['residency' => 'non_resident', 'country' => 'GB', 'currency' => 'GBP', 'acknowledge' => true])
            ->assertSessionHasNoErrors();
        $profile = InvestorProfile::where('user_id', $this->investor->id)->firstOrFail();
        $this->assertSame(['non_resident', 'GB', 'GBP'], [$profile->residency, $profile->country, $profile->currency]);
        $this->assertNotNull($profile->exchange_control_ack_at);

        // No rate yet: rand only.
        $this->actingAs($this->investor)->get('/investor/pitches')->assertInertia(fn ($p) => $p->where('fx', null));

        $this->actingAs($this->investor)->post(route('investing.admin.diaspora.rate'), ['currency' => 'GBP', 'zar_per_unit' => 23.5])->assertForbidden();
        $this->actingAs($this->admin)->post(route('investing.admin.diaspora.rate'), ['currency' => 'GBP', 'zar_per_unit' => 23.5])->assertSessionHasNoErrors();
        $this->actingAs($this->investor)->get('/investor/pitches')->assertInertia(fn ($p) => $p->where('fx.currency', 'GBP')->where('fx.symbol', '£')
            ->where('fx.zarPerUnit', 23.5)->where('fx.manual', true)->where('pitches.data.0.amount', 470000));
        $this->assertSame(20000.0, Fx::convert(470000, 'GBP'));

        // Residents (and everyone else) see rand only.
        $other = User::factory()->create();
        $this->actingAs($other)->get('/dashboard')->assertInertia(fn ($p) => $p->where('fx', null));
    }

    public function test_daily_rates_keep_manual_overrides_until_staff_switch_back(): void
    {
        $feed = ['date' => '2027-03-01', 'rates' => ['USD' => 0.05, 'GBP' => 0.04, 'EUR' => 0.0625, 'AUD' => 0.08, 'JPY' => 8]];
        Http::fake(['api.frankfurter.app/*' => Http::sequence()->push($feed)->push($feed)->push('', 500)]);
        $this->actingAs($this->admin)->post(route('investing.admin.diaspora.rate'), ['currency' => 'GBP', 'zar_per_unit' => 23.5]);
        $this->artisan('rates:refresh')->assertSuccessful();
        $latest = fn (string $c) => ExchangeRate::where('currency', $c)->latest('id')->firstOrFail();
        $this->assertSame([20.0, 16.0, 12.5], [(float) $latest('USD')->zar_per_unit, (float) $latest('EUR')->zar_per_unit, (float) $latest('AUD')->zar_per_unit]);
        $this->assertSame([23.5, true], [(float) $latest('GBP')->zar_per_unit, $latest('GBP')->manual]);
        $this->assertSame(0, ExchangeRate::where('currency', 'JPY')->count());

        $this->actingAs($this->admin)->post(route('investing.admin.diaspora.automatic', 'GBP'))->assertSessionHasNoErrors();
        $this->artisan('rates:refresh');
        $this->assertSame([25.0, false], [(float) $latest('GBP')->zar_per_unit, $latest('GBP')->manual]);
        $this->actingAs($this->admin)->get('/admin/diaspora')->assertInertia(fn ($p) => $p->component('admin/diaspora')->where('rates.1.currency', 'GBP')->where('rates.1.zarPerUnit', 25));

        // A failed feed changes nothing.
        $count = ExchangeRate::count();
        $this->artisan('rates:refresh')->assertSuccessful();
        $this->assertSame($count, ExchangeRate::count());
    }

    public function test_showcases_guidance_and_the_commitment_check_for_non_residents(): void
    {
        $this->get('/diaspora')->assertInertia(fn ($p) => $p->component('public/diaspora')->has('ventures', 0));
        $this->actingAs($this->investor)->post(route('investing.admin.diaspora.showcase', $this->venture))->assertForbidden();
        $this->actingAs($this->admin)->post(route('investing.admin.diaspora.showcase', $this->venture))->assertRedirect();
        auth()->logout();
        $page = $this->get('/diaspora')->assertInertia(fn ($p) => $p->where('ventures.0.name', 'Lima Water'));
        $this->assertStringNotContainsString('470', (string) $page->getContent());
        $this->get('/diaspora/exchange-control')->assertOk()->assertSee('exchange-control guidance', false);
        $this->actingAs($this->investor)->get('/investor/pitches?showcase=1')->assertInertia(fn ($p) => $p->has('pitches.data', 1)->where('pitches.data.0.showcase', true));

        // Non-residents who have not confirmed the guidance cannot commit.
        SiteSettings::set('deals', ['commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys Inc.', 'legal_signoff_on' => '2027-03-01', 'minimum' => 1000]);
        InvestorProfile::where('user_id', $this->investor->id)->update(['residency' => 'non_resident', 'country' => 'GB', 'exchange_control_ack_at' => null]);
        $this->actingAs($this->investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 5000, 'risks' => true])
            ->assertSessionHasErrors(['amount' => 'Read the exchange-control guidance and confirm it under "Country and currency" first.']);
    }
}
