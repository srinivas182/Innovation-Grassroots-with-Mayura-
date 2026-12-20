<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Page;
use App\Modules\Identity\Home\GuardianHome;
use App\Modules\Identity\Home\LearnerHome;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Platform\Launch\Backups;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use App\Support\Labels;
use Database\Seeders\DemoShowcaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Regression tests for the QA report of 20 December (E2E-01 to E2E-59, WEB-001 to WEB-010). */
class QaDec20FixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoShowcaseSeeder::class);
    }

    private function demo(string $who): User
    {
        return User::where('email', $who.'@demo.grassroots.test')->firstOrFail();
    }

    public function test_under_18s_cannot_buy_adult_memberships_and_see_why(): void
    {
        // E2E-50
        $teen = $this->demo('teen');
        $this->actingAs($teen)->get('/billing/checkout/idea_buyer')->assertForbidden();
        $this->actingAs($teen)->post('/billing/checkout/idea_buyer', [])->assertForbidden();
        $this->actingAs($teen)->get('/idea-bank')->assertOk()->assertInertia(fn (Assert $p) => $p->where('minor', true));
        $this->actingAs($this->demo('learner'))->get('/idea-bank')->assertOk()->assertInertia(fn (Assert $p) => $p->where('minor', false));
    }

    public function test_a_safety_report_from_help_reaches_safeguarding_and_the_childs_guardian(): void
    {
        // E2E-51, E2E-53
        $teen = $this->demo('teen');
        $guardian = $this->demo('guardian');
        $before = UserNotification::where('user_id', $guardian->id)->count();

        $this->actingAs($teen)->post('/support', ['kind' => 'safeguarding', 'reason' => 'contact_sharing', 'subject' => 'Asked for my number', 'details' => 'A user asked for my WhatsApp.'])
            ->assertSessionHas('status', 'case-opened');
        $case = SafeguardingCase::where('reporter_id', $teen->id)->latest('id')->firstOrFail();
        $this->assertSame('safeguarding', $case->kind);
        $this->assertTrue($case->involves_minor);
        $this->assertSame($before + 1, UserNotification::where('user_id', $guardian->id)->count());

        $this->actingAs($teen)->get('/support')->assertInertia(fn (Assert $p) => $p->where('cases.0.kind', 'Safeguarding'));
        $attention = collect(GuardianHome::build($guardian)['attention'])->pluck('title');
        $this->assertTrue($attention->contains(fn (string $t): bool => str_starts_with($t, 'Safety review open for')));
    }

    public function test_the_teen_and_guardian_see_the_same_consent_date_and_the_guardian_page_shows_oversight(): void
    {
        // E2E-52, E2E-54, E2E-55, E2E-56
        $teen = $this->demo('teen');
        $consent = GuardianConsent::where('minor_id', $teen->id)->firstOrFail();
        $date = $consent->consented_at?->format('j M Y');
        $this->assertSame($date, DataConsent::current($teen)?->granted_at?->format('j M Y'));
        $this->assertContains('Under 18 · guardian consent given '.$date, LearnerHome::build($teen)['hero']['badges']);

        $this->actingAs($this->demo('guardian'))->get('/my-children/'.$consent->id)->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('signedIn', true)->has('learner.sessions')->has('learner.team')->has('decided'));
    }

    public function test_legal_pages_have_no_blanks_and_help_is_public(): void
    {
        // WEB-003, WEB-007
        config(['launch.legal.support_email' => 'help@grassroots.test', 'launch.legal.information_officer_email' => null, 'launch.legal.hosting_region' => null, 'launch.legal.id_retention' => null]);
        $filled = Page::fillLegal('Officer: [Information Officer email]. Stored in [hosting region]. Deleted [retention period] after the check is complete. Ask [support email].');
        $this->assertStringNotContainsString('[', $filled);
        $this->assertStringContainsString('help@grassroots.test', $filled);
        $this->get('/help')->assertOk()->assertInertia(fn (Assert $p) => $p->component('public/help')->where('email', 'help@grassroots.test'));
    }

    public function test_corporates_get_the_corporate_licence_and_counts_read_naturally(): void
    {
        // E2E-07, E2E-05/08
        $org = Organisation::create(['name' => 'Test Metro', 'slug' => 'test-metro', 'type' => 'municipality', 'created_by' => $this->demo('admin')->id]);
        $this->assertSame('corporate', $org->fresh()?->licence);
        $this->assertSame('1 participant', Labels::plural(1, 'participant', 'participants'));
        $this->assertSame('3 participants', Labels::plural(3, 'participant', 'participants'));
    }

    public function test_the_restore_test_counts_only_this_databases_tables(): void
    {
        // E2E-25
        $count = Backups::tableCount(DB::connection());
        $this->assertGreaterThan(10, $count);
        $this->assertSame(count(DB::connection()->getSchemaBuilder()->getTableListing(null, false)), $count);
    }

    public function test_organisers_can_close_a_challenge_early_to_start_judging(): void
    {
        // E2E-41
        $challenge = Challenge::where('slug', 'demo-cash-free-spaza')->firstOrFail();
        $challenge->update(['closes_at' => now()->addWeek()]);
        $this->assertSame('open', $challenge->fresh()?->phase());
        $this->actingAs($this->demo('learner'))->post('/challenges/demo-cash-free-spaza/close')->assertForbidden();
        $this->actingAs($this->demo('partner'))->post('/challenges/demo-cash-free-spaza/close')->assertSessionHas('status', 'challenge-closed');
        $this->assertSame('judging', $challenge->fresh()?->phase());
        $this->actingAs($this->demo('partner'))->post('/challenges/demo-cash-free-spaza/close')->assertSessionHasErrors('close');
    }
}
