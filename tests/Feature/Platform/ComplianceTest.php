<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Integrations\Contracts\SmsGateway;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Messaging\GuardedMessaging;
use App\Modules\Platform\Messaging\Models\OutboundMessage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComplianceTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_time_codes_never_reach_the_delivery_log(): void
    {
        app(GuardedMessaging::class)->essential(fn () => app(SmsGateway::class)->send('+27821112222', 'Your Grassroots Enterprise code is 482913. It expires in 10 minutes.'));
        $logged = OutboundMessage::latest('id')->firstOrFail();
        $this->assertStringNotContainsString('482913', $logged->body);
        $this->assertStringContainsString('••••••', $logged->body);
        // The person still received the code.
        $this->assertStringContainsString('482913', (string) json_encode(app(FakeMessaging::class)->sentTo('+27821112222')));
        // Other messages keep their numbers.
        $this->assertSame('You raised R250000 this month.', GuardedMessaging::redact('You raised R250000 this month.'));
    }

    public function test_personal_information_is_removed_after_its_retention_period(): void
    {
        $user = User::factory()->create();
        DB::table('outbound_messages')->insert([
            ['channel' => 'sms', 'to' => '+27820000000', 'body' => 'old', 'status' => 'sent', 'created_at' => now()->subMonths(13)],
            ['channel' => 'sms', 'to' => '+27820000000', 'body' => 'recent', 'status' => 'sent', 'created_at' => now()->subMonths(2)],
        ]);
        DB::table('user_activity_days')->insert([
            ['user_id' => $user->id, 'day' => now()->subMonths(14)->toDateString()],
            ['user_id' => $user->id, 'day' => now()->toDateString()],
        ]);
        $old = AiInteraction::create(['user_id' => $user->id, 'purpose' => 'dashboard.staff', 'system_prompt' => 'x', 'input' => 'personal', 'output' => 'y', 'driver' => 'fake', 'model' => 'fake', 'status' => AiInteraction::DISCARDED]);
        $old->forceFill(['created_at' => now()->subMonths(7)])->save();
        $kept = AiInteraction::create(['user_id' => $user->id, 'purpose' => 'dashboard.staff', 'system_prompt' => 'x', 'input' => 'personal', 'output' => 'y', 'driver' => 'fake', 'model' => 'fake', 'status' => AiInteraction::APPROVED]);
        $kept->forceFill(['created_at' => now()->subMonths(7)])->save();

        $this->artisan('data:prune')->assertSuccessful();
        $this->assertSame(['recent'], DB::table('outbound_messages')->pluck('body')->all());
        $this->assertSame(1, DB::table('user_activity_days')->count());
        $this->assertNull(AiInteraction::find($old->id));
        $this->assertNotNull(AiInteraction::find($kept->id));
    }

    public function test_the_starter_content_is_loaded_by_the_seeders(): void
    {
        $this->artisan('content:status')->assertFailed();
        $this->seed(DatabaseSeeder::class);
        $this->artisan('content:status')->assertSuccessful()->expectsOutputToContain('Legal template: Term sheet (lawyer)');
        foreach (['register-and-run-legally', 'selling-to-big-companies-and-government', 'pitching-to-investors', 'angel-investor-academy'] as $slug) {
            $this->assertDatabaseHas('courses', ['slug' => $slug]);
        }
    }
}
