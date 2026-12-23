<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\ProviderReview;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-05-03 09:00'));
        $this->admin = User::factory()->create(['name' => 'Ada Admin']);
        $this->admin->assignRole('admin');
        $this->moderator = User::factory()->create();
        $this->moderator->assignRole('moderator');
    }

    private function job(User $founder): VentureJob
    {
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'live']);

        return VentureJob::create(['venture_id' => $venture->id, 'title' => 'Earn R50 000 a week from home', 'slug' => 'earn', 'kind' => 'part_time',
            'description' => 'Send us R500 to register.', 'pay_amount' => 50000, 'pay_period' => 'month', 'closes_on' => now()->addWeek()]);
    }

    public function test_dashboard_puts_safeguarding_first_then_overdue_items_with_queue_targets(): void
    {
        $person = User::factory()->create();
        SafeguardingCase::create(['kind' => 'dispute', 'source' => 'person', 'reporter_id' => $person->id, 'reason' => 'other', 'status' => 'open',
            'involves_minor' => false, 'created_at' => now()->subDays(5), 'due_at' => now()->subDays(2)]);
        SafeguardingCase::create(['kind' => 'safeguarding', 'source' => 'report', 'reporter_id' => $person->id, 'reason' => 'harassment', 'status' => 'open',
            'involves_minor' => true, 'due_at' => now()->addHours(20)]);
        $founder = User::factory()->create();
        $job = $this->job($founder);
        $this->actingAs($person)->post(route('platform.reports.store'), ['type' => 'job', 'id' => $job->id, 'reason' => 'scam']);

        $this->actingAs($person)->get('/admin')->assertForbidden();
        $this->actingAs($this->moderator)->get('/admin')->assertInertia(fn ($p) => $p->component('admin/operations')
            ->where('attention.0.safeguarding', true)->where('attention.0.title', fn ($t) => (bool) preg_match('/^Safeguarding #\d+ \(involves a minor\)$/', $t))
            ->where('attention.1.overdue', true)->where('attention.1.queueLabel', 'Dispute')
            ->where('attention.2.queueLabel', 'Moderation')
            ->where('queues', fn ($q) => collect($q)->firstWhere('queue', 'moderation')['target'] === 48 && collect($q)->firstWhere('queue', 'cases.dispute')['overdue'] === 1));
    }

    public function test_moderators_remove_or_keep_reported_content_and_owners_are_told(): void
    {
        $founder = User::factory()->create();
        $job = $this->job($founder);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->actingAs($a)->post(route('platform.reports.store'), ['type' => 'job', 'id' => $job->id, 'reason' => 'scam'])->assertSessionHas('status', 'content-reported');
        $this->actingAs($b)->post(route('platform.reports.store'), ['type' => 'job', 'id' => $job->id, 'reason' => 'misleading']);
        $this->actingAs($a)->post(route('platform.reports.store'), ['type' => 'message', 'id' => 1, 'reason' => 'scam'])->assertSessionHasErrors('type');

        $report = ContentReport::firstOrFail();
        $this->actingAs($a)->post(route('platform.admin.moderation.decide', $report), ['decision' => 'remove', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->moderator)->get('/admin/moderation')->assertInertia(fn ($p) => $p->has('reports', 2)->where('reports.0.reports', 2));
        $this->actingAs($this->moderator)->post(route('platform.admin.moderation.decide', $report), ['decision' => 'remove'])->assertSessionHasErrors('note');
        $this->actingAs($this->moderator)->post(route('platform.admin.moderation.decide', $report), ['decision' => 'remove', 'note' => 'Asks applicants to pay a fee.']);

        $this->assertSame('closed', $job->fresh()?->status);
        $this->assertSame(0, ContentReport::where('status', 'open')->count());
        $this->assertTrue(UserNotification::where('user_id', $founder->id)->where('title', 'We removed your job post')->where('body', 'Asks applicants to pay a fee.')->exists());

        // Keeping a review: nothing changes for its author.
        $provider = ProviderProfile::create(['user_id' => User::factory()->create()->id, 'business_name' => 'X', 'slug' => 'x', 'summary' => 's', 'services' => ['a'],
            'specialisms' => ['sars'], 'price_guide' => 'R1']);
        $quote = QuoteRequest::create(['provider_profile_id' => $provider->id, 'user_id' => $a->id, 'need' => 'Help', 'status' => 'accepted']);
        $review = ProviderReview::create(['quote_request_id' => $quote->id, 'provider_profile_id' => $provider->id, 'user_id' => $a->id, 'rating' => 1, 'body' => 'Bad.']);
        $this->actingAs($b)->post(route('platform.reports.store'), ['type' => 'provider_review', 'id' => $review->id, 'reason' => 'offensive']);
        $this->actingAs($this->moderator)->post(route('platform.admin.moderation.decide', ContentReport::where('status', 'open')->firstOrFail()), ['decision' => 'dismiss']);
        $this->assertNotNull($review->fresh());
        $this->assertDatabaseHas('audit_events', ['action' => 'moderation.dismissed']);
    }

    public function test_switched_off_modules_are_hidden_and_their_pages_say_so(): void
    {
        $student = User::factory()->create(['mobile' => '+27821234567', 'mobile_verified_at' => now()]);
        $student->assignRole('student');
        $this->actingAs($student)->get('/jobs')->assertOk();

        $this->actingAs($this->moderator)->put(route('platform.admin.modules.update'), ['jobs' => false])->assertForbidden();
        $switches = ['jobs' => false, 'cofounders' => true, 'challenges' => true, 'pilots' => true, 'providers' => true, 'events' => true,
            'learning' => true, 'mentorship' => true, 'investing' => true, 'whatsapp_bot' => false, 'idea_bank' => true];
        $this->actingAs($this->admin)->put(route('platform.admin.modules.update'), $switches)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_events', ['action' => 'settings.modules_changed']);

        $this->actingAs($student)->get('/jobs')->assertNotFound()->assertInertia(fn ($p) => $p->component('module-off')->where('module', 'Jobs and learnerships')->where('modules.jobs', false));
        $this->actingAs($student)->get('/cofounders')->assertOk();
        $this->actingAs($student)->get('/dashboard')->assertInertia(fn ($p) => $p->where('modules.jobs', false));

        // The WhatsApp bot answers that it is paused.
        config(['services.whatsapp.app_secret' => 's']);
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => '27821234567', 'id' => 'w1', 'type' => 'text', 'text' => ['body' => 'LEARN']]]]]]]]]) ?: '';
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 's')], $body);
        $this->assertStringContainsString('is paused', (string) end(app(FakeMessaging::class)->sent)['body']);
    }

    public function test_the_audit_log_is_searchable_exportable_and_cannot_be_changed(): void
    {
        $this->actingAs($this->admin);
        app(RecordAuditEvent::class)->handle('venture.listed', null, [], ['name' => 'Lima']);
        app(RecordAuditEvent::class)->handle('billing.paid', null, [], []);
        $event = AuditEvent::where('action', 'venture.listed')->firstOrFail();

        $this->expectExceptionMessage('Audit entries cannot be changed.');
        try {
            $event->update(['action' => 'x']);
        } finally {
            $this->assertSame('venture.listed', $event->fresh()?->action);
            $this->get('/admin/modules?action=venture')->assertInertia(fn ($p) => $p->component('admin/modules')->has('audit.data', 1)->where('audit.data.0.actor', 'Ada Admin'));
            $csv = $this->get('/admin/audit/export?action=venture')->assertOk()->streamedContent();
            $this->assertStringContainsString('venture.listed', $csv);
            $this->assertStringNotContainsString('billing.paid', $csv);
            $this->actingAs($this->moderator)->get('/admin/modules')->assertForbidden();
        }
    }

    public function test_popia_requests_have_deadlines_alerts_three_days_before_and_an_on_time_rate(): void
    {
        $person = User::factory()->create();
        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'popia', 'reason' => 'correction'])->assertSessionHasErrors('details');
        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'popia', 'reason' => 'correction', 'details' => 'My surname is spelt Ndlovu, not Ndlovo.'])->assertSessionHasNoErrors();
        $case = SafeguardingCase::where('kind', 'popia')->firstOrFail();
        $this->assertSame(30, (int) round(now()->diffInDays($case->due_at)));

        $this->travel(26)->days();
        $this->artisan('popia:deadline-alerts');
        $this->assertSame(0, UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'POPIA request%')->count());
        $this->travel(1)->days();
        $this->artisan('popia:deadline-alerts');
        $this->artisan('popia:deadline-alerts');
        $this->assertSame(1, UserNotification::where('user_id', $this->admin->id)->where('title', 'like', 'POPIA request #'.$case->id.' is due%')->count());

        $this->actingAs($this->moderator)->post(route('platform.admin.cases.close', $case), ['outcome' => 'resolved', 'resolution' => 'Surname corrected to Ndlovu.'])->assertSessionHasNoErrors();
        $this->actingAs($this->moderator)->get('/admin')->assertInertia(fn ($p) => $p->where('figures.popiaOnTime', 100));
    }
}
