<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\TradeSafeClient;
use App\Modules\Platform\Ai\AiAssistant;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use App\Modules\Platform\Integrations\Admin\IntegrationSetting;
use App\Modules\Platform\Integrations\Admin\Overrides;
use App\Modules\Platform\Integrations\Admin\Tester;
use App\Modules\Platform\Integrations\Contracts\AiDriver;
use App\Modules\Platform\Integrations\Drivers\AnthropicAiDriver;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/** S21.4 Admin → Integrations: save, switch on, test, and take over from .env values. */
class IntegrationsTest extends TestCase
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

    public function test_only_administrators_open_integrations(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->get('/admin/integrations')->assertForbidden();
        $this->actingAs($moderator)->put('/admin/integrations/brevo', ['enabled' => false])->assertForbidden();

        $this->actingAs($this->admin)->get('/admin/integrations')->assertOk()->assertInertia(fn ($page) => $page->component('admin/integrations')
            ->where('cards', fn ($cards) => collect($cards)->pluck('key')->contains('brevo') && collect($cards)->pluck('key')->contains('payfast')));
    }

    public function test_brevo_is_saved_encrypted_masked_and_takes_over_email(): void
    {
        $this->actingAs($this->admin)->put('/admin/integrations/brevo', ['enabled' => true, 'values' => ['api_key' => 'xkeysib-secret-1234', 'sender_name' => 'Grassroots']])
            ->assertSessionHasErrors('values');
        $this->actingAs($this->admin)->put('/admin/integrations/brevo', ['enabled' => true, 'values' => ['api_key' => 'xkeysib-secret-1234', 'sender_name' => 'Grassroots',
            'sender_email' => 'hello@grassroots.test']])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('xkeysib', (string) DB::table('integration_settings')->where('key', 'brevo')->value('credentials'));
        $this->assertStringNotContainsString('xkeysib', (string) DB::table('audit_events')->where('action', 'integration.updated')->value('after'));
        $this->actingAs($this->admin)->get('/admin/integrations')->assertInertia(fn ($page) => $page
            ->where('cards.0.fields.0.value', '••••1234')->where('cards.0.status.text', 'On, not tested'));

        // Saving again with the masked value keeps the stored key.
        $this->actingAs($this->admin)->put('/admin/integrations/brevo', ['enabled' => true, 'values' => ['api_key' => '••••1234', 'sender_name' => 'Grassroots',
            'sender_email' => 'hello@grassroots.test']]);
        $this->assertSame('xkeysib-secret-1234', IntegrationSetting::where('key', 'brevo')->firstOrFail()->value('api_key'));

        Overrides::apply();
        $this->assertSame('brevo', config('mail.default'));
        $this->assertSame('hello@grassroots.test', config('mail.from.address'));
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => '<abc@brevo>'], 201)]);
        Mail::raw('Hello', fn ($m) => $m->to('thandi@example.co.za')->subject('Hi'));
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.brevo.com/v3/smtp/email' && $r->hasHeader('api-key', 'xkeysib-secret-1234')
            && $r['to'][0]['email'] === 'thandi@example.co.za' && $r['sender']['email'] === 'hello@grassroots.test');
    }

    public function test_a_test_reports_success_or_the_reason_and_is_logged(): void
    {
        $this->actingAs($this->admin)->put('/admin/integrations/brevo', ['enabled' => true, 'values' => ['api_key' => 'xkeysib-bad', 'sender_email' => 'hello@grassroots.test']]);
        Http::fake(['api.brevo.com/v3/account' => Http::sequence()->push(['message' => 'Key not found'], 401)->push(['email' => 'x'], 200),
            'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<m1>'], 201)]);
        $this->actingAs($this->admin)->post('/admin/integrations/brevo/test', ['to' => 'me@example.co.za'])
            ->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === false && str_contains($r['message'], 'not valid'));
        $this->actingAs($this->admin)->get('/admin/integrations')->assertInertia(fn ($page) => $page->where('cards.0.status.text', 'Failing'));

        $this->actingAs($this->admin)->post('/admin/integrations/brevo/test', ['to' => 'me@example.co.za'])
            ->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === true && str_contains($r['message'], 'me@example.co.za'));
        $this->assertSame(2, DB::table('integration_tests')->where('key', 'brevo')->count());
    }

    public function test_ai_key_switches_the_driver_and_the_monthly_limit_is_kept(): void
    {
        $this->actingAs($this->admin)->put('/admin/integrations/anthropic', ['enabled' => true, 'values' => ['api_key' => 'sk-ant-test', 'model' => 'claude-sonnet-5-5', 'monthly_cap' => '1']])
            ->assertSessionHasNoErrors();
        Overrides::apply();
        $this->assertSame('anthropic', config('integrations.ai.driver'));
        $this->assertSame('sk-ant-test', config('services.anthropic.key'));

        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'OK']]], 200)]);
        $this->actingAs($this->admin)->post('/admin/integrations/anthropic/test')->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === true && str_contains($r['message'], 'OK'));

        AiInteraction::create(['purpose' => 'test', 'system_prompt' => 's', 'input' => 'i', 'output' => 'o', 'driver' => 'anthropic', 'model' => 'm', 'status' => AiInteraction::DRAFT]);
        $this->expectException(RuntimeException::class);
        (new AiAssistant(new AnthropicAiDriver))->draft('test', 'system', 'input');
        $this->assertInstanceOf(AiDriver::class, app(AiDriver::class));
    }

    public function test_payment_gateways_are_tested_with_their_saved_keys(): void
    {
        $this->actingAs($this->admin)->put('/admin/billing/methods/paystack', ['enabled' => true, 'mode' => 'sandbox', 'label' => PaymentMethod::where('key', 'paystack')->value('label'),
            'credentials' => ['public_key' => 'pk_test_1', 'secret_key' => 'sk_test_1']])->assertSessionHasNoErrors();
        Http::fake(['api.paystack.co/balance' => Http::response(['status' => true], 200)]);
        $this->actingAs($this->admin)->post('/admin/integrations/paystack/test')->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === true);
        Http::assertSent(fn (Request $r): bool => $r->hasHeader('Authorization', 'Bearer sk_test_1'));

        $this->actingAs($this->admin)->post('/admin/integrations/unknown/test')->assertNotFound();
    }

    public function test_failures_are_explained_in_plain_words(): void
    {
        $this->assertStringContainsString('IP allow-list', Tester::explain(403, '{"message":"unrecognised IP"}'));
        $this->assertStringContainsString('unrecognised IP', Tester::explain(403, '{"message":"unrecognised IP"}'));
        $this->assertStringContainsString('Try again later', Tester::explain(503, ''));
    }

    public function test_tradesafe_is_connected_and_tested_from_integrations(): void
    {
        $partner = InvestmentPartner::where('key', 'tradesafe')->firstOrFail();
        $this->assertTrue($partner->offers('payouts'));
        $this->actingAs($this->admin)->get('/admin/integrations')->assertInertia(fn ($page) => $page
            ->where('groups.escrow', 'Escrow and payouts')
            ->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'tradesafe')['kind'] === 'escrow'));

        // Keys first, then switching on; live mode waits for the partner's checks.
        $this->actingAs($this->admin)->put('/admin/integrations/escrow/tradesafe', ['enabled' => true, 'mode' => 'sandbox', 'credentials' => ['client_id' => 'cid']])
            ->assertSessionHasErrors('values');
        $this->actingAs($this->admin)->put('/admin/integrations/escrow/tradesafe', ['enabled' => true, 'mode' => 'sandbox',
            'credentials' => ['client_id' => 'cid', 'client_secret' => 'very-secret-9876', 'agent_token' => 'tok-platform']])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->put('/admin/integrations/escrow/tradesafe', ['enabled' => true, 'mode' => 'live',
            'credentials' => ['client_id' => 'cid', 'client_secret' => '••••9876', 'agent_token' => 'tok-platform']])->assertSessionHasErrors('values');
        $partner->refresh();
        $this->assertSame('very-secret-9876', $partner->credential('client_secret'));
        $this->assertSame('sandbox', $partner->mode);
        $this->assertStringNotContainsString('very-secret', (string) DB::table('audit_events')->where('action', 'partner.updated')->value('after'));
        $this->actingAs($this->admin)->get('/admin/integrations')->assertInertia(fn ($page) => $page
            ->where('cards', fn ($cards) => collect(collect($cards)->firstWhere('key', 'tradesafe')['fields'])->firstWhere('name', 'client_secret')['value'] === '••••9876'));

        Http::fake([TradeSafeClient::AUTH_URL => Http::response(['access_token' => 'oauth']), TradeSafeClient::SANDBOX_URL => Http::response(['data' => ['tokens' => ['data' => [['id' => 'tok-platform']]]]])]);
        $this->actingAs($this->admin)->post('/admin/integrations/tradesafe/test')->assertSessionHas('integrationTest', fn ($r) => $r['ok'] === true
            && str_contains($r['message'], 'sandbox'));
        $this->assertNotNull($partner->fresh()?->test_passed_at);
        $this->assertSame(1, DB::table('integration_tests')->where('key', 'tradesafe')->where('ok', true)->count());

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->put('/admin/integrations/escrow/tradesafe', ['enabled' => false, 'mode' => 'sandbox'])->assertForbidden();
    }
}
