<?php

namespace Tests\Feature\Partners;

use App\Models\User;
use App\Modules\Identity\Support\TwoStep;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Listeners\UpdateCommitmentOnSigning;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\PartnerApplication;
use App\Modules\Investing\Partners\PartnerReport;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Legal\Events\LegalDocumentSigned;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** S22.3 Licensed partners apply, staff check them, a second administrator approves, and partner staff use the portal. */
class PartnerOnboardingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('local');
        $this->admin = User::factory()->create(['name' => 'First Admin']);
        $this->admin->assignRole('admin');
        $this->second = User::factory()->create(['name' => 'Second Admin']);
        $this->second->assignRole('admin');
    }

    private function apply(): PartnerApplication
    {
        $this->post('/partners/apply', ['company_name' => 'SafeHold Escrow (Pty) Ltd', 'registration_number' => '2019/123456/07', 'roles' => ['escrow']])
            ->assertSessionHasErrors(['contact_name', 'contact_email', 'consent']);
        $this->post('/partners/apply', [
            'company_name' => 'SafeHold Escrow (Pty) Ltd', 'registration_number' => '2019/123456/07', 'regulator' => 'SARB (PASA)', 'licence_number' => 'TPPP-0042',
            'roles' => ['escrow'], 'integration' => 'manual', 'fees' => '1% with a R250 minimum', 'contact_name' => 'Nandi Khumalo',
            'contact_email' => 'nandi@safehold.co.za', 'consent' => true,
        ])->assertRedirect('/partners/apply')->assertSessionHas('status', 'partner-application-sent');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'New partner application: SafeHold Escrow (Pty) Ltd']);

        return PartnerApplication::sole();
    }

    public function test_checks_contract_and_a_second_approval_add_the_partner(): void
    {
        $this->get('/partners/apply')->assertOk();
        $application = $this->apply();
        $contact = User::factory()->create(['email' => 'nandi@safehold.co.za']);

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->get('/admin/partner-applications/'.$application->id)->assertOk();
        $this->actingAs($moderator)->put("/admin/partner-applications/{$application->id}/checks/licence", ['passed' => true, 'note' => 'x'])->assertForbidden();

        $this->actingAs($this->admin)->put("/admin/partner-applications/{$application->id}/checks/licence", ['passed' => true])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/submit")->assertSessionHasErrors('application');
        foreach (['licence', 'company', 'contract', 'test', 'data_protection'] as $key) {
            $this->actingAs($this->admin)->put("/admin/partner-applications/{$application->id}/checks/{$key}", ['passed' => true, 'note' => 'Checked '.$key])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/submit")->assertSessionHasErrors('application'); // contract not uploaded
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/contract", [
            'file' => UploadedFile::fake()->create('contract.pdf', 20, 'application/pdf'), 'signed_on' => now()->subDay()->toDateString(), 'expires_on' => now()->addYear()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/submit")->assertSessionHasNoErrors();
        $this->assertSame('awaiting_approval', $application->fresh()?->status);

        // The person who checked it cannot approve it.
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('application');
        $this->actingAs($this->second)->get('/admin/partner-applications/'.$application->id)->assertInertia(fn ($p) => $p->where('canApprove', true));
        $this->actingAs($this->second)->post("/admin/partner-applications/{$application->id}/decision", ['decision' => 'approve'])->assertRedirect(route('investing.admin.partners'));

        $partner = InvestmentPartner::where('name', 'SafeHold Escrow (Pty) Ltd')->sole();
        $this->assertFalse($partner->enabled);
        $this->assertSame(['escrow'], $partner->roles);
        $this->assertSame([], $partner->missingChecks());
        $this->assertTrue($partner->users()->where('users.id', $contact->id)->exists());
        $this->assertTrue(TwoStep::isRequiredFor($contact));
        $this->assertSame($partner->id, $application->fresh()?->investment_partner_id);
    }

    public function test_reject_needs_a_reason_and_admins_manage_portal_users(): void
    {
        $application = $this->apply();
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/decision", ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post("/admin/partner-applications/{$application->id}/decision", ['decision' => 'reject', 'note' => 'Licence not on the register.'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $application->fresh()?->status);

        $partner = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/partners/{$partner->id}/users", ['email' => 'nobody@example.com'])->assertSessionHasErrors('email');
        $person = User::factory()->create();
        $this->actingAs($this->admin)->post("/admin/partners/{$partner->id}/users", ['email' => $person->email])->assertSessionHasNoErrors();
        $this->actingAs($person)->get('/partner')->assertOk()->assertInertia(fn ($p) => $p->component('partner/portal')->where('partner.name', $partner->name));
        $this->actingAs($this->admin)->delete("/admin/partners/{$partner->id}/users/{$person->id}")->assertSessionHasNoErrors();
        $this->actingAs($person)->get('/partner')->assertForbidden();
    }

    public function test_partner_reports_a_payment_staff_verify_it_and_expired_contracts_stop_new_payments(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $venture = Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        $investor = User::factory()->create(['mobile' => '+27822220000', 'verified_at' => now()]);
        $investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        FicaCheck::create(['user_id' => $investor->id, 'status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'Engineer', 'proof_of_address_path' => 'x', 'expires_at' => now()->addYear()]);
        $partner = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $partner->fill(['enabled' => true, 'contract_expires_on' => now()->addMonths(6)])->save();
        Partners::assign('escrow', $partner);
        $staff = User::factory()->create();
        $partner->users()->attach($staff->id);

        $commit = function () use ($venture, $investor, $founder): EscrowPayment {
            $document = LegalDocument::create(['legal_template_version_id' => LegalTemplate::currentFor('commitment_letter')->id, 'venture_id' => $venture->id, 'title' => 'Commitment letter', 'body' => 'x', 'body_hash' => 'x', 'parties' => [], 'status' => 'signed']);
            $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $investor->id, 'amount' => 50000, 'status' => 'signed', 'legal_document_id' => $document->id]);
            (new UpdateCommitmentOnSigning)->handle(new LegalDocumentSigned($document, $founder, true));

            return EscrowPayment::where('commitment_id', $commitment->id)->sole();
        };
        $payment = $commit();
        $this->assertSame('awaiting_payment', $payment->status);

        $this->actingAs($staff)->get('/partner')->assertInertia(fn ($p) => $p->has('payments', 1)->where('payments.0.reference', $payment->reference));
        $this->actingAs($staff)->post('/partner/reports', ['subject_type' => 'escrow_payment', 'subject_id' => $payment->id, 'kind' => 'received'])->assertSessionHasErrors('reference');
        $this->actingAs($staff)->post('/partner/reports', ['subject_type' => 'escrow_payment', 'subject_id' => $payment->id, 'kind' => 'received', 'reference' => 'SH-7781'])->assertSessionHasNoErrors();
        // Nothing changes until staff verify.
        $this->assertSame('awaiting_payment', $payment->fresh()?->status);
        $this->actingAs($this->admin)->get('/admin/escrow')->assertInertia(fn ($p) => $p->where('payments.0.partnerReport.reference', 'SH-7781'));
        $this->actingAs($this->admin)->post(route('investing.admin.escrow.act', $payment), ['action' => 'received', 'note' => 'SH-7781 seen in their portal'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', PartnerReport::sole()->status);

        // Another partner's staff cannot report on this payment.
        $other = InvestmentPartner::where('key', '!=', 'escrow_com')->where('driver', 'manual')->firstOrFail();
        $outsider = User::factory()->create();
        $other->users()->attach($outsider->id);
        $this->actingAs($outsider)->post('/partner/reports', ['subject_type' => 'escrow_payment', 'subject_id' => $payment->id, 'kind' => 'released', 'reference' => 'X'])->assertNotFound();

        // An expired contract stops new payments and staff are told why.
        $partner->update(['contract_expires_on' => now()->subDay()]);
        $this->assertContains('Contract renewed (it expired on '.now()->subDay()->toFormattedDateString().')', $partner->fresh()?->missingChecks() ?? []);
        $next = $commit();
        $this->assertSame('setup_failed', $next->status);
        $this->assertStringContainsString('expired', (string) $next->note);
        $this->artisan('partners:contract-reminders')->assertSuccessful();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'Contract expired: '.$partner->name]);
    }
}
