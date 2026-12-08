<?php

namespace Tests\Feature\Partners;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PartnerLiveChecksTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['mobile_verified_at' => now()]);
        $this->admin->assignRole('admin');
        config(['launch.partner_checks' => true]);
    }

    public function test_a_partner_takes_a_role_only_after_its_checks(): void
    {
        $partner = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $partner->update(['enabled' => true]);
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'escrow', 'partner_id' => $partner->id])
            ->assertSessionHasErrors(['assign' => 'Escrow.com is not ready yet: Licence number checked on the regulator\'s register; Contract signed; Test transaction completed in the partner\'s portal.']);
        $this->assertNull(Partners::active('escrow'));

        $this->actingAs($this->admin)->put('/admin/partners/'.$partner->id.'/checks', ['licence_number' => '', 'licence_checked_on' => now()->toDateString()])->assertSessionHasErrors('licence_number');
        $this->actingAs($this->admin)->put('/admin/partners/'.$partner->id.'/checks', ['licence_number' => 'CA DFPI 963 0000', 'licence_checked_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('licence_checked_on');
        $this->actingAs($this->admin)->put('/admin/partners/'.$partner->id.'/checks', [
            'licence_number' => 'CA DFPI 963 0000', 'licence_checked_on' => now()->toDateString(), 'contract_signed_on' => now()->subDay()->toDateString(), 'test_passed' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($partner->fresh()?->readyForLive());
        $this->assertDatabaseHas('audit_events', ['action' => 'partner.checks']);
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'escrow', 'partner_id' => $partner->id])->assertSessionHasNoErrors();
        $this->assertSame($partner->id, Partners::active('escrow')?->id);
    }

    public function test_tradesafe_goes_live_only_after_its_checks_and_a_passing_connection_test(): void
    {
        $tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $tradesafe->update(['enabled' => true, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'agent']]);
        $form = ['name' => 'TradeSafe', 'roles' => ['escrow'], 'enabled' => true, 'mode' => 'live', 'credentials' => ['client_id' => 'abc', 'client_secret' => '••••cret', 'agent_token' => 'agent']];
        $this->actingAs($this->admin)->put('/admin/partners/'.$tradesafe->id, $form)->assertSessionHasErrors('mode');

        $this->actingAs($this->admin)->put('/admin/partners/'.$tradesafe->id.'/checks', ['test_passed' => true])->assertSessionHasErrors('test_passed');
        Http::fake(['auth.tradesafe.co.za/*' => Http::response(['access_token' => 't', 'expires_in' => 3600]), 'api-developer.tradesafe.dev/*' => Http::response(['data' => ['tokens' => ['data' => []]]])]);
        $this->actingAs($this->admin)->post('/admin/partners/'.$tradesafe->id.'/test')->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/admin/partners/'.$tradesafe->id.'/checks', ['licence_number' => 'FSP 48843', 'licence_checked_on' => now()->toDateString(), 'contract_signed_on' => now()->toDateString()])->assertSessionHasNoErrors();
        $this->assertNotNull($tradesafe->fresh()?->test_passed_at);
        $this->actingAs($this->admin)->put('/admin/partners/'.$tradesafe->id, $form)->assertSessionHasNoErrors();
        $this->assertSame('live', $tradesafe->fresh()?->mode);
    }

    public function test_uprise_africa_carries_a_warning_to_confirm_it_still_operates(): void
    {
        $this->actingAs($this->admin)->get('/admin/partners')->assertInertia(fn (Assert $page) => $page
            ->where('partners', fn ($partners) => str_contains((string) collect($partners)->firstWhere('key', 'uprise')['checks']['statusNote'], 'Confirm directly with Uprise.Africa')));
    }
}
