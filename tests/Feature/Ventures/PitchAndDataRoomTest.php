<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ReadinessScore;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PitchAndDataRoomTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');

        $this->founder = User::factory()->create(['active_role' => 'founder']);
        $this->founder->assignRole('founder');
        $this->actingAs($this->founder)->post(route('ventures.store'), [
            'kind' => 'market_ready', 'name' => 'Lima Cold Rooms', 'description' => 'Solar cold rooms for farmers.',
            'cipc_number' => '2021/123456/07', 'stage' => 'pilot', 'sector' => 'agriculture', 'province' => 'limpopo',
        ]);
        $this->venture = Venture::firstOrFail();
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->assignRole('moderator');

        return $user;
    }

    /** @return array<string, mixed> */
    private function equityDeal(array $overrides = []): array
    {
        return array_merge([
            'deal_type' => 'equity', 'amount' => 500000,
            'terms' => ['equity_percent' => 10, 'pre_money_valuation' => 4500000],
            'use_of_funds' => [['label' => 'Equipment', 'amount' => 300000], ['label' => 'Sales team', 'amount' => 200000]],
        ], $overrides);
    }

    private function upload(string $checklistItem, string $folder = 'Company', ?User $as = null): void
    {
        $this->actingAs($as ?? $this->founder)->post(route('ventures.documents.store', $this->venture), [
            'file' => UploadedFile::fake()->createWithContent($checklistItem.'.pdf', '%PDF '.$checklistItem),
            'folder_id' => $this->venture->folders()->where('name', $folder)->firstOrFail()->id,
            'checklist_item' => $checklistItem,
        ])->assertSessionHasNoErrors();
    }

    public function test_pitch_builder_renders_with_readiness_mentorship_and_fees(): void
    {
        $this->actingAs($this->founder)->get(route('ventures.pitch.edit', $this->venture))->assertOk()
            ->assertInertia(fn ($page) => $page->component('ventures/pitch')
                ->has('pitch.sections', 7)
                ->has('readiness.parts', 7)
                ->where('mentorship.sessions', 0)
                ->where('fees.success_fee_percent', 5));
    }

    public function test_deal_terms_are_validated_per_deal_type(): void
    {
        $this->actingAs($this->founder)->patch(route('ventures.pitch.deal', $this->venture), $this->equityDeal(['terms' => ['equity_percent' => 80]]))
            ->assertSessionHasErrors(['terms.equity_percent', 'terms.pre_money_valuation']);

        $this->actingAs($this->founder)->patch(route('ventures.pitch.deal', $this->venture), $this->equityDeal([
            'deal_type' => 'convertible_note', 'terms' => ['discount_percent' => 20, 'valuation_cap' => 5000000, 'interest_percent' => 8, 'maturity_months' => 24],
        ]))->assertSessionHasNoErrors();

        $pitch = Pitch::firstOrFail();
        $this->assertSame('convertible_note', $pitch->deal_type?->value);
        $this->assertSame(24, $pitch->terms['maturity_months']);

        $this->actingAs($this->founder)->patch(route('ventures.pitch.deal', $this->venture), $this->equityDeal(['deal_type' => 'revenue_share', 'terms' => ['revenue_share_percent' => 50]]))
            ->assertSessionHasErrors(['terms.revenue_share_percent', 'terms.repayment_cap_multiple']);
    }

    public function test_use_of_funds_must_add_up_to_the_amount(): void
    {
        $this->actingAs($this->founder)->patch(route('ventures.pitch.deal', $this->venture), $this->equityDeal(['amount' => 600000]))
            ->assertSessionHasErrors('use_of_funds');
    }

    public function test_deck_must_be_pdf_and_videos_must_be_youtube_or_vimeo(): void
    {
        $this->actingAs($this->founder)->post(route('ventures.pitch.deck', $this->venture), ['deck' => UploadedFile::fake()->image('deck.png')])->assertSessionHasErrors('deck');
        $this->actingAs($this->founder)->post(route('ventures.pitch.deck', $this->venture), ['deck' => UploadedFile::fake()->create('deck.pdf', 300, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertNotNull(Pitch::firstOrFail()->deck_document_id);

        $this->actingAs($this->founder)->patch(route('ventures.pitch.videos', $this->venture), ['videos' => ['https://example.com/v.mp4']])->assertSessionHasErrors('videos.0');
        $this->actingAs($this->founder)->patch(route('ventures.pitch.videos', $this->venture), ['videos' => ['https://youtu.be/a', 'https://vimeo.com/1', 'https://youtu.be/b', 'https://youtu.be/c']])->assertSessionHasErrors('videos');
        $this->actingAs($this->founder)->patch(route('ventures.pitch.videos', $this->venture), ['videos' => ['https://youtu.be/dQw4w9WgXcQ']])->assertSessionHasNoErrors();
    }

    public function test_readiness_score_attaches_automatically_and_gates_ready(): void
    {
        $this->assertLessThan(50, ReadinessScore::for($this->venture, null)['score']);
        $this->actingAs($this->founder)->post(route('ventures.pitch.ready', $this->venture))->assertSessionHasErrors('ready');

        $sections = array_fill_keys(array_keys(Pitch::SECTIONS), 'Filled in with real detail.');
        $this->actingAs($this->founder)->patch(route('ventures.pitch.story', $this->venture), $sections);
        $this->actingAs($this->founder)->patch(route('ventures.pitch.deal', $this->venture), $this->equityDeal());
        $this->actingAs($this->founder)->post(route('ventures.pitch.deck', $this->venture), ['deck' => UploadedFile::fake()->create('deck.pdf', 100, 'application/pdf')]);
        $this->venture->people()->first()->update(['shareholding' => 100]);
        foreach (['cipc_certificate' => 'Company', 'moi' => 'Legal', 'tax_pin' => 'Financial'] as $item => $folder) {
            $this->upload($item, $folder);
        }

        $score = ReadinessScore::for($this->venture->fresh(), Pitch::firstOrFail())['score'];
        $this->assertGreaterThanOrEqual(70, $score);

        $this->actingAs($this->founder)->post(route('ventures.pitch.ready', $this->venture))->assertSessionHasNoErrors();
        $this->assertSame('ready', Pitch::firstOrFail()->status);
    }

    public function test_only_founders_can_build_the_pitch(): void
    {
        $other = User::factory()->create();
        $other->assignRole('founder');

        $this->actingAs($other)->get(route('ventures.pitch.edit', $this->venture))->assertForbidden();
        $this->actingAs($other)->patch(route('ventures.pitch.story', $this->venture), ['story' => 'x'])->assertForbidden();
    }

    public function test_data_room_checklist_tracks_required_documents(): void
    {
        $this->upload('cipc_certificate');

        $this->actingAs($this->founder)->get(route('ventures.data-room', $this->venture))->assertOk()
            ->assertInertia(fn ($page) => $page->component('ventures/data-room')
                ->where('checklist.total', 7)->where('checklist.done', 1)->has('folders', 5));
    }

    public function test_folders_can_be_added_but_defaults_cannot_be_removed(): void
    {
        $this->actingAs($this->founder)->post(route('ventures.folders.store', $this->venture), ['name' => 'Pilots'])->assertSessionHasNoErrors();
        $this->actingAs($this->founder)->post(route('ventures.folders.store', $this->venture), ['name' => 'Pilots'])->assertSessionHasErrors('name');

        $company = $this->venture->folders()->where('name', 'Company')->firstOrFail();
        $this->actingAs($this->founder)->delete(route('ventures.folders.destroy', [$this->venture, $company]))->assertSessionHasErrors('folder');

        $pilots = $this->venture->folders()->where('name', 'Pilots')->firstOrFail();
        $this->actingAs($this->founder)->delete(route('ventures.folders.destroy', [$this->venture, $pilots]))->assertSessionHasNoErrors();
        $this->assertSame(5, $this->venture->folders()->count());
    }

    public function test_nda_is_required_before_others_download_and_founder_sees_who_viewed(): void
    {
        $this->upload('cipc_certificate');
        $document = $this->venture->documents()->firstOrFail();
        $this->actingAs($this->founder)->patch(route('ventures.nda.update', $this->venture), ['nda_required' => true, 'nda_text' => str_repeat('Keep everything confidential. ', 3)]);

        $url = $this->actingAs($this->founder)->get(route('ventures.data-room', $this->venture))
            ->viewData('page')['props']['folders'][0]['documents'][0]['url'];

        $reviewer = $this->staff();
        $this->actingAs($reviewer)->get($url)->assertRedirect(route('ventures.nda.show', $this->venture));
        $this->actingAs($reviewer)->get(route('ventures.nda.show', $this->venture))->assertInertia(fn ($page) => $page->where('accepted', false));
        // The NDA is signed with a one-time code (S5-C2); the full flow is covered in PitchFeedTest.
        $reviewer->forceFill(['mobile' => '+27821234567'])->save();
        $this->actingAs($reviewer)->post(route('ventures.nda.code', $this->venture), ['channel' => 'sms'])->assertSessionHasNoErrors();
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end(app(FakeMessaging::class)->sent)) ?: '', $m);
        $this->actingAs($reviewer)->post(route('ventures.nda.accept', $this->venture), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();
        $this->actingAs($reviewer)->get($url)->assertOk()->assertDownload();

        // Founders' own downloads are not logged as views.
        $this->actingAs($this->founder)->get($url)->assertOk();

        $this->actingAs($this->founder)->get(route('ventures.data-room', $this->venture))
            ->assertInertia(fn ($page) => $page->has('folders.0.documents.0.views', 1)->where('folders.0.documents.0.views.0.name', $reviewer->name));
        $this->assertSame(1, $document->views()->count());

        // Changing the NDA text means it must be accepted again.
        $this->actingAs($this->founder)->patch(route('ventures.nda.update', $this->venture), ['nda_required' => true, 'nda_text' => str_repeat('New terms apply from today. ', 3)]);
        $this->actingAs($reviewer)->get($url)->assertRedirect(route('ventures.nda.show', $this->venture));
    }
}
