<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\DocumentView;
use App\Modules\Ventures\Models\NdaAcceptance;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PitchFeedTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $investor;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->founder = User::factory()->create();
        $this->founder->assignRole('founder');
        $this->actingAs($this->founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Lima Water', 'stage' => 'pilot', 'cipc_number' => '2021/123456/07']);
        $this->venture = Venture::firstOrFail();
        $this->venture->update(['status' => 'live', 'sector' => 'water_sanitation', 'province' => 'limpopo', 'listed_at' => now(), 'tagline' => 'Clean water for villages']);
        $pitch = Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 800000,
            'problem' => 'Villages walk far for water.', 'mentor_approved_at' => now(), 'mentor_note' => 'A careful team.']);
        VentureReview::create(['venture_id' => $this->venture->id, 'pitch_id' => $pitch->id, 'round' => 1, 'status' => 'approved', 'risk_grade' => 'B',
            'thesis' => 'Strong pilot results.', 'submitted_at' => now(), 'due_at' => now(), 'decided_at' => now()]);

        // A fixed name: a random one with an apostrophe is changed in download filenames, which made this test flaky.
        $this->investor = User::factory()->create(['name' => 'Thandi Mokoena', 'verified_at' => now(), 'mobile' => '+27821234567', 'preferred_channel' => 'whatsapp']);
        $this->investor->assignRole('investor');
        InvestorProfile::create(['user_id' => $this->investor->id, 'plan' => 'member', 'onboarded_at' => now(), 'sectors' => ['water_sanitation'], 'provinces' => ['limpopo']]);
    }

    private function listOther(string $name, string $status = 'listed', string $ventureStatus = 'live'): Venture
    {
        $v = Venture::create(['created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => $name, 'slug' => str($name)->slug()->toString(),
            'stage' => 'idea', 'status' => $ventureStatus, 'sector' => 'retail', 'province' => 'gauteng', 'listed_at' => now()->subDay()]);
        Pitch::create(['venture_id' => $v->id, 'status' => $status, 'deal_type' => 'revenue_share', 'amount' => 6000000]);

        return $v;
    }

    public function test_feed_lists_only_checked_ventures_with_filters_and_a_watchlist(): void
    {
        $this->listOther('Spaza Stock');
        $this->listOther('Not Yet', 'ready', 'draft');

        $this->actingAs($this->investor)->get('/investor/pitches')->assertInertia(fn ($p) => $p->component('investing/feed')
            ->has('pitches.data', 2)->where('pitches.data.0.name', 'Lima Water')->where('pitches.data.0.grade', 'B')
            ->where('pitches.data.0.mentorApproved', true)->where('pitches.data.0.match', ['met' => 2, 'of' => 2]));
        $this->actingAs($this->investor)->get('/investor/pitches?raise=over_5m')->assertInertia(fn ($p) => $p->has('pitches.data', 1)->where('pitches.data.0.name', 'Spaza Stock'));
        $this->actingAs($this->investor)->get('/investor/pitches?province=limpopo&deal_type=equity')->assertInertia(fn ($p) => $p->has('pitches.data', 1));

        $this->actingAs($this->investor)->post(route('investing.pitches.watch', $this->venture));
        $this->actingAs($this->investor)->get('/investor/pitches?watching=1')->assertInertia(fn ($p) => $p->has('pitches.data', 1)->where('pitches.data.0.watching', true));
        $this->actingAs($this->investor)->get('/investor')->assertInertia(fn ($p) => $p->component('investing/dashboard')
            ->where('counts.listed', 2)->where('counts.watching', 1)->has('matches', 1)->has('watchlist', 1));

        // Unverified investors see the dashboard with the reason, not the feed.
        $this->investor->forceFill(['verified_at' => null])->save();
        $this->actingAs($this->investor)->get('/investor/pitches')->assertRedirect(route('investing.dashboard'));
        $this->actingAs($this->investor)->get('/investor')->assertInertia(fn ($p) => $p->where('verified', false)->where('locked', 'Your identity check must be approved first.'));
    }

    public function test_investors_say_whether_they_are_linked_before_seeing_a_pitch(): void
    {
        $this->actingAs($this->investor)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->component('investing/declare'));
        $this->actingAs($this->investor)->post(route('investing.pitches.link', $this->venture), ['linked' => true])->assertSessionHasErrors('relationship');
        $this->actingAs($this->investor)->post(route('investing.pitches.link', $this->venture), ['linked' => true, 'relationship' => 'family', 'details' => 'My cousin is a founder.'])
            ->assertRedirect(route('investing.pitches.show', $this->venture));

        $this->assertTrue(PitchLinkAnswer::firstOrFail()->linked);
        $this->assertSame('family', ConflictDeclaration::firstOrFail()->relationship);
        $this->actingAs($this->investor)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->component('investing/pitch')
            ->where('listing.mentorship.approvalNote', 'A careful team.')->where('listing.review.thesis', 'Strong pilot results.')
            ->where('conflicts.0', 'You declared a conflict: Family member or partner.'));

        $draft = $this->listOther('Draft Co', 'ready', 'draft');
        $this->actingAs($this->investor)->get(route('investing.pitches.show', $draft))->assertNotFound();
    }

    public function test_nda_needs_a_one_time_code_and_downloads_are_stamped_and_logged(): void
    {
        $this->venture->update(['nda_required' => true, 'nda_text' => 'Keep it all confidential for two years.']);
        $folder = $this->venture->folders()->firstOrFail();
        $this->actingAs($this->founder)->post(route('ventures.documents.store', $this->venture), ['file' => UploadedFile::fake()->createWithContent('Deck.pdf', $this->pdf()), 'folder_id' => $folder->id]);
        $this->actingAs($this->founder)->post(route('ventures.documents.store', $this->venture), ['file' => UploadedFile::fake()->image('Site.png', 600, 300), 'folder_id' => $folder->id]);
        $this->actingAs($this->founder)->post(route('ventures.documents.store', $this->venture), ['file' => UploadedFile::fake()->create('Model.xlsx', 5), 'folder_id' => $folder->id]);
        PitchLinkAnswer::create(['user_id' => $this->investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);

        $back = '/investor/pitches/'.$this->venture->slug.'/data-room';
        $this->actingAs($this->investor)->get($back)->assertRedirect(route('ventures.nda.show', ['venture' => $this->venture, 'back' => $back]));
        $this->actingAs($this->investor)->post(route('ventures.nda.accept', $this->venture), ['agree' => true])->assertSessionHasErrors('code');

        $this->actingAs($this->investor)->post(route('ventures.nda.code', $this->venture), ['channel' => 'whatsapp'])->assertSessionHasNoErrors();
        /** @var FakeMessaging $fake */
        $fake = app(FakeMessaging::class);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($fake->sent)) ?: '', $m);
        $this->actingAs($this->investor)->post(route('ventures.nda.accept', $this->venture), ['agree' => true, 'code' => $m[0] === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->actingAs($this->investor)->post(route('ventures.nda.accept', $this->venture), ['agree' => true, 'code' => $m[0], 'back' => $back])->assertRedirect($back);

        $nda = NdaAcceptance::firstOrFail();
        $this->assertSame('Keep it all confidential for two years.', $nda->nda_text);
        $this->assertSame('whatsapp', $nda->code_channel);
        $this->assertNotNull($nda->ip_address);

        $docs = $this->actingAs($this->investor)->get($back)->assertInertia(fn ($p) => $p->component('investing/data-room')->has('folders.0.documents', 3))
            ->viewData('page')['props']['folders'][0]['documents'];
        $byName = collect($docs)->keyBy('name');

        $pdf = $this->actingAs($this->investor)->get($byName['Deck.pdf']['url'])->assertOk();
        $this->assertStringContainsString('Deck - for', (string) $pdf->headers->get('content-disposition'));
        $this->assertStringContainsString($this->investor->email, $this->pdfText($pdf->streamedContent()));

        $png = $this->actingAs($this->investor)->get($byName['Site.png']['url'])->assertOk()->streamedContent();
        $this->assertNotSame(Storage::disk('documents')->get(Document::where('original_name', 'Site.png')->value('path')), $png);
        $this->assertNotFalse(imagecreatefromstring($png));

        $xlsx = $this->actingAs($this->investor)->get($byName['Model.xlsx']['url'])->assertOk();
        $this->assertStringContainsString('Model - for '.$this->investor->name, (string) $xlsx->headers->get('content-disposition'));

        $views = DocumentView::orderBy('id')->get();
        $this->assertSame([true, true, false], $views->pluck('watermarked')->all());
        $this->assertTrue($views->every(fn (DocumentView $v): bool => str_contains((string) $v->file_name, ' - for ')));

        // Founders get their own files unchanged and unlogged.
        $this->actingAs($this->founder)->get(app(DocumentStorage::class)->temporaryLink(Document::where('original_name', 'Deck.pdf')->firstOrFail()))
            ->assertOk()->assertHeader('content-disposition', 'attachment; filename=Deck.pdf');
        $this->assertSame(3, DocumentView::count());
    }

    public function test_ai_summary_is_for_the_member_who_asks_and_labelled(): void
    {
        PitchLinkAnswer::create(['user_id' => $this->investor->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($this->investor)->post(route('investing.pitches.summary', $this->venture))->assertSessionHasNoErrors();
        $interaction = AiInteraction::where('purpose', 'data_room_summary')->firstOrFail();
        $this->assertSame($this->investor->id, $interaction->user_id);
        $this->assertStringContainsString('Lima Water', $interaction->input);
        $this->assertStringContainsString('Required documents still missing', $interaction->input);
        $this->actingAs($this->investor)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->where('summary.id', $interaction->id));

        $other = User::factory()->create(['verified_at' => now()]);
        $other->assignRole('investor');
        InvestorProfile::create(['user_id' => $other->id, 'plan' => 'free', 'onboarded_at' => now()]);
        PitchLinkAnswer::create(['user_id' => $other->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);
        $this->actingAs($other)->get(route('investing.pitches.show', $this->venture))->assertInertia(fn ($p) => $p->where('summary', null)
            ->where('dataRoom.canOpen', false)->where('dataRoom.locked', 'Data rooms are included in the member plan.'));
        $this->actingAs($other)->post(route('investing.pitches.summary', $this->venture))->assertForbidden();

        $this->actingAs($this->investor)->delete(route('investing.pitches.summary.dismiss', $this->venture));
        $this->assertSame(AiInteraction::DISCARDED, $interaction->fresh()?->status);
    }

    private function pdf(): string
    {
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 14);
        $pdf->Text(20, 30, 'Lima Water pitch deck');
        $pdf->AddPage('L');
        $pdf->Text(20, 30, 'Financials');

        return $pdf->Output('S');
    }

    /** Text from every content stream, inflated where compressed. */
    private function pdfText(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);

        return implode("\n", array_map(fn (string $s): string => @gzuncompress($s) ?: $s, $m[1]));
    }
}
