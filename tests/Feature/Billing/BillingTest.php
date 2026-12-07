<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Platform\Billing\Gateways\OzowGateway;
use App\Modules\Platform\Billing\Gateways\PayFastGateway;
use App\Modules\Platform\Billing\Gateways\PeachGateway;
use App\Modules\Platform\Billing\Models\Coupon;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\Payment;
use App\Modules\Platform\Billing\Models\PaymentMethod;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Billing\Models\Subscription;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $investor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->investor = User::factory()->create(['email' => 'thabo@example.co.za']);
        $this->investor->assignRole('investor');
    }

    private function configure(string $key, array $credentials, string $mode = 'sandbox'): void
    {
        $this->actingAs($this->admin)->put(route('platform.admin.billing.methods', $key), [
            'enabled' => true, 'mode' => $mode, 'label' => PaymentMethod::where('key', $key)->value('label'), 'credentials' => $credentials,
        ])->assertSessionHasNoErrors();
    }

    private function bank(): void
    {
        SiteSettings::set('billing', ['legal_name' => 'Grassroots Enterprise (Pty) Ltd', 'invoice_prefix' => 'GE', 'vat_registered' => true, 'vat_number' => '4123456789',
            'vat_rate' => 15, 'prices_include_vat' => true, 'bank_name' => 'FNB', 'account_name' => 'Grassroots Enterprise', 'account_number' => '62000000000', 'branch_code' => '250655']);
    }

    private function buy(string $plan, string $method, array $extra = []): Invoice
    {
        $this->actingAs($this->investor)->post(route('platform.billing.pay', $plan), ['method' => $method] + $extra);

        return Invoice::latest('id')->firstOrFail();
    }

    public function test_admins_configure_methods_with_encrypted_credentials_that_are_never_shown(): void
    {
        $this->actingAs($this->admin)->put(route('platform.admin.billing.methods', 'paystack'), ['enabled' => true, 'mode' => 'live', 'label' => 'Card', 'credentials' => ['public_key' => 'pk_test_1']])
            ->assertSessionHasErrors('method');
        $this->configure('paystack', ['public_key' => 'pk_test_1', 'secret_key' => 'sk_test_supersecret9876']);

        $raw = (string) DB::table('payment_methods')->where('key', 'paystack')->value('credentials');
        $this->assertStringNotContainsString('supersecret', $raw, 'Stored encrypted.');
        $this->actingAs($this->admin)->get('/admin/billing?tab=methods')->assertInertia(fn ($p) => $p->component('admin/billing/index')
            ->where('methods.2.fields.1.value', '••••9876')->where('methods.2.enabled', true));

        // Saving the masked value keeps the stored secret.
        $this->configure('paystack', ['public_key' => 'pk_test_1', 'secret_key' => '••••9876']);
        $this->assertSame('sk_test_supersecret9876', PaymentMethod::where('key', 'paystack')->firstOrFail()->credential('secret_key'));
        $this->assertDatabaseHas('audit_events', ['action' => 'billing.method_updated']);
        $this->actingAs($this->investor)->get('/admin/billing')->assertForbidden();
    }

    public function test_eft_invoice_with_vat_activates_membership_when_an_admin_confirms(): void
    {
        $this->bank();
        $this->configure('eft', []);
        $this->actingAs($this->investor)->get(route('platform.billing.checkout', 'investor_monthly'))
            ->assertInertia(fn ($p) => $p->where('amounts.total', 45000)->where('amounts.vat', 5870)->where('methods.0.key', 'eft'));

        $invoice = $this->buy('investor_monthly', 'eft');
        $this->assertSame(39130, $invoice->subtotal_cents);
        $this->assertSame(5870, $invoice->vat_cents);
        $this->assertTrue($invoice->vat_registered);
        $this->assertMatchesRegularExpression('/^GE-\d{4}-\d{6}$/', (string) $invoice->number);
        $this->actingAs($this->investor)->get(route('platform.billing.invoice', $invoice))->assertInertia(fn ($p) => $p->where('invoice.vatRegistered', true)->where('bank.account_number', '62000000000'));
        $this->actingAs(User::factory()->create())->get(route('platform.billing.invoice', $invoice))->assertForbidden();

        $this->actingAs($this->admin)->post(route('platform.admin.billing.confirm', $invoice), ['bank_reference' => 'FNB 123'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', Subscription::firstOrFail()->status);
        $this->assertSame('member', InvestorProfile::where('user_id', $this->investor->id)->value('plan'));
        $this->assertTrue(UserNotification::where('user_id', $this->investor->id)->where('title', 'like', 'Payment received%')->exists());
    }

    public function test_paystack_webhook_is_verified_idempotent_and_saves_the_card(): void
    {
        $this->configure('paystack', ['public_key' => 'pk_test_1', 'secret_key' => 'sk_test_abc']);
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/xyz']])]);

        $this->actingAs($this->investor)->post(route('platform.billing.pay', 'investor_yearly'), ['method' => 'paystack', 'save_card' => true], ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://checkout.paystack.com/xyz');
        $invoice = Invoice::firstOrFail();

        $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 99, 'status' => 'success', 'reference' => $invoice->reference, 'amount' => $invoice->total_cents,
            'gateway_response' => 'Approved', 'authorization' => ['authorization_code' => 'AUTH_abc', 'reusable' => true]]]);
        $send = fn (string $sig) => $this->call('POST', route('platform.billing.notify', 'paystack'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $sig], $body);

        $send('forged')->assertStatus(400);
        $this->assertSame('open', $invoice->fresh()->status);
        $send(hash_hmac('sha512', (string) $body, 'sk_test_abc'))->assertOk();
        $send(hash_hmac('sha512', (string) $body, 'sk_test_abc'))->assertOk();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(1, Payment::where('status', 'paid')->count(), 'A repeated notification is recorded once.');
        $subscription = Subscription::firstOrFail();
        $this->assertSame('AUTH_abc', $subscription->gateway_token);
        $this->assertNotSame('AUTH_abc', DB::table('subscriptions')->value('gateway_token'), 'Card tokens are encrypted.');
        $this->assertTrue($subscription->current_period_end->isSameDay(now()->addYear()));
    }

    public function test_payfast_form_is_signed_and_the_itn_needs_signature_amount_and_server_check(): void
    {
        $this->configure('payfast', ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => 'jt7NOE43FZPn']);
        $response = $this->actingAs($this->investor)->post(route('platform.billing.pay', 'investor_monthly'), ['method' => 'payfast', 'save_card' => true]);
        $invoice = Invoice::firstOrFail();
        $response->assertInertia(fn ($p) => $p->component('billing/redirect')->where('url', 'https://sandbox.payfast.co.za/eng/process')
            ->where('fields.m_payment_id', $invoice->reference)->where('fields.amount', '450.00')->where('fields.subscription_type', '2')
            ->where('fields.signature', fn ($sig) => strlen($sig) === 32));

        $itn = ['m_payment_id' => $invoice->reference, 'pf_payment_id' => '1089250', 'payment_status' => 'COMPLETE', 'item_name' => 'Investor', 'item_description' => '',
            'amount_gross' => '450.00', 'amount_fee' => '-10.35', 'amount_net' => '439.65', 'custom_str1' => '', 'name_first' => 'Thabo', 'email_address' => 'thabo@example.co.za',
            'merchant_id' => '10000100', 'token' => 'dc0521d3-55fe-269b-fa00-b647310d760f'];
        $itn['signature'] = PayFastGateway::signature($itn, 'jt7NOE43FZPn', skipEmpty: false);

        Http::fake(['sandbox.payfast.co.za/eng/query/validate' => Http::sequence()->push('INVALID')->push('VALID')->push('VALID')]);
        $this->post(route('platform.billing.notify', 'payfast'), $itn)->assertStatus(400);
        $this->post(route('platform.billing.notify', 'payfast'), array_merge($itn, ['signature' => 'forged']))->assertStatus(400);

        // Signed and confirmed, but for less than the invoice: recorded as failed, not paid.
        $short = array_merge($itn, ['amount_gross' => '1.00']);
        unset($short['signature']);
        $short['signature'] = PayFastGateway::signature($short, 'jt7NOE43FZPn', skipEmpty: false);
        $this->post(route('platform.billing.notify', 'payfast'), $short)->assertOk();
        $this->assertSame('open', $invoice->fresh()->status);
        $this->assertSame(1, Payment::where('status', 'failed')->count());

        $this->post(route('platform.billing.notify', 'payfast'), $itn)->assertOk();
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('dc0521d3-55fe-269b-fa00-b647310d760f', Subscription::firstOrFail()->gateway_token);
    }

    public function test_ozow_and_peach_notifications_are_checked_with_their_hashes(): void
    {
        $this->configure('ozow', ['site_code' => 'TSTSTE0001', 'private_key' => 'privkey', 'api_key' => 'apikey']);
        $this->configure('peach', ['entity_id' => '8ac7a4ca68c22c4d0168c2caab2e0025', 'secret_token' => 'peachsecret']);

        $this->actingAs($this->investor)->post(route('platform.billing.pay', 'investor_monthly'), ['method' => 'ozow'])
            ->assertInertia(fn ($p) => $p->component('billing/redirect')->where('url', 'https://pay.ozow.com')->where('fields.IsTest', 'true')->has('fields.HashCheck'));
        $ozowInvoice = Invoice::latest('id')->firstOrFail();
        $notify = ['SiteCode' => 'TSTSTE0001', 'TransactionId' => 'tx-1', 'TransactionReference' => $ozowInvoice->reference, 'Amount' => '450.00', 'Status' => 'Complete',
            'Optional1' => '', 'Optional2' => '', 'Optional3' => '', 'Optional4' => '', 'Optional5' => '', 'CurrencyCode' => 'ZAR', 'IsTest' => 'true', 'StatusMessage' => ''];
        $notify['Hash'] = OzowGateway::hash(array_values($notify), 'privkey');
        $this->post(route('platform.billing.notify', 'ozow'), array_merge($notify, ['Hash' => 'nope']))->assertStatus(400);
        $this->post(route('platform.billing.notify', 'ozow'), $notify)->assertOk();
        $this->assertSame('paid', $ozowInvoice->fresh()->status);

        Http::fake(['testsecure.peachpayments.com/checkout/initiate' => Http::response(['redirectUrl' => 'https://testsecure.peachpayments.com/checkout/abc'])]);
        $this->actingAs($this->investor)->post(route('platform.billing.pay', 'investor_yearly'), ['method' => 'peach'], ['X-Inertia' => 'true'])
            ->assertHeader('X-Inertia-Location', 'https://testsecure.peachpayments.com/checkout/abc');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'checkout/initiate') && $r['signature'] === PeachGateway::signature(array_diff_key($r->data(), ['signature' => 1]), 'peachsecret'));
        $peachInvoice = Invoice::latest('id')->firstOrFail();
        $hook = ['merchantTransactionId' => $peachInvoice->reference, 'amount' => '4500.00', 'result.code' => '000.100.110', 'result.description' => 'Approved', 'id' => 'p-1'];
        $hook['signature'] = PeachGateway::signature($hook, 'peachsecret');
        $this->post(route('platform.billing.notify', 'peach'), $hook)->assertOk();
        $this->assertSame('paid', $peachInvoice->fresh()->status);
    }

    public function test_coupons_discount_and_a_full_discount_needs_no_payment(): void
    {
        $this->configure('eft', []);
        Coupon::create(['code' => 'LAUNCH50', 'percent_off' => 50, 'plan_keys' => ['investor_monthly'], 'max_redemptions' => 1]);
        Coupon::create(['code' => 'FREE', 'percent_off' => 100]);

        $this->actingAs($this->investor)->get(route('platform.billing.checkout', ['plan' => 'investor_yearly', 'coupon' => 'launch50']))->assertInertia(fn ($p) => $p->where('couponError', 'This code is not valid for this plan.'));
        $invoice = $this->buy('investor_monthly', 'eft', ['coupon' => 'launch50']);
        $this->assertSame(22500, $invoice->total_cents);
        $this->actingAs($this->admin)->post(route('platform.admin.billing.confirm', $invoice), ['bank_reference' => 'x']);
        $this->assertSame(1, Coupon::where('code', 'LAUNCH50')->value('redemptions'));

        $free = $this->buy('investor_yearly', 'eft', ['coupon' => 'FREE']);
        $this->assertSame('paid', $free->fresh()->status);
    }

    public function test_saved_cards_renew_automatically_and_unpaid_renewals_retry_then_expire(): void
    {
        $this->configure('paystack', ['public_key' => 'pk', 'secret_key' => 'sk_test_x']);
        $this->configure('eft', []);
        $plan = Plan::where('key', 'investor_monthly')->firstOrFail();

        $card = Subscription::create(['user_id' => $this->investor->id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_method' => 'paystack', 'gateway_token' => 'AUTH_1',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth()]);
        $other = User::factory()->create();
        $other->assignRole('investor');
        InvestorProfile::create(['user_id' => $other->id, 'plan' => 'member']);
        $eft = Subscription::create(['user_id' => $other->id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_method' => 'eft',
            'current_period_start' => now(), 'current_period_end' => now()->addMonth()]);

        $this->travelTo(now()->addMonth()->subDays(7));
        $this->artisan('billing:renewals')->assertSuccessful();
        $this->assertSame(2, Invoice::where('kind', 'renewal')->count());
        $this->assertTrue(UserNotification::where('user_id', $other->id)->where('title', 'like', 'Renewal due%')->exists());

        Http::fake(['api.paystack.co/transaction/charge_authorization' => Http::response(['status' => true, 'data' => ['status' => 'success', 'amount' => 45000, 'id' => 5]])]);
        $this->travel(7)->days();
        $this->artisan('billing:renewals')->assertSuccessful();
        $this->assertSame('paid', $card->invoices()->where('kind', 'renewal')->value('status'));
        $this->assertTrue($card->fresh()->current_period_end->isAfter(now()->addWeeks(3)));
        $this->assertSame('past_due', $eft->fresh()->status);

        foreach ([1, 3, 5] as $day) {
            $this->travelTo($eft->current_period_end->copy()->addDays($day)->addHour());
            $this->artisan('billing:renewals')->assertSuccessful();
        }
        $this->assertSame('expired', $eft->fresh()->status);
        $this->assertSame('free', InvestorProfile::where('user_id', $other->id)->value('plan'));
        $this->assertTrue(UserNotification::where('user_id', $other->id)->where('title', 'like', '%has ended')->exists());
    }

    public function test_cancel_keeps_access_to_the_end_and_failed_payments_alert_admins(): void
    {
        $this->configure('paystack', ['public_key' => 'pk', 'secret_key' => 'sk_test_x']);
        $plan = Plan::where('key', 'investor_monthly')->firstOrFail();
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member']);
        $s = Subscription::create(['user_id' => $this->investor->id, 'plan_id' => $plan->id, 'status' => 'active', 'payment_method' => 'paystack',
            'current_period_start' => now(), 'current_period_end' => now()->addDays(10)]);

        $this->actingAs($this->investor)->post(route('platform.billing.cancel', $s))->assertSessionHas('status', 'subscription-cancelled');
        $this->assertTrue($s->fresh()->cancel_at_period_end);
        $this->assertSame('member', InvestorProfile::where('user_id', $this->investor->id)->value('plan'), 'Access continues to the end of the period.');
        $this->travel(11)->days();
        $this->artisan('billing:renewals');
        $this->assertSame('cancelled', $s->fresh()->status);
        $this->assertSame('free', InvestorProfile::where('user_id', $this->investor->id)->value('plan'));

        // A declined payment is recorded and administrators are alerted.
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/a']])]);
        $invoice = $this->buy('investor_monthly', 'paystack');
        $body = json_encode(['event' => 'charge.failed', 'data' => ['status' => 'failed', 'reference' => $invoice->reference, 'amount' => $invoice->total_cents, 'gateway_response' => 'Insufficient funds']]);
        $this->call('POST', route('platform.billing.notify', 'paystack'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', (string) $body, 'sk_test_x')], $body)->assertOk();
        $this->assertSame('open', $invoice->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'Payment failed%')->exists());
        $this->actingAs($this->admin)->get('/admin/billing')->assertInertia(fn ($p) => $p->where('failed.0.message', 'Insufficient funds'));
    }

    public function test_organisation_licence_payment_activates_the_licence(): void
    {
        $this->configure('eft', []);
        $orgAdmin = User::factory()->create();
        $organisation = Organisation::create(['name' => 'Hub', 'slug' => 'hub', 'type' => 'incubator', 'registration_number' => '2019/123456/07', 'licence' => 'growth', 'licence_status' => 'pending_payment']);
        $organisation->members()->attach($orgAdmin->id, ['role' => 'admin']);

        $this->actingAs($this->investor)->get(route('platform.billing.checkout', ['plan' => 'organisation_growth', 'organisation' => 'hub']))->assertForbidden();
        $this->actingAs($orgAdmin)->post(route('platform.billing.pay', 'organisation_growth'), ['method' => 'eft', 'organisation' => 'hub']);
        $invoice = Invoice::firstOrFail();
        $this->assertSame(6000000, $invoice->total_cents);
        $this->actingAs($this->admin)->post(route('platform.admin.billing.confirm', $invoice), ['bank_reference' => 'x']);
        $this->assertSame('active', $organisation->fresh()->licence_status);
        $this->assertSame('growth', $organisation->fresh()->licence);
    }
}
