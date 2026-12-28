<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Support\MentorOffers;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\VenturePassport;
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
        // S54 adds EcoBricks, the certified community-innovator team.
        $this->assertSame(3, Venture::count());
        $this->assertSame('tradesafe', Partners::active('escrow')?->key);
        // S19 the prospect's features have demo data.
        $lima = Venture::where('slug', 'demo-lima-water')->firstOrFail();
        $this->assertStringStartsWith('Prototype level 4 of 5 (verified) · tested with 40 people · mentored by Sipho Mentor', VenturePassport::line($lima));
        $mentorId = User::where('email', 'mentor@demo.grassroots.test')->value('id');
        $this->assertSame(8.0, (float) MentorOffers::forMentor((int) $mentorId)?->equity_percent);
        $this->assertSame(47000, MentorOffers::trackRecord((int) $mentorId)['invested']);
        $this->assertTrue(Idea::where('deal', 'team')->where('status', 'listed')->exists());
        // Every one of the 12 roles has a demo person, and the extra roles' pages open.
        foreach (Role::cases() as $role) {
            $this->assertTrue(User::role($role->value)->exists(), "No demo person for {$role->value}");
        }
        $this->get('/guardian/'.DemoShowcaseSeeder::GUARDIAN_TOKEN)->assertOk();
        // Admin test pack: one waiting item in each main queue (seeding twice adds no duplicates) and a second administrator.
        // QA E2E-01 The pending mentor has an identity check waiting too, so every vetting step can be shown.
        $this->assertSame(2, IdentityVerification::where('status', 'submitted')->count());
        $this->assertSame(1, MentorApplication::where('status', MentorApplication::SUBMITTED)->count());
        $this->assertSame(['dispute', 'popia', 'safeguarding'], SafeguardingCase::where('status', 'open')->orderBy('kind')->pluck('kind')->all());
        $this->assertTrue(SafeguardingCase::where('kind', 'safeguarding')->value('involves_minor'));
        $this->assertSame(1, ContentReport::where('status', 'open')->count());
        $this->assertSame(1, PrototypeEvidence::whereNull('verified_at')->count());
        $this->assertSame(2, User::role('admin')->count());
        $admin = User::where('email', 'admin@demo.grassroots.test')->firstOrFail();
        $this->actingAs(User::where('email', 'learner@demo.grassroots.test')->firstOrFail())->get('/jobs')->assertOk();
        foreach (['/admin', '/admin/kyc', '/admin/mentors', '/admin/cases', '/admin/moderation', '/admin/prototypes'] as $page) {
            $this->actingAs($admin)->get($page)->assertOk();
        }
        $this->actingAs(User::where('email', 'ambassador@demo.grassroots.test')->firstOrFail())->get('/organisations/demo-uj-chapter/chapter')->assertOk();
        $this->actingAs(User::where('email', 'corporate@demo.grassroots.test')->firstOrFail())->get('/organisations/demo-city-enterprise')->assertOk();
        auth()->logout();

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
        $staff = User::where('email', 'admin@demo.grassroots.test')->firstOrFail();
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
