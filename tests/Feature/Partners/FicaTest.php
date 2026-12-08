<?php

namespace Tests\Feature\Partners;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FicaTest extends TestCase
{
    use RefreshDatabase;

    private User $investor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2027-03-03 10:00'));
        $this->investor = User::factory()->create(['name' => 'Thandi Mokoena', 'verified_at' => now()]);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $easy = InvestmentPartner::where('key', 'easyequities')->firstOrFail();
        $easy->update(['enabled' => true]);
        Partners::assign('fica', $easy);
    }

    private function submit(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->investor)->post('/investor/fica', [
            'source_of_funds' => 'salary', 'source_details' => 'Mining engineer at Anglo for 12 years',
            'proof_of_address' => UploadedFile::fake()->create('rates-bill.pdf', 200, 'application/pdf'), 'declaration' => true, ...$overrides,
        ]);
    }

    public function test_an_investor_submits_fica_and_staff_verify_it_with_the_partners_reference(): void
    {
        $unverified = User::factory()->create();
        $unverified->assignRole('investor');
        $this->actingAs($unverified)->post('/investor/fica', ['source_of_funds' => 'salary'])->assertSessionHasErrors('source_of_funds');

        $this->submit(['declaration' => false])->assertSessionHasErrors('declaration');
        $this->submit()->assertSessionHasNoErrors();
        $check = FicaCheck::sole();
        Storage::disk('local')->assertExists($check->proof_of_address_path);
        $this->assertSame('easyequities', $check->partner?->key);
        $this->submit()->assertSessionHasErrors('source_of_funds');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'FICA check to review']);

        $this->actingAs($this->investor)->get("/admin/fica/{$check->id}/proof")->assertForbidden();
        $this->actingAs($this->admin)->get("/admin/fica/{$check->id}/proof")->assertOk();
        $this->assertDatabaseHas('audit_events', ['action' => 'fica.proof_viewed']);

        $moderator = tap(User::factory()->create(), fn (User $u) => $u->assignRole('moderator'));
        $this->actingAs($moderator)->get('/admin/fica')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/fica')->where('checks.0.overdue', false));
        $this->actingAs($moderator)->post("/admin/fica/{$check->id}", ['decision' => 'verified', 'partner_reference' => 'EE-1'])->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/fica/{$check->id}", ['decision' => 'verified'])->assertSessionHasErrors('partner_reference');
        $this->actingAs($this->admin)->post("/admin/fica/{$check->id}", ['decision' => 'verified', 'partner_reference' => 'EE-FICA-77'])->assertSessionHasNoErrors();
        $check->refresh();
        $this->assertTrue($check->isCurrent());
        $this->assertSame('2028-03-03', $check->expires_at?->toDateString());
        $this->assertTrue(FicaCheck::current($this->investor));
        $this->actingAs($this->investor)->get('/investor/fica')->assertInertia(fn (Assert $page) => $page->component('investing/fica')->where('check.current', true)->where('partner', 'EasyEquities'));
    }

    public function test_more_information_lets_the_investor_resubmit_and_overdue_checks_are_flagged(): void
    {
        $this->submit();
        $check = FicaCheck::sole();
        $this->travel(3)->days(); // Saturday 6 March: two working days have passed.
        $this->actingAs($this->admin)->get('/admin/fica')->assertInertia(fn (Assert $page) => $page->where('checks.0.overdue', true));
        $this->actingAs($this->admin)->post("/admin/fica/{$check->id}", ['decision' => 'more_info'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post("/admin/fica/{$check->id}", ['decision' => 'more_info', 'note' => 'The bill is older than 3 months.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->investor->id, 'title' => 'We need more information for FICA']);
        $this->submit()->assertSessionHasNoErrors();
        $this->assertSame(2, FicaCheck::count());
    }

    public function test_without_current_fica_an_investor_cannot_commit_or_pay_while_escrow_is_active(): void
    {
        $founder = User::factory()->create();
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $venture = Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000]);
        PitchLinkAnswer::create(['user_id' => $this->investor->id, 'venture_id' => $venture->id, 'linked' => false, 'answered_at' => now()]);
        SiteSettings::set('deals', ['commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys', 'legal_signoff_on' => '2027-03-01', 'minimum' => 1000]);
        $escrow = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $escrow->update(['enabled' => true, 'payment_instructions' => 'Pay {reference}']);
        Partners::assign('escrow', $escrow);

        $this->actingAs($this->investor)->post(route('investing.workspace.commit', $venture), ['amount' => 50000, 'risks' => true])->assertSessionHasErrors('amount');
        $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $this->investor->id, 'amount' => 50000, 'status' => 'countersigned']);
        $payment = EscrowPayment::create(['commitment_id' => $commitment->id, 'partner_id' => $escrow->id, 'reference' => 'GE-ABCDEFGH', 'amount' => 50000]);
        $this->actingAs($this->investor)->get('/escrow/GE-ABCDEFGH')->assertInertia(fn (Assert $page) => $page->where('payment.ficaNeeded', true));
        $this->actingAs($this->investor)->post('/escrow/GE-ABCDEFGH/pay')->assertSessionHasErrors('payment');

        FicaCheck::create(['user_id' => $this->investor->id, 'status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'x', 'proof_of_address_path' => 'x', 'expires_at' => now()->addDays(20)]);
        $this->actingAs($this->investor)->get('/escrow/GE-ABCDEFGH')->assertInertia(fn (Assert $page) => $page->where('payment.ficaNeeded', false));
        $this->assertSame('awaiting_payment', $payment->fresh()?->status);

        // 30 days before expiry the investor is reminded once; after expiry the check no longer counts.
        $this->artisan('fica:reminders')->assertSuccessful();
        $this->artisan('fica:reminders')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $this->investor->id)->where('title', 'Renew your FICA check')->count());
        $this->travel(21)->days();
        $this->assertFalse(FicaCheck::current($this->investor));
    }
}
