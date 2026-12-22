<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ecosystem\Models\FundingProgramme;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Integrations\Contracts\WhatsAppGateway;
use App\Modules\Platform\Integrations\Drivers\MetaWhatsApp;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Messaging\Models\MessageOptOut;
use App\Modules\Platform\Messaging\Models\MessageTemplate;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use App\Modules\Platform\Notifications\Category;
use App\Modules\Platform\Notifications\Notifier;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WhatsAppMessagingTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+27821234567';

    private User $learner;

    private int $messageId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-03-01 11:00')); // a Monday, outside quiet hours
        config(['services.whatsapp.app_secret' => 'app-secret', 'services.whatsapp.verify_token' => 'verify-me', 'services.sms.webhook_token' => 'sms-token']);
        $this->learner = User::factory()->create(['name' => 'Lerato Dube', 'email' => 'lerato@dube.co.za', 'mobile' => self::PHONE, 'mobile_verified_at' => now()]);
        $this->learner->assignRole('student');
    }

    private function fake(): FakeMessaging
    {
        return app(FakeMessaging::class);
    }

    private function inbound(string $text, string $from = '27821234567'): TestResponse
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [
            ['from' => $from, 'id' => 'wamid.'.++$this->messageId, 'type' => 'text', 'text' => ['body' => $text]],
        ]]]]]]]) ?: '';

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
        ], $body);
    }

    private function lastReply(): string
    {
        $sent = $this->fake()->sentTo(self::PHONE);

        return (string) end($sent)['body'];
    }

    private function course(): Course
    {
        $course = Course::create(['slug' => 'money-basics', 'title' => 'Money basics', 'track' => 'foundation', 'level' => 'beginner', 'language' => 'en',
            'minutes' => 20, 'position' => 1, 'published_at' => now()]);
        $course->lessons()->create(['position' => 1, 'title' => 'Know your costs', 'type' => 'text', 'minutes' => 10,
            'body' => "## Costs\n\n".str_repeat('Write down every cost before you set a price. ', 50)]);
        $quiz = $course->lessons()->create(['position' => 2, 'title' => 'Check yourself', 'type' => 'quiz', 'minutes' => 5, 'body' => 'Two quick questions.']);
        $quiz->questions()->create(['position' => 1, 'prompt' => 'What comes first?', 'options' => ['Price', 'Costs', 'Logo'], 'correct_option' => 1, 'explanation' => 'Costs set the floor.']);
        $quiz->questions()->create(['position' => 2, 'prompt' => 'Profit is…', 'options' => ['Sales minus costs', 'Sales'], 'correct_option' => 0]);

        return $course;
    }

    public function test_a_learner_finishes_lessons_and_a_quiz_entirely_on_whatsapp(): void
    {
        $course = $this->course();

        $this->inbound('Hi')->assertOk();
        $this->assertStringContainsString('LEARN', $this->lastReply());

        $this->inbound('LEARN');
        $this->assertStringContainsString('1. Money basics', $this->lastReply());
        $this->inbound('1');
        $this->assertStringContainsString('*Know your costs*', $this->lastReply());
        $this->assertStringContainsString('(1/3) Reply NEXT', $this->lastReply());
        $this->assertLessThanOrEqual(1000 + 200, mb_strlen($this->lastReply()));
        $this->inbound('next');
        $this->inbound('NEXT');
        $this->assertStringContainsString('Reply NEXT to finish this lesson.', $this->lastReply());
        $this->inbound('NEXT');
        $this->assertStringContainsString('Lesson complete', $this->lastReply());
        $this->assertSame(1, LessonProgress::where('user_id', $this->learner->id)->whereNotNull('completed_at')->count());

        // The quiz, one question at a time; 50% fails, then a retry passes and issues the certificate.
        $this->inbound('LEARN');
        $this->assertStringContainsString('Reply NEXT to start the quiz.', $this->lastReply());
        $this->inbound('NEXT');
        $this->assertStringContainsString("Question 1 of 2:\nWhat comes first?", $this->lastReply());
        $this->inbound('2');
        $this->inbound('2');
        $this->assertStringContainsString('You scored 50%', $this->lastReply());
        $this->inbound('NEXT');
        $this->inbound('2');
        $this->assertTrue(collect($this->fake()->sentTo(self::PHONE))->contains(fn ($m) => str_contains($m['body'], 'Correct ✅ Costs set the floor.')));
        $this->inbound('1');
        $this->assertStringContainsString('earned your certificate', $this->lastReply());
        $this->assertTrue(Certificate::where('user_id', $this->learner->id)->where('course_id', $course->id)->exists());

        $this->inbound('PROGRESS');
        $this->assertStringContainsString('Money basics: 2 of 2 lessons 🎓', $this->lastReply());
    }

    public function test_webhooks_check_signatures_and_unknown_numbers_get_a_sign_up_link(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')->assertForbidden();
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], '{}')->assertForbidden();

        $this->inbound('LEARN', '27831112222');
        $this->assertStringContainsString('/register', end($this->fake()->sent)['body']);

        // Delivery reports update the log.
        $this->fake()->sendTemplate(self::PHONE, 'notification', []);
        $receipt = app(WhatsAppGateway::class)->sendText(self::PHONE, 'Hello');
        $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => $receipt->reference, 'status' => 'failed', 'errors' => [['title' => 'Re-engagement message']]]]]]]]]]) ?: '';
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret')], $body)->assertOk();
        $this->assertSame(['failed', 'Re-engagement message'], [OutboundMessage::where('provider_id', $receipt->reference)->value('status'), OutboundMessage::where('provider_id', $receipt->reference)->value('reason')]);
    }

    public function test_opt_out_is_respected_on_every_channel(): void
    {
        $notifier = app(Notifier::class);

        $this->inbound('stop');
        $this->inbound('STOP');
        $this->assertTrue(MessageOptOut::isOptedOut('whatsapp', self::PHONE));
        $this->assertSame(1, collect($this->fake()->sentTo(self::PHONE))->filter(fn ($m) => str_contains($m['body'], 'Reply START'))->count());

        $before = count($this->fake()->sent);
        $notifier->send($this->learner, Category::Mentoring, 'Session tomorrow', null, '/x', null, urgent: true);
        $this->assertCount($before, $this->fake()->sent);
        $this->assertSame('Opted out of WhatsApp', OutboundMessage::where('status', 'blocked')->value('reason'));

        // A code the person asks for still arrives.
        $this->actingAs($this->learner)->post(route('identity.mobile.send'), ['channel' => 'whatsapp']);
        $this->assertSame('one_time_code', end($this->fake()->sent)['template']);

        // SMS: STOP through the provider's webhook.
        $this->post('/webhooks/sms?token=wrong', ['from' => self::PHONE, 'text' => 'STOP'])->assertForbidden();
        $this->post('/webhooks/sms?token=sms-token', ['from' => '0821234567', 'text' => 'Stop'])->assertOk();
        $this->assertTrue(MessageOptOut::isOptedOut('sms', self::PHONE));
        $this->learner->forceFill(['notification_channels' => ['mentoring' => ['sms', 'email']]])->save();
        $before = count($this->fake()->sent);
        $notifier->send($this->learner, Category::Mentoring, 'Session moved');
        $this->assertCount($before, $this->fake()->sent);

        // Email: the one-click link in each email; safeguarding alerts still go.
        $notifier->send($this->learner, Category::Ventures, 'Before unsubscribing');
        $this->get(URL::signedRoute('platform.unsubscribe.email', ['user' => $this->learner->id]))->assertOk();
        $this->get('/unsubscribe/email/'.$this->learner->id)->assertForbidden();
        $notifier->send($this->learner, Category::Ventures, 'After unsubscribing');
        $notifier->send($this->learner, Category::Safeguarding, 'Safeguarding concern');
        $subjects = collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())->map(fn ($m) => $m->getOriginalMessage()->getSubject());
        $this->assertSame(['Before unsubscribing', 'Safeguarding concern'], $subjects->slice(-2)->values()->all());
        $this->assertNotContains('After unsubscribing', $subjects->all());

        // Settings show the opt-outs and turn channels back on; START works too.
        $this->actingAs($this->learner)->get('/settings/notifications')->assertInertia(fn ($p) => $p->where('allowed', ['whatsapp' => false, 'sms' => false, 'email' => false]));
        $this->actingAs($this->learner)->put('/settings/notifications/opt-outs', ['whatsapp' => false, 'sms' => true, 'email' => true])->assertSessionHasNoErrors();
        $this->inbound('START');
        $this->assertFalse(MessageOptOut::isOptedOut('whatsapp', self::PHONE));
        $this->assertFalse(MessageOptOut::isOptedOut('email', $this->learner->email));
    }

    public function test_with_meta_messages_need_approved_templates_or_go_by_sms(): void
    {
        config(['services.whatsapp.require_approved_templates' => true]);
        app(Notifier::class)->send($this->learner, Category::Mentoring, 'Session tomorrow', null, '/x', null, urgent: true);
        $this->assertSame('sms', end($this->fake()->sent)['channel']);
        $this->assertSame('Template not approved by Meta; sent by SMS instead', OutboundMessage::where('status', 'blocked')->value('reason'));

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $template = MessageTemplate::where('name', 'notification')->firstOrFail();
        $this->actingAs($this->learner)->get('/admin/messaging')->assertForbidden();
        $this->actingAs($admin)->get('/admin/messaging?tab=log')->assertInertia(fn ($p) => $p->component('admin/messaging')->where('log.data.0.channel', 'sms'));
        $data = ['body' => $template->body, 'category' => 'utility', 'language' => 'en', 'status' => 'approved', 'meta_id' => '123'];
        $this->actingAs($admin)->put(route('platform.admin.messaging.template', $template), ['body' => 'No placeholders'] + $data)->assertSessionHasErrors('body');
        $this->actingAs($admin)->put(route('platform.admin.messaging.template', $template), $data)->assertSessionHasNoErrors();

        app(Notifier::class)->send($this->learner, Category::Mentoring, 'Session moved', null, '/x', null, urgent: true);
        $this->assertSame(['whatsapp', 'notification'], [end($this->fake()->sent)['channel'], end($this->fake()->sent)['template']]);

        // Editing an approved template's text needs Meta's approval again.
        $this->actingAs($admin)->put(route('platform.admin.messaging.template', $template), ['body' => 'Update: {{1}} {{2}}'] + $data);
        $this->assertSame('draft', $template->fresh()?->status);
    }

    public function test_meta_driver_sends_template_values_in_order(): void
    {
        config(['services.whatsapp.token' => 't0k', 'services.whatsapp.phone_number_id' => '999']);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]])]);
        $receipt = app(MetaWhatsApp::class)->sendTemplate(self::PHONE, 'cohort_invitation', ['link' => 'https://x', 'name' => 'Lerato', 'programme' => 'Ignite']);

        $this->assertSame('wamid.X', $receipt->reference);
        Http::assertSent(fn ($r) => $r->url() === 'https://graph.facebook.com/v21.0/999/messages' && $r['to'] === '27821234567'
            && $r['template']['name'] === 'cohort_invitation'
            && array_column($r['template']['components'][0]['parameters'], 'text') === ['Lerato', 'Ignite', 'https://x']
            && $r->hasHeader('Authorization', 'Bearer t0k'));
    }

    public function test_weekly_check_in_reply_becomes_the_team_update_and_opportunities_alert_matching_people(): void
    {
        $mentor = User::factory()->create();
        $team = Team::create(['name' => 'Spaza Stock', 'slug' => 'spaza-stock', 'created_by' => $this->learner->id, 'invite_code' => 'SPAZA1']);
        $team->members()->attach($this->learner->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]);

        $this->artisan('whatsapp:check-ins')->assertSuccessful();
        $this->assertSame('weekly_check_in', end($this->fake()->sent)['template']);
        $this->inbound('We signed two new shops in Soweto.');
        $update = WeeklyUpdate::where('team_id', $team->id)->firstOrFail();
        $this->assertSame('We signed two new shops in Soweto.', $update->wins);
        $this->assertStringContainsString('Thanks!', $this->lastReply());

        $this->learner->forceFill(['notification_channels' => ['funding' => ['whatsapp']]])->save();
        $this->learner->profile()->create(['sectors' => ['retail'], 'province' => 'gauteng']);
        FundingProgramme::create(['slug' => 'nyda-grant', 'name' => 'NYDA Grant', 'provider' => 'NYDA', 'type' => 'grant', 'summary' => 'Up to R200 000 for youth businesses.',
            'url' => 'https://nyda.gov.za', 'published' => true, 'sectors' => ['retail'], 'provinces' => ['gauteng']]);
        FundingProgramme::create(['slug' => 'agri', 'name' => 'Agri Fund', 'provider' => 'DALRRD', 'type' => 'grant', 'summary' => 'Farming.',
            'url' => 'https://x.gov.za', 'published' => true, 'sectors' => ['agriculture']]);
        $this->artisan('opportunities:alerts')->assertSuccessful();
        $alerts = collect($this->fake()->sentTo(self::PHONE))->where('template', 'opportunity_alert');
        $this->assertCount(1, $alerts);
        $this->assertStringContainsString('NYDA Grant', (string) $alerts->first()['body']);
    }
}
