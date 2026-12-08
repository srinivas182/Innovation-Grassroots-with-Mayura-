<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DemoShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_showcase_lets_the_demo_investor_commit_and_never_runs_on_production(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        $this->seed(DemoShowcaseSeeder::class);
        $this->assertSame(2, Venture::count());
        $this->assertSame('escrow_com', Partners::active('escrow')?->key);

        $investor = User::where('email', 'investor@demo.grassroots.test')->firstOrFail();
        $kasi = Venture::where('slug', 'demo-kasi-solar')->firstOrFail();
        $this->actingAs($investor)->post(route('investing.workspace.commit', $kasi), ['amount' => 20000, 'risks' => true])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue(Commitment::where('venture_id', $kasi->id)->where('user_id', $investor->id)->exists());

        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(HttpException::class);
        app(DemoShowcaseSeeder::class)->run();
    }

    public function test_the_demo_inbox_shows_test_messages_to_staff_only_when_switched_on(): void
    {
        $this->seed(DemoShowcaseSeeder::class);
        $staff = User::where('email', 'staff@demo.grassroots.test')->firstOrFail();
        $founder = User::where('email', 'founder@demo.grassroots.test')->firstOrFail();

        config(['app.fake_messages_log' => false]);
        $this->actingAs($staff)->get('/admin/demo-inbox')->assertNotFound();

        config(['app.fake_messages_log' => true]);
        @unlink(storage_path('logs/fake-messages.log'));
        file_put_contents(storage_path('logs/fake-messages.log'), json_encode(['to' => '+27820000004', 'channel' => 'sms', 'body' => 'Your code is 123456'])."\n");
        $this->actingAs($founder)->get('/admin/demo-inbox')->assertForbidden();
        $this->actingAs($staff)->get('/admin/demo-inbox')->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/demo-inbox')->where('messages.0.body', 'Your code is 123456'));

        $this->app->detectEnvironment(fn () => 'production');
        $this->actingAs($staff)->get('/admin/demo-inbox')->assertNotFound();
        unlink(storage_path('logs/fake-messages.log'));
    }
}
