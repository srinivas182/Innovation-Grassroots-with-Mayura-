<?php

namespace Tests\Feature\Investing;

use App\Models\User;
use App\Modules\Ecosystem\Support\ImpactMetrics;
use App\Modules\Identity\Support\Consents;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorMeeting;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\LegalDefaults;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Platform\Legal\Models\LegalTemplate;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\FoundationTrackSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DealsTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private User $investor;

    private User $admin;

    private Venture $venture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->travelTo(Carbon::parse('2027-03-02 10:00'));
        $this->founder = User::factory()->create(['name' => 'Ayanda Zulu', 'mobile' => '+27821110000', 'mobile_verified_at' => now()]);
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water',
            'slug' => 'lima-water', 'legal_name' => 'Lima Water (Pty) Ltd', 'cipc_number' => '2021/123456/07', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000]);
        $this->investor = $this->investor('Thandi Mokoena', '+27822220000');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function investor(string $name, string $mobile): User
    {
        $user = User::factory()->create(['name' => $name, 'verified_at' => now(), 'mobile' => $mobile, 'mobile_verified_at' => now()]);
        $user->assignRole('investor');
        InvestorProfile::create(['user_id' => $user->id, 'plan' => 'member', 'onboarded_at' => now(), 'investor_category' => 'everyday', 'readiness_passed_at' => now()]);
        PitchLinkAnswer::create(['user_id' => $user->id, 'venture_id' => $this->venture->id, 'linked' => false, 'answered_at' => now()]);

        return $user;
    }

    private function code(string $mobile): string
    {
        $sent = app(FakeMessaging::class)->sentTo($mobile);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);

        return $m[0];
    }

    public function test_decisions_questions_and_meetings_in_the_workspace(): void
    {
        $other = $this->investor('Lwazi Ndlovu', '+27823330000');
        $ws = route('investing.workspace.show', $this->venture);

        $this->actingAs($this->investor)->post(route('investing.workspace.decide', $this->venture), ['decision' => 'interested'])->assertSessionHasNoErrors();
        $this->actingAs($this->investor)->post(route('investing.workspace.decide', $this->venture), ['decision' => 'pass'])->assertSessionHasErrors('reason');
        $this->actingAs($other)->post(route('investing.workspace.decide', $this->venture), ['decision' => 'pass', 'reason' => 'traction', 'comment' => 'Come back after 100 customers.']);
        $this->actingAs($this->investor)->get($ws)->assertInertia(fn ($p) => $p->component('investing/workspace')->where('decisions.0.label', 'Interested'));
        $this->assertDatabaseHas('audit_events', ['action' => 'investor.decision']);

        // Founders see counts and the pass reason, not who passed.
        $page = $this->actingAs($this->founder)->get(route('investing.founder.index', $this->venture));
        $page->assertInertia(fn ($p) => $p->where('interest', ['interested' => 1, 'invest' => 0, 'pass' => 1])
            ->where('passReasons.0', ['reason' => 'Not enough traction', 'comment' => 'Come back after 100 customers.']));
        $this->assertStringNotContainsString('Lwazi', (string) json_encode($page->viewData('page')['props']['passReasons']));

        // A shared question shows to other investors once answered.
        $this->actingAs($this->investor)->post(route('investing.workspace.ask', $this->venture), ['body' => 'What does a meter cost to install?', 'shared' => true]);
        $question = InvestorQuestion::firstOrFail();
        $this->actingAs($other)->get($ws)->assertInertia(fn ($p) => $p->has('questions', 0));
        $this->actingAs($other)->post(route('investing.founder.answer', $question), ['answer' => 'R450'])->assertForbidden();
        $this->actingAs($this->founder)->post(route('investing.founder.answer', $question), ['answer' => 'R450 including labour.']);
        $this->actingAs($other)->get($ws)->assertInertia(fn ($p) => $p->where('questions.0.answer', 'R450 including labour.')->where('questions.0.mine', false));

        // Meetings: the investor proposes times, the founders pick one and get a Jitsi room.
        $times = [now()->addDays(2)->setTime(10, 0)->toDateTimeString(), now()->addDays(3)->setTime(14, 0)->toDateTimeString()];
        $this->actingAs($this->investor)->post(route('investing.workspace.meeting', $this->venture), ['agenda' => 'Walk through the pilot numbers', 'times' => $times])->assertSessionHasNoErrors();
        $meeting = InvestorMeeting::firstOrFail();
        $this->actingAs($this->founder)->post(route('investing.founder.schedule', $meeting), ['decision' => 'accept', 'time' => $times[1]])->assertSessionHasNoErrors();
        $meeting->refresh();
        $this->assertSame('scheduled', $meeting->status);
        $this->assertStringContainsString('meet.jit.si', (string) $meeting->join_url);
        $this->assertTrue(UserNotification::where('user_id', $this->investor->id)->where('title', 'Meeting with Lima Water confirmed')->exists());
    }

    public function test_commitments_are_off_until_legal_sign_off_then_signed_by_both_with_codes(): void
    {
        $this->actingAs($this->investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000, 'risks' => true])->assertForbidden();
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), ['commitments_enabled' => true, 'minimum' => 1000])->assertSessionHasErrors('legal_signoff_by');
        $this->actingAs($this->founder)->put(route('investing.admin.deals.settings'), ['commitments_enabled' => true, 'minimum' => 1000])->assertForbidden();
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), [
            'commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys Inc.', 'legal_signoff_on' => '2027-03-01', 'minimum' => 1000,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'deals.settings_updated']);

        $this->actingAs($this->investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000])->assertSessionHasErrors('risks');
        $this->actingAs($this->investor)->post(route('investing.workspace.commit', $this->venture), ['amount' => 50000, 'risks' => true])->assertRedirect();
        $commitment = Commitment::firstOrFail();
        $document = LegalDocument::findOrFail($commitment->legal_document_id);
        $this->assertStringContainsString('I commit to invest R50 000', $document->body);
        $this->assertStringStartsWith('[Have a lawyer review this before use.]', $document->body);

        // The investor signs with a WhatsApp code; then the founder countersigns.
        $this->actingAs($this->investor)->post(route('investing.sign-code'), ['channel' => 'whatsapp']);
        $this->actingAs($this->investor)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => '000000'])->assertSessionHasErrors('code');
        $this->actingAs($this->investor)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $this->code('+27822220000')])->assertSessionHasNoErrors();
        $this->assertSame('signed', $commitment->fresh()?->status);
        $this->assertTrue(UserNotification::where('user_id', $this->founder->id)->where('title', 'like', 'New commitment to Lima Water%')->exists());

        $stranger = User::factory()->create();
        $this->actingAs($stranger)->get(route('platform.legal.show', $document))->assertForbidden();
        $this->actingAs($this->founder)->post(route('investing.sign-code'), ['channel' => 'sms']);
        $this->actingAs($this->founder)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $this->code('+27821110000')])->assertSessionHasNoErrors();
        $this->assertSame('countersigned', $commitment->fresh()?->status);

        $document->refresh();
        $this->assertSame('signed', $document->status);
        $this->assertNotNull($document->signed_pdf_id);
        $pdf = $this->actingAs($this->investor)->get(route('platform.legal.show', $document))->viewData('page')['props']['document']['pdf'];
        $this->actingAs($this->investor)->get($pdf)->assertOk();
        $this->actingAs($stranger)->get($pdf)->assertForbidden();
        $this->assertSame(['investor', 'founder'], $document->signatures()->orderBy('id')->pluck('role')->all());
    }

    public function test_closing_a_round_builds_the_cap_table_and_a_verified_close_counts_on_portfolios(): void
    {
        $mentor = User::factory()->create(['verified_at' => now()]);
        $mentor->assignRole('mentor');
        $this->seed(FoundationTrackSeeder::class);
        Consents::set($mentor, Consents::conductPurpose('mentor'), true);
        MentorApplication::create(['user_id' => $mentor->id, 'status' => 'approved', 'motivation' => 'x', 'experience' => 'x', 'years_experience' => 10,
            'expertise' => ['x'], 'sectors' => ['agriculture'], 'background_check_consent_at' => now(), 'background_check' => 'passed', 'submitted_at' => now()]);
        app(IssueCertificate::class)->handle($mentor, Course::where('slug', 'mentor-onboarding')->firstOrFail());
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Water mentor', 'bio' => str_repeat('Mentor. ', 12), 'capacity' => 2,
            'availability' => ['tue' => ['evening']], 'languages' => ['English'], 'sectors' => ['agriculture']]);
        Mentorship::create(['team_id' => $this->venture->team_id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]);
        $commitment = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor->id, 'amount' => 100000, 'status' => 'countersigned']);
        $pending = Commitment::create(['venture_id' => $this->venture->id, 'user_id' => $this->investor('Late Investor', '+27824440000')->id, 'amount' => 5000, 'status' => 'signed']);

        $this->actingAs($this->founder)->post(route('investing.founder.round', $this->venture), [
            'price_per_share' => 10,
            'holders' => [['name' => 'Ayanda Zulu', 'shares' => 60000], ['name' => 'Sipho Dube', 'shares' => 30000]],
            'others' => [['name' => 'Angel Syndicate', 'amount' => 100000]],
        ])->assertSessionHasNoErrors();

        $round = FundingRound::firstOrFail();
        $this->assertSame(200000, $round->total_raised);
        $this->assertSame([60000, 30000, 10000, 10000], array_column($round->cap_table, 'total'));
        $this->assertSame([54.55, 27.27, 9.09, 9.09], array_map(fn ($p) => round((float) $p, 2), array_column($round->cap_table, 'percent')));
        $this->assertSame(['closed', 'withdrawn'], [$commitment->fresh()?->status, $pending->fresh()?->status]);

        // Not counted until staff verify it.
        $this->assertSame(0, $this->impact()['projectsFunded']);
        $this->actingAs($this->founder)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('investing.admin.deals.verify', $round), ['decision' => 'verify'])->assertSessionHasNoErrors();
        $this->assertSame([1, 200000], [$this->impact()['projectsFunded'], $this->impact()['investmentRaised']]);

        auth()->logout();
        $this->get('/mentors/'.$profile->id)->assertInertia(fn ($p) => $p->where('outcomes.funded', 1)->where('outcomes.investmentRaised', 200000));
        $this->get('/investors/'.$this->investor->id)->assertNotFound();
        $this->actingAs($this->investor)->get('/investor')->assertInertia(fn ($p) => $p->where('portfolio.0.venture', 'Lima Water')->where('portfolio.0.amount', 100000));
        $this->actingAs($this->investor)->put(route('investing.portfolio.update'), ['portfolio_public' => true, 'portfolio_amounts' => false]);
        auth()->logout();
        $this->get('/investors/'.$this->investor->id)->assertInertia(fn ($p) => $p->where('holdings.0.venture', 'Lima Water')->where('holdings.0.amount', null));
    }

    public function test_legal_templates_are_versioned_and_reviews_remove_the_notice(): void
    {
        $template = LegalTemplate::where('key', 'term_sheet')->firstOrFail();
        $this->actingAs($this->founder)->get('/admin/deals?tab=templates')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/deals?tab=templates')->assertInertia(fn ($p) => $p->component('admin/deals')->has('templates', count(LegalDefaults::TEMPLATES))->where('templates.2.reviewed', false));

        $body = $template->current()->body."\n9. Added clause.";
        $this->actingAs($this->admin)->put(route('investing.admin.deals.template', $template), ['body' => $body])->assertSessionHasNoErrors();
        $this->assertSame(2, $template->current()->version);
        $this->actingAs($this->admin)->post(route('investing.admin.deals.review', $template), ['note' => 'Example Attorneys Inc., 1 March 2027'])->assertSessionHasNoErrors();
        $this->assertTrue($template->current()->isReviewed());
    }

    /** @return array<string, int> */
    private function impact(): array
    {
        Cache::flush();

        return app(ImpactMetrics::class)->totals();
    }
}
