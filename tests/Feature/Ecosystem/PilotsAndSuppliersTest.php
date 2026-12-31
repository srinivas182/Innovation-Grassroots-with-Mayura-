<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Pilot;
use App\Modules\Ecosystem\Models\PilotBrief;
use App\Modules\Ecosystem\Models\SupplierDocument;
use App\Modules\Ecosystem\Support\SupplierReadiness;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PilotsAndSuppliersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $founder;

    private Organisation $organisation;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->admin = User::factory()->create(['name' => 'Thandeka Admin', 'mobile' => '+27823330000', 'mobile_verified_at' => now()]);
        $this->admin->assignRole('corporate_admin');
        $this->organisation = Organisation::create(['name' => 'Eskom Distribution', 'slug' => 'eskom-dx', 'type' => 'corporate', 'verified_at' => now()]);
        $this->organisation->members()->attach($this->admin->id, ['role' => 'admin']);

        $this->founder = User::factory()->create(['name' => 'Ayanda Founder', 'mobile' => '+27824440000', 'mobile_verified_at' => now()]);
        $this->founder->assignRole('founder');
        $this->actingAs($this->founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Lima Water', 'stage' => 'pilot', 'cipc_number' => '2021/123456/07']);
        $this->venture = Venture::firstOrFail();
        $this->venture->update(['sector' => 'water_sanitation', 'province' => 'limpopo']);
    }

    private function brief(): PilotBrief
    {
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.briefs.store', $this->organisation), [
            'title' => 'Smart water meters in Giyani', 'problem' => str_repeat('Households lose water through leaks nobody sees. ', 2),
            'success' => 'Leaks found within a day in 200 homes.', 'budget' => 250000, 'duration_weeks' => 12,
            'closes_at' => now()->addDays(20)->toDateString(), 'publish' => true,
        ])->assertSessionHasNoErrors();

        return PilotBrief::firstOrFail();
    }

    public function test_a_pilot_runs_from_brief_to_signed_off_results_on_the_listing(): void
    {
        $brief = $this->brief();
        $this->actingAs($this->founder)->get('/pilots')->assertInertia(fn ($p) => $p->component('pilots/index')->where('briefs.0.title', 'Smart water meters in Giyani'));

        $proposal = str_repeat('We fit 200 meters in four weeks and report leaks daily. ', 2);
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.apply', $brief), ['venture_id' => $this->venture->id, 'proposal' => 'Too short'])->assertSessionHasErrors('proposal');
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.apply', $brief), ['venture_id' => $this->venture->id, 'proposal' => $proposal])->assertSessionHasNoErrors();
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.apply', $brief), ['venture_id' => $this->venture->id, 'proposal' => $proposal])->assertSessionHasErrors('venture_id');
        $this->assertTrue(UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'New pilot application%')->exists());

        $pilot = Pilot::firstOrFail();
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.decide', $pilot), ['decision' => 'select'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('ecosystem.pilots.brief', $brief))->assertInertia(fn ($p) => $p->where('isAdmin', true)->has('applications', 1));
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.decide', $pilot), ['decision' => 'select'])->assertSessionHasNoErrors();
        $this->assertSame('running', $pilot->fresh()?->status);

        $this->actingAs($this->admin)->post(route('ecosystem.pilots.milestones.store', $pilot), ['title' => '200 meters fitted', 'due_on' => now()->addWeeks(4)->toDateString(), 'payment' => 120000]);
        $milestone = $pilot->milestones()->firstOrFail();
        $this->assertSame(120000, $milestone->payment);
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.milestones.sign-off', [$pilot, $milestone]))->assertForbidden(); // no evidence yet

        // S22.2 No evidence or sign-off before both sides sign the pilot agreement.
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.milestones.evidence', [$pilot, $milestone]), ['evidence' => str_repeat('Fitted meters. ', 3)])
            ->assertSessionHasErrors('evidence');
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.agreement', $pilot))->assertForbidden();
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.agreement', $pilot))->assertRedirect();
        $document = LegalDocument::findOrFail($pilot->fresh()?->agreement_document_id);
        $this->assertStringContainsString('Eskom Distribution', $document->body);
        $this->assertStringContainsString('200 meters fitted', $document->body);
        $this->assertStringContainsString('R120 000', $document->body);
        $this->assertSame(['organisation', 'venture'], array_column($document->parties, 'role'));
        // Milestones are fixed while an agreement exists; withdrawing a draft unlocks them.
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.milestones.store', $pilot), ['title' => 'Extra'])->assertSessionHasErrors('title');
        $this->actingAs($this->admin)->delete(route('ecosystem.pilots.agreement.withdraw', $pilot))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $document->fresh()?->status);
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.agreement', $pilot));
        $document = LegalDocument::findOrFail($pilot->fresh()?->agreement_document_id);
        $this->sign($this->admin, $document);
        $this->actingAs($this->admin)->get(route('ecosystem.pilots.show', $pilot))->assertInertia(fn ($p) => $p->where('pilot.agreement.status', 'awaiting_signatures')->where('pilot.agreement.signed', 1));
        $this->sign($this->founder, $document);
        $this->assertSame('signed', $document->fresh()?->status);
        $this->actingAs($this->admin)->delete(route('ecosystem.pilots.agreement.withdraw', $pilot))->assertSessionHasErrors('agreement');
        $this->actingAs($this->founder)->get(route('ventures.data-room', $this->venture))->assertInertia(fn ($p) => $p->where('agreements.0.title', 'Pilot agreement'));
        $this->actingAs($this->founder)->post(route('ecosystem.pilots.milestones.evidence', [$pilot, $milestone]), [
            'evidence' => '212 meters fitted by 3 March; photos and the install log attached.', 'file' => UploadedFile::fake()->create('log.pdf', 5, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        // The organisation can open the evidence; an unrelated user cannot.
        $link = $this->actingAs($this->admin)->get(route('ecosystem.pilots.show', $pilot))->viewData('page')['props']['milestones'][0]['file']['url'];
        $this->actingAs($this->admin)->get($link)->assertOk();
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get($link)->assertForbidden();
        $this->actingAs($stranger)->get(route('ecosystem.pilots.show', $pilot))->assertForbidden();

        $result = ['outcome' => 'succeeded', 'summary' => 'Leaks found within hours in 212 homes; water loss down by a third.', 'rating' => 5,
            'measures' => [['label' => 'Homes connected', 'value' => '212'], ['label' => 'Water loss', 'value' => '-34%']], 'comment' => 'Reliable team.'];
        $pilot->milestones()->create(['title' => 'Report', 'position' => 2]);
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.complete', $pilot), $result)->assertSessionHasErrors('outcome');
        $pilot->milestones()->where('title', 'Report')->delete();
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.milestones.sign-off', [$pilot, $milestone]), ['note' => 'Checked on site.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.pilots.complete', $pilot), $result)->assertSessionHasNoErrors();
        // S22.5 Each founder gets a verifiable pilot completion certificate from the organisation.
        $this->assertDatabaseHas('achievements', ['user_id' => $this->founder->id, 'type' => 'pilot_completion', 'issuer' => 'Eskom Distribution', 'subject_name' => 'Lima Water']);

        // Pilot results show on the venture listing: founders' preview and the investor pitch detail.
        $this->actingAs($this->founder)->get(route('ventures.preview', $this->venture))->assertInertia(fn ($p) => $p
            ->where('listing.pilots.0.organisation', 'Eskom Distribution')->where('listing.pilots.0.rating', 5)->where('listing.pilots.0.measures.1.value', '-34%'));

        $this->venture->update(['status' => 'live', 'listed_at' => now()]);
        Pitch::updateOrCreate(['venture_id' => $this->venture->id], ['status' => 'listed']);
        $investor = User::factory()->create(['verified_at' => now()]);
        $investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $investor->id, 'plan' => 'member', 'onboarded_at' => now()]);
        PitchLinkAnswer::create(['user_id' => $investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($investor)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->where('listing.pilots.0.outcome', 'succeeded'));
    }

    private function sign(User $person, LegalDocument $document): void
    {
        $this->travel(2)->minutes();
        $this->actingAs($person)->post(route('investing.sign-code'), ['channel' => 'sms'])->assertSessionHasNoErrors();
        $sent = app(FakeMessaging::class)->sentTo((string) $person->mobile);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);
        $this->actingAs($person)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();
    }

    private function upload(string $kind, array $extra = []): void
    {
        $meta = SupplierDocument::KINDS[$kind];
        $this->actingAs($this->founder)->post(route('ecosystem.supplier.store', [$this->venture, $kind]), $extra + [
            'file' => UploadedFile::fake()->create($kind.'.pdf', 5, 'application/pdf'),
            'reference' => $meta['reference'] !== null ? 'REF-'.$kind : null,
            'expires_on' => $meta['expires'] ? now()->addMonths(6)->toDateString() : null,
        ])->assertSessionHasNoErrors();
    }

    public function test_supplier_pack_badge_expiry_reminders_and_search(): void
    {
        $this->actingAs($this->founder)->post(route('ecosystem.supplier.store', [$this->venture, 'tax_pin']), [
            'file' => UploadedFile::fake()->create('pin.pdf', 5, 'application/pdf'), 'reference' => 'ABC123',
        ])->assertSessionHasErrors('expires_on');
        $this->actingAs($this->founder)->post(route('ecosystem.supplier.store', [$this->venture, 'bbbee']), [
            'file' => UploadedFile::fake()->create('b.pdf', 5, 'application/pdf'), 'expires_on' => now()->addYear()->toDateString(),
        ])->assertSessionHasErrors('bbbee_level');

        foreach (['cipc', 'tax_pin', 'csd', 'bank_letter', 'coida'] as $kind) {
            $this->upload($kind);
        }
        $this->assertFalse(SupplierReadiness::isReady($this->venture));
        $this->upload('bbbee', ['bbbee_level' => 2, 'expires_on' => now()->addDays(25)->toDateString()]);
        $this->assertTrue(SupplierReadiness::isReady($this->venture));
        $this->actingAs($this->founder)->get(route('ecosystem.supplier.show', $this->venture))->assertInertia(fn ($p) => $p->component('ventures/supplier')
            ->where('readiness.ready', true)->where('readiness.expiringSoon.0.label', 'B-BBEE certificate or sworn affidavit'));
        $this->actingAs($this->founder)->get(route('ventures.preview', $this->venture))->assertInertia(fn ($p) => $p->where('listing.supplierReady', true));

        // Organisations search; supplier files stay with the founders and staff.
        $search = fn (string $query) => $this->actingAs($this->admin)->get('/organisations/eskom-dx/suppliers'.$query);
        $search('?ready=1&bbbee=2&province=limpopo')->assertInertia(fn ($p) => $p->has('suppliers.data', 1)->where('suppliers.data.0.csd', 'REF-csd')->where('suppliers.data.0.bbbeeLevel', 2));
        $search('?bbbee=1')->assertInertia(fn ($p) => $p->has('suppliers.data', 0));
        $this->actingAs($this->founder)->get('/organisations/eskom-dx/suppliers')->assertForbidden();
        $file = SupplierDocument::where('kind', 'csd')->firstOrFail()->document;
        $this->assertNotNull($file);
        $this->actingAs($this->admin)->get(app(DocumentStorage::class)->temporaryLink($file))->assertForbidden();
        $this->actingAs($this->founder)->get(app(DocumentStorage::class)->temporaryLink($file))->assertOk();

        // Reminders at 30 and 7 days, once each.
        $this->artisan('suppliers:expiry-reminders')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $this->founder->id)->where('title', 'like', 'B-BBEE%expires%')->count());
        $this->artisan('suppliers:expiry-reminders');
        $this->assertSame(1, UserNotification::where('user_id', $this->founder->id)->where('title', 'like', 'B-BBEE%expires%')->count());
        $this->travel(19)->days();
        $this->artisan('suppliers:expiry-reminders');
        $this->assertSame(2, UserNotification::where('user_id', $this->founder->id)->where('title', 'like', 'B-BBEE%expires%')->count());

        // The badge disappears the day after the document expires.
        $this->travel(7)->days();
        $this->assertFalse(SupplierReadiness::isReady($this->venture));
        $search('?ready=1')->assertInertia(fn ($p) => $p->has('suppliers.data', 0));
        $this->actingAs($this->founder)->get(route('ecosystem.supplier.show', $this->venture))->assertInertia(fn ($p) => $p->where('readiness.ready', false)->where('readiness.items.2.state', 'expired'));

        // A new certificate restores it and resets the reminders.
        $this->upload('bbbee', ['bbbee_level' => 2, 'expires_on' => now()->addYear()->toDateString()]);
        $this->assertTrue(SupplierReadiness::isReady($this->venture));
        $this->assertNull(SupplierDocument::where('kind', 'bbbee')->value('reminded_7_at'));
    }
}
