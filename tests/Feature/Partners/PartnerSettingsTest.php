<?php

namespace Tests\Feature\Partners;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PartnerSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function save(InvestmentPartner $p, array $changes): TestResponse
    {
        return $this->actingAs($this->admin)->put("/admin/partners/{$p->id}", [
            'name' => $p->name, 'roles' => $p->roles, 'enabled' => $p->enabled, 'mode' => $p->mode, ...$changes,
        ]);
    }

    public function test_the_five_suggested_partners_are_seeded_switched_off(): void
    {
        $this->assertSame(['tradesafe', 'uprise', 'gogetta', 'easyequities', 'escrow_com'], InvestmentPartner::orderBy('sort')->pluck('key')->all());
        $this->assertFalse(InvestmentPartner::where('enabled', true)->exists());
        $this->assertFalse(Partners::escrowActive());

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->get('/admin/partners')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/partners')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/partners')->has('partners', 5)->where('partners.0.fields.1.value', ''));
    }

    public function test_a_partner_needs_credentials_before_it_can_be_switched_on_and_secrets_stay_masked(): void
    {
        $tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $this->save($tradesafe, ['enabled' => true])->assertSessionHasErrors('partner');

        $this->save($tradesafe, ['enabled' => true, 'fee_percent' => 1.5, 'fee_minimum' => 100, 'credentials' => ['client_id' => 'abc', 'client_secret' => 'very-secret-1234', 'agent_token' => 'tok-agent']])->assertSessionHasNoErrors();
        $tradesafe->refresh();
        $this->assertTrue($tradesafe->enabled);
        $this->assertSame('very-secret-1234', $tradesafe->credential('client_secret'));
        $this->assertSame(1500, $tradesafe->feeOn(100000));
        $this->assertSame(100, $tradesafe->feeOn(1000));
        $this->assertDatabaseMissing('investment_partners', ['credentials' => 'very-secret-1234']);

        $this->actingAs($this->admin)->get('/admin/partners')->assertInertia(fn (Assert $page) => $page->where('partners.0.fields.1.value', '••••1234'));
        // Sending the masked value back keeps the stored secret.
        $this->save($tradesafe, ['credentials' => ['client_id' => 'abc', 'client_secret' => '••••1234', 'agent_token' => 'tok-agent']])->assertSessionHasNoErrors();
        $this->assertSame('very-secret-1234', $tradesafe->fresh()?->credential('client_secret'));
    }

    public function test_one_active_partner_per_role_only_when_switched_on_and_offering_it(): void
    {
        $escrowCom = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'escrow', 'partner_id' => $escrowCom->id])->assertSessionHasErrors('assign');

        // A manual escrow partner needs payment instructions before it can be switched on.
        $this->save($escrowCom, ['enabled' => true])->assertSessionHasErrors('partner');
        $this->save($escrowCom, ['enabled' => true, 'payment_instructions' => 'Pay Escrow.com transaction GE-{reference}'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'fica', 'partner_id' => $escrowCom->id])->assertSessionHasErrors('assign');
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'escrow', 'partner_id' => $escrowCom->id])->assertSessionHasNoErrors();
        $this->assertSame($escrowCom->id, Partners::active('escrow')?->id);
        $this->assertTrue(Partners::escrowActive());
        $this->assertDatabaseHas('audit_events', ['action' => 'partner.assigned']);

        // Switching the partner off makes the role inactive at once.
        $this->save($escrowCom->fresh() ?? $escrowCom, ['enabled' => false]);
        $this->assertNull(Partners::active('escrow'));
        $this->actingAs($this->admin)->put('/admin/partner-roles', ['role' => 'escrow', 'partner_id' => null])->assertSessionHasNoErrors();
        $this->assertNull(Partners::assignments()['escrow']);
    }

    public function test_staff_can_add_another_partner_as_manual(): void
    {
        $this->actingAs($this->admin)->post('/admin/partners', ['name' => 'Sasfin Nominees', 'roles' => ['nominee', 'custody']])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('investment_partners', ['key' => 'sasfin_nominees', 'driver' => 'manual', 'enabled' => false]);
    }

    public function test_the_tradesafe_connection_test_uses_a_client_credentials_token(): void
    {
        $tradesafe = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $tradesafe->update(['credentials' => ['client_id' => 'abc', 'client_secret' => 'secret', 'agent_token' => 'tok']]);
        Http::fake([
            // Stubs persist between calls, so the second token request (after the cache is cleared) fails from the sequence.
            'auth.tradesafe.co.za/*' => Http::sequence()->push(['access_token' => 'oauth-token', 'expires_in' => 3600])->push(['error' => 'invalid_client'], 401),
            'api-developer.tradesafe.dev/*' => Http::response(['data' => ['tokens' => ['data' => [['id' => 'tok']]]]]),
        ]);
        $this->actingAs($this->admin)->post("/admin/partners/{$tradesafe->id}/test")->assertSessionHas('status', 'Connected to TradeSafe sandbox.');
        Http::assertSent(fn ($r) => $r->url() === 'https://auth.tradesafe.co.za/oauth/token' && $r['grant_type'] === 'client_credentials' && $r['client_id'] === 'abc');
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api-developer.tradesafe.dev/graphql') && $r->hasHeader('Authorization', 'Bearer oauth-token'));

        cache()->flush();
        $this->actingAs($this->admin)->post("/admin/partners/{$tradesafe->id}/test")->assertSessionHasErrors('partner');
    }
}
