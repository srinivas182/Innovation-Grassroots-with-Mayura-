<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\EventRegistration;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Mentorship\Models\AdvisorAgreement;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ConflictCheck;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

class ChaptersHubsAdvisorsTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_referral_links_credit_ambassadors_and_the_institution_sees_participation(): void
    {
        $admin = User::factory()->create();
        $chapter = Organisation::create(['name' => 'Wits Enactus', 'slug' => 'wits-enactus', 'type' => 'campus_chapter', 'verified_at' => now()]);
        $chapter->members()->attach($admin->id, ['role' => 'admin']);
        $ambassador = User::factory()->create(['name' => 'Naledi Mokoena', 'email' => 'naledi@example.co.za']);

        $this->actingAs($ambassador)->get('/organisations/wits-enactus/chapter')->assertForbidden();
        $this->actingAs($admin)->post(route('ecosystem.chapter.ambassadors', $chapter), ['email' => 'nobody@example.co.za'])->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('ecosystem.chapter.ambassadors', $chapter), ['email' => 'naledi@example.co.za'])->assertSessionHasNoErrors();
        $code = ReferralCode::firstOrFail();
        $this->assertTrue($ambassador->fresh()?->hasRole('campus_ambassador'));
        $this->actingAs($ambassador)->get('/organisations/wits-enactus/chapter')->assertInertia(fn ($p) => $p->where('myLink', url('/r/'.$code->code))->where('isAdmin', false));
        // Their Organisations list sends them to the chapter page, not the admin dashboard they cannot open.
        $this->actingAs($ambassador)->get('/organisations')->assertInertia(fn ($p) => $p->where('organisations.0.href', '/organisations/wits-enactus/chapter'));
        $this->actingAs($admin)->get('/organisations')->assertInertia(fn ($p) => $p->where('organisations.0.href', '/organisations/wits-enactus'));
        auth()->logout();

        // Sign up through the link.
        $this->get('/r/'.$code->code)->assertRedirect('/register')->assertCookie(ReferralCode::COOKIE);
        $this->withCookie(ReferralCode::COOKIE, $code->code)->post('/register', [
            'name' => 'Sipho Dube', 'email' => 'sipho@example.co.za', 'mobile' => '0821234567', 'date_of_birth' => now()->subYears(20)->toDateString(),
            'password' => 'Str0ng!Passw0rd#2027', 'password_confirmation' => 'Str0ng!Passw0rd#2027', 'roles' => ['student'], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(),
        ])->assertRedirect();
        $sipho = User::where('email', 'sipho@example.co.za')->firstOrFail();
        $this->assertSame([$ambassador->id, $chapter->id], [$sipho->referred_by, $sipho->referred_organisation_id]);
        $sipho->forceFill(['mobile_verified_at' => now()])->save();

        $course = Course::create(['slug' => 'c', 'title' => 'C', 'track' => 'foundation', 'level' => 'beginner', 'language' => 'en', 'minutes' => 5, 'position' => 1, 'published_at' => now()]);
        Enrollment::create(['user_id' => $sipho->id, 'course_id' => $course->id, 'completed_at' => now()]);
        $event = Event::create(['organisation_id' => $chapter->id, 'title' => 'Pitch night', 'slug' => 'pitch-night', 'kind' => 'meetup', 'description' => 'x',
            'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHours(2), 'online' => true, 'published_at' => now()]);
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $sipho->id, 'status' => 'registered', 'attended_at' => now()]);

        $this->actingAs($admin)->get('/organisations/wits-enactus/chapter')->assertInertia(fn ($p) => $p->component('organisations/chapter')
            ->where('leaderboard.0.name', 'Naledi Mokoena')->where('leaderboard.0.points', 18)->where('leaderboard.0.badges', ['First sign-up'])
            ->where('participation.0.signups', 3)->where('participation.0.coursesCompleted', 1)->where('participation.0.eventsAttended', 1));
        $csv = $this->actingAs($admin)->get('/organisations/wits-enactus/participation.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Month,Sign-ups,Verified', $csv);
        $this->assertStringNotContainsString('Sipho', $csv);
    }

    public function test_hub_staff_start_accounts_and_never_see_or_set_a_password(): void
    {
        $staff = User::factory()->create();
        $hub = Organisation::create(['name' => 'Soweto Digital Hub', 'slug' => 'soweto-hub', 'type' => 'community_hub', 'province' => 'gauteng', 'verified_at' => now()]);
        $hub->members()->attach($staff->id, ['role' => 'admin']);

        $this->actingAs($staff)->post(route('ecosystem.hub.store', $hub), ['name' => 'Thabo Nkosi', 'mobile' => '082 555 1234', 'date_of_birth' => '2003-04-01',
            'province' => 'gauteng', 'role' => 'founder'])->assertSessionHasErrors('consent');
        $response = $this->actingAs($staff)->post(route('ecosystem.hub.store', $hub), ['name' => 'Thabo Nkosi', 'mobile' => '082 555 1234',
            'date_of_birth' => '2003-04-01', 'province' => 'gauteng', 'role' => 'founder', 'consent' => true, 'password' => 'Hub-chosen-1!'])->assertSessionHasNoErrors();

        $thabo = User::where('mobile', '+27825551234')->firstOrFail();
        $this->assertSame([$staff->id, $hub->id], [$thabo->assisted_by, $thabo->assisted_organisation_id]);
        $this->assertStringEndsWith('@assisted.invalid', $thabo->email);
        $this->assertFalse(Hash::check('Hub-chosen-1!', $thabo->password));
        $this->assertNull($thabo->password_set_at);

        // The link goes to Thabo's phone only; the hub page never shows it.
        $sent = app(FakeMessaging::class)->sentTo('+27825551234');
        $this->assertCount(1, $sent);
        $link = (string) json_decode($sent[0]['body'], true)['link'];
        $this->assertStringContainsString('/welcome/'.$thabo->id.'?expires=', $link);
        $page = $this->actingAs($staff)->get('/organisations/soweto-hub/assist')->assertInertia(fn ($p) => $p->where('assisted.0.done', false));
        $this->assertStringNotContainsString('/welcome/', (string) $page->getContent());
        $this->assertStringNotContainsString('signature', json_encode($page->viewData('page')['props']) ?: '');

        auth()->logout();
        $this->get('/welcome/'.$thabo->id)->assertForbidden();
        $this->get($link)->assertInertia(fn ($p) => $p->component('auth/welcome')->where('name', 'Thabo'));
        $this->post($link, ['password' => 'Thab0s-Own!Pass#9', 'password_confirmation' => 'Thab0s-Own!Pass#9', 'accept_terms' => true, 'accept_data' => true])->assertRedirect('/dashboard');
        $thabo->refresh();
        $this->assertTrue(Hash::check('Thab0s-Own!Pass#9', $thabo->password));
        $this->assertNotNull($thabo->password_set_at);
        $this->assertNotNull($thabo->mobile_verified_at);
        $this->assertAuthenticatedAs($thabo);

        // The link works once; it expires after 72 hours.
        auth()->logout();
        $this->get($link)->assertRedirect(route('login'));
        $this->actingAs($staff)->post(route('ecosystem.hub.resend', [$hub, $thabo]))->assertForbidden();
        $this->actingAs($staff)->post(route('ecosystem.hub.store', $hub), ['name' => 'Lerato Zulu', 'mobile' => '082 555 9999',
            'date_of_birth' => '2001-02-03', 'province' => 'gauteng', 'role' => 'student', 'consent' => true])->assertSessionHasNoErrors();
        $late = (string) json_decode(app(FakeMessaging::class)->sentTo('+27825559999')[0]['body'], true)['link'];
        auth()->logout();
        $this->travel(73)->hours();
        $this->get($late)->assertForbidden();
    }

    public function test_advisory_shares_become_a_declared_conflict_that_blocks_pitch_approval(): void
    {
        $founder = User::factory()->create(['mobile' => '+27821110000', 'mobile_verified_at' => now()]);
        $founder->assignRole('founder');
        $mentor = User::factory()->create(['mobile' => '+27822220000', 'mobile_verified_at' => now(), 'verified_at' => now()]);
        $mentor->assignRole('mentor');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($founder->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]);
        $venture = Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'team_project', 'name' => 'Lima Water', 'slug' => 'lima-water', 'stage' => 'pilot', 'status' => 'draft']);
        Pitch::create(['venture_id' => $venture->id, 'status' => 'ready']);

        $this->actingAs($founder)->post(route('mentorship.advisor.propose', $venture), ['equity_percent' => 1, 'hours_per_month' => 4, 'term_months' => 12])->assertForbidden();
        $this->actingAs($mentor)->post(route('mentorship.advisor.propose', $venture), ['equity_percent' => 1.5, 'hours_per_month' => 4, 'term_months' => 12])->assertRedirect();
        $document = LegalDocument::firstOrFail();
        $this->assertStringContainsString('Advisory shares: 1.5%', $document->body);
        $this->assertNull(ConflictCheck::declared($mentor, $venture));

        foreach ([[$mentor, '+27822220000'], [$founder, '+27821110000']] as [$person, $mobile]) {
            $this->actingAs($person)->post(route('investing.sign-code'), ['channel' => 'sms']);
            $sent = app(FakeMessaging::class)->sentTo($mobile);
            preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);
            $this->actingAs($person)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();
        }
        $this->assertSame('signed', AdvisorAgreement::firstOrFail()->status);
        $this->assertSame('Financial interest or shareholding', ConflictCheck::declared($mentor, $venture));
        $this->actingAs($mentor)->post(route('ventures.approval.approve', $venture), ['no_conflict' => true, 'note' => str_repeat('A careful, coachable team. ', 3)])->assertSessionHasErrors('no_conflict');
        $this->assertSame(0, OneTimeCode::whereNull('consumed_at')->where('purpose', 'sign')->count());
    }
}
