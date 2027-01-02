<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Billing\Billing;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Platform\Integrations\Drivers\AnthropicAiDriver;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Growth\VentureGrowth;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\ReviewItem;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class DueDiligenceTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $mentor;

    private User $reviewer;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->founder = User::factory()->create();
        $this->founder->assignRole('founder');
        $this->mentor = User::factory()->create();
        $this->mentor->assignRole('mentor');
        $this->reviewer = User::factory()->create();
        $this->reviewer->assignRole('moderator');

        $team = Team::create(['name' => 'Lima', 'slug' => 'lima-team', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
        $this->venture = Venture::create([
            'team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'team_project', 'name' => 'Lima Cold Rooms', 'slug' => 'lima',
            'stage' => 'pilot', 'sector' => 'agriculture', 'status' => 'draft', 'description' => 'Solar cold rooms for farmers.',
        ]);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'ready', 'problem' => 'Farmers lose 40% of produce.', 'solution' => 'Pay-as-you-go solar cold rooms.']);
    }

    private function submit(): VentureReview
    {
        // The mentor's approval gate (S5-B2) is covered in MentorApprovalTest.
        Pitch::firstOrFail()->update(['mentor_approved_at' => now(), 'mentor_approved_by' => $this->mentor->id]);
        $this->actingAs($this->founder)->post(route('ventures.review.submit', $this->venture))->assertSessionHasNoErrors();

        return VentureReview::latest('id')->firstOrFail();
    }

    private function checkAll(VentureReview $review, string $status = 'pass'): void
    {
        foreach ($review->items as $item) {
            $this->actingAs($this->reviewer)->patch(route('ventures.admin.reviews.items', [$review, $item]), ['status' => $status, 'note' => 'Checked.'])->assertSessionHasNoErrors();
        }
    }

    public function test_founders_submit_a_ready_pitch_and_staff_get_a_checklist(): void
    {
        Pitch::firstOrFail()->update(['status' => 'draft']);
        $this->actingAs($this->founder)->post(route('ventures.review.submit', $this->venture))->assertSessionHasErrors('submit');
        Pitch::firstOrFail()->update(['status' => 'ready']);

        $review = $this->submit();
        $this->assertSame(17, $review->items()->count());
        $this->assertSame(VentureStatus::InReview, $this->venture->fresh()->status);
        $this->assertSame('submitted', Pitch::firstOrFail()->status);
        $this->assertEqualsWithDelta(7, now()->diffInDays($review->due_at), 0.1);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->reviewer->id, 'category' => 'ventures']);
        $this->actingAs($this->founder)->post(route('ventures.review.submit', $this->venture))->assertSessionHasErrors('submit');

        $this->actingAs($this->reviewer)->get('/admin/reviews')->assertInertia(fn ($p) => $p->component('admin/reviews/index')->where('active.0.venture', 'Lima Cold Rooms'));
        $this->actingAs($this->founder)->get('/admin/reviews')->assertForbidden();
        $this->actingAs($this->founder)->get(route('ventures.review', $this->venture))->assertInertia(fn ($p) => $p->where('review.status', 'queued')->has('review.items', 0));
    }

    public function test_a_conflicted_moderator_cannot_approve_or_act(): void
    {
        $review = $this->submit();
        ConflictDeclaration::create(['user_id' => $this->reviewer->id, 'subject_type' => 'venture', 'subject_id' => $this->venture->id, 'subject_label' => 'Lima Cold Rooms', 'relationship' => 'family']);

        $this->actingAs($this->reviewer)->get(route('ventures.admin.reviews.show', $review))->assertInertia(fn ($p) => $p->where('conflicts.0', 'You declared a conflict: Family member or partner.'));
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.assign', $review))->assertForbidden();
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->reviewer)->patch(route('ventures.admin.reviews.items', [$review, $review->items()->firstOrFail()]), ['status' => 'pass'])->assertForbidden();

        // The team's mentor, given staff rights, is also conflicted.
        $this->mentor->assignRole('moderator');
        $this->actingAs($this->mentor)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_approval_needs_a_full_check_then_lists_the_venture_for_investors(): void
    {
        $review = $this->submit();
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.assign', $review));
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertSessionHasErrors('decision');

        $this->checkAll($review);
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertSessionHasErrors('decision');

        // AI first draft of the thesis, edited by the reviewer.
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.thesis.draft', $review))->assertSessionHasNoErrors();
        $draft = AiInteraction::where('purpose', 'review_thesis')->firstOrFail();
        $thesis = str_repeat('Strong pilot evidence with 40 farmers and a clear payback period. ', 3);
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.thesis.decide', [$review, $draft]), ['decision' => 'accept', 'text' => $thesis]);
        $this->assertSame(trim($thesis), trim((string) $review->fresh()->thesis));
        $this->actingAs($this->reviewer)->patch(route('ventures.admin.reviews.assess', $review), ['risk_grade' => 'B', 'thesis' => $thesis]);

        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertRedirect(route('ventures.admin.reviews.index'));
        $this->assertSame('approved', $review->fresh()->status);
        $this->assertSame(VentureStatus::Live, $this->venture->fresh()->status);
        $this->assertNotNull($this->venture->fresh()->listed_at);
        $this->assertSame('listed', Pitch::firstOrFail()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'review.approved']);
        $this->assertTrue(UserNotification::where('user_id', $this->mentor->id)->where('title', 'Lima Cold Rooms passed due diligence')->exists());

        $this->actingAs($this->founder)->get(route('ventures.preview', $this->venture))->assertInertia(fn ($p) => $p->component('ventures/listing')->where('listing.review.grade', 'B'));
    }

    public function test_a_market_ready_venture_pays_the_listing_package_before_going_live(): void
    {
        $this->venture->update(['kind' => 'market_ready', 'cipc_number' => '2021/123456/07', 'legal_name' => 'Lima Cold Rooms (Pty) Ltd']);
        $review = $this->submit();
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.assign', $review));
        $this->checkAll($review);
        $thesis = str_repeat('Strong pilot evidence with 40 farmers and a clear payback period. ', 3);
        $this->actingAs($this->reviewer)->patch(route('ventures.admin.reviews.assess', $review), ['risk_grade' => 'B', 'thesis' => $thesis]);
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'approve'])->assertSessionHasNoErrors();

        // S6-C2: passed, but not live until the listing package is paid.
        $this->assertSame(['awaiting_fee', VentureStatus::InReview], [Pitch::firstOrFail()->status, $this->venture->fresh()?->status]);
        // S68 Mohit 2 Jan: the founder sees it as approved (not "In review by HQ"), with the payment as the next step, and Grow opens.
        $this->actingAs($this->founder)->get(route('ventures.index'))->assertInertia(fn ($p) => $p->where('ventures.0.status', 'approved')
            ->where('ventures.0.statusLabel', 'Approved by HQ · pay the listing package')->where('ventures.0.payUrl', '/billing/checkout/listing_package?venture=lima'));
        $this->assertTrue(VentureGrowth::approved($this->venture->fresh()));
        $this->assertSame('done', VentureGrowth::stages($this->venture->fresh())['pitching']['status']);
        $this->assertSame('to_do', VentureGrowth::stages($this->venture->fresh())['incubation']['status']);
        $this->actingAs($this->founder)->get(route('investing.founder.index', $this->venture))
            ->assertInertia(fn ($p) => $p->where('listingFee.url', '/billing/checkout/listing_package?venture=lima'));
        $this->actingAs($this->founder)->get('/billing/checkout/listing_package?venture=lima')->assertInertia(fn ($p) => $p->where('venture.name', 'Lima Cold Rooms'));
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get('/billing/checkout/listing_package?venture=lima')->assertForbidden();

        $billing = app(Billing::class);
        $invoice = $billing->start($this->founder, Plan::where('key', 'listing_package')->firstOrFail(), null, null, $this->venture->id);
        // S69 Paying again reopens the same unpaid invoice.
        $this->assertSame($invoice->id, $billing->start($this->founder, Plan::where('key', 'listing_package')->firstOrFail(), null, null, $this->venture->id)->id);
        $billing->paid($invoice, 'eft');
        $this->assertSame(['listed', VentureStatus::Live], [Pitch::firstOrFail()->status, $this->venture->fresh()?->status]);
        $this->assertNotNull($this->venture->fresh()?->listing_fee_paid_at);
    }

    public function test_returning_needs_specific_feedback_tells_the_mentor_and_allows_a_second_round(): void
    {
        $review = $this->submit();
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'return', 'note' => 'Please add evidence.'])->assertSessionHasErrors('decision');

        $item = ReviewItem::where('item_key', 'traction.evidence')->firstOrFail();
        $this->actingAs($this->reviewer)->patch(route('ventures.admin.reviews.items', [$review, $item]), ['status' => 'concern', 'note' => 'Upload the signed pilot letters.']);
        $this->actingAs($this->reviewer)->post(route('ventures.admin.reviews.decide', $review), ['decision' => 'return', 'note' => 'Nearly there.'])->assertSessionHasNoErrors();

        $this->assertSame(VentureStatus::Draft, $this->venture->fresh()->status);
        $this->assertSame('returned', Pitch::firstOrFail()->status);
        $this->assertTrue(UserNotification::where('user_id', $this->mentor->id)->where('title', 'like', '%returned with feedback%')->exists());
        $this->actingAs($this->founder)->get(route('ventures.review', $this->venture))->assertInertia(fn ($p) => $p->where('review.status', 'returned')
            ->where('review.items', fn ($items) => collect($items)->contains(fn ($i) => $i['note'] === 'Upload the signed pilot letters.' && $i['status'] === 'concern')));

        $this->actingAs($this->founder)->post(route('ventures.review.message', $this->venture), ['body' => 'Are scanned letters fine?']);
        $this->assertDatabaseHas('review_messages', ['from_staff' => false, 'body' => 'Are scanned letters fine?']);

        $second = $this->submit();
        $this->assertSame(2, $second->round);
    }

    public function test_late_reviews_alert_staff_once(): void
    {
        $this->submit();
        $this->travel(8)->days();
        $this->artisan('reviews:late-alerts')->assertSuccessful();
        $this->artisan('reviews:late-alerts')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('user_id', $this->reviewer->id)->where('title', 'like', 'Late review%')->count());
    }

    public function test_copilot_drafts_wait_for_the_founder_and_forecast_numbers_are_calculated(): void
    {
        $this->actingAs($this->founder)->post(route('ventures.copilot.draft', $this->venture), ['kind' => 'section.market', 'notes' => '3 000 small farmers in Vhembe'])->assertSessionHasNoErrors();
        $draft = AiInteraction::where('purpose', 'copilot.section.market')->firstOrFail();
        $this->assertNull(Pitch::firstOrFail()->market, 'Nothing changes until the founder accepts.');

        $this->actingAs($this->founder)->post(route('ventures.copilot.decide', [$this->venture, $draft]), ['decision' => 'accept', 'text' => 'About 3 000 small farmers in Vhembe need cold storage.']);
        $this->assertSame('About 3 000 small farmers in Vhembe need cold storage.', Pitch::firstOrFail()->market);
        $this->assertSame(AiInteraction::APPROVED, $draft->fresh()->status);

        $this->actingAs($this->founder)->post(route('ventures.copilot.draft', $this->venture), ['kind' => 'forecast', 'price' => 300, 'customers' => 10, 'growth' => 10, 'fixed_costs' => 2000, 'cost_per_customer' => 50]);
        $forecast = AiInteraction::where('purpose', 'copilot.forecast')->firstOrFail();
        $this->assertStringContainsString('1 | 10 | 3000 | 2500 | 500 | 500', $forecast->input);
        $this->actingAs($this->founder)->post(route('ventures.copilot.decide', [$this->venture, $forecast]), ['decision' => 'discard']);
        $this->assertSame(AiInteraction::DISCARDED, $forecast->fresh()->status);

        $other = User::factory()->create();
        $this->actingAs($other)->get(route('ventures.copilot', $this->venture))->assertForbidden();
    }

    public function test_anthropic_driver_calls_the_messages_api(): void
    {
        config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-sonnet-5-5']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'A clear draft.']]])]);

        $this->assertSame('A clear draft.', (new AnthropicAiDriver)->complete('System', 'Input'));
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'test-key') && $request['model'] === 'claude-sonnet-5-5' && $request['system'] === 'System');

        config(['services.anthropic.key' => null]);
        $this->expectException(RuntimeException::class);
        (new AnthropicAiDriver)->complete('System', 'Input');
    }
}
