<?php

namespace Tests\Feature\Launch;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\CheckinSurvey;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Ecosystem\Pilot\PilotHealth;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\SessionLog;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Launch\Models\UatReport;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PilotCohortTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-02-08 09:00'));
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->partner = User::factory()->create();
    }

    private function cohort(): Cohort
    {
        $org = Organisation::create(['name' => 'Limpopo Hub', 'slug' => 'limpopo-hub', 'type' => OrganisationType::CommunityHub]);
        $org->members()->attach($this->partner->id, ['role' => 'admin']);
        $programme = Programme::create(['organisation_id' => $org->id, 'name' => 'Accelerate', 'slug' => 'accelerate']);

        return Cohort::create(['programme_id' => $programme->id, 'name' => 'Pilot 2027', 'invite_code' => 'PILOT001']);
    }

    public function test_the_pilot_health_report_counts_onboarding_activity_and_feedback(): void
    {
        $cohort = $this->cohort();
        $this->actingAs($this->partner)->put("/admin/pilot/cohorts/{$cohort->id}", ['pilot' => true])->assertForbidden();
        $this->actingAs($this->admin)->put("/admin/pilot/cohorts/{$cohort->id}", ['pilot' => true])->assertSessionHasNoErrors();
        $this->assertTrue($cohort->fresh()?->is_pilot);

        $joined = User::factory()->count(9)->create();
        foreach ($joined as $user) {
            $cohort->participants()->create(['user_id' => $user->id, 'name' => $user->name, 'status' => 'joined', 'invited_at' => now()->subWeek(), 'joined_at' => now()->subDays(5)]);
        }
        $cohort->participants()->create(['name' => 'Not yet', 'email' => 'later@example.test', 'status' => 'invited', 'invited_at' => now()->subWeek()]);
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $joined[0]->id]);
        $cohort->teams()->attach($team->id);
        DB::table('team_goals')->insert(['team_id' => $team->id, 'title' => '10 customers', 'metric' => 'customers', 'target' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $mentorship = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $this->admin->id, 'status' => 'active', 'started_at' => now()->subWeek()]);
        $meeting = Meeting::create(['team_id' => $team->id, 'mentorship_id' => $mentorship->id, 'booked_by' => $joined[0]->id, 'starts_at' => now()->subDays(2), 'minutes' => 45, 'status' => 'held', 'join_url' => 'https://meet.jit.si/lima', 'provider' => 'jitsi']);
        SessionLog::create(['meeting_id' => $meeting->id, 'team_id' => $team->id, 'mentor_id' => $this->admin->id, 'notes' => 'Good start']);
        DB::table('user_activity_days')->insert([['user_id' => $joined[0]->id, 'day' => today()->toDateString()], ['user_id' => $joined[1]->id, 'day' => today()->subDays(20)->toDateString()]]);
        CheckinSurvey::create(['user_id' => $joined[0]->id, 'day' => 7, 'score' => 10, 'hard' => 'Finding my mentor', 'answered_at' => now()]);
        CheckinSurvey::create(['user_id' => $joined[1]->id, 'day' => 7, 'score' => 4, 'answered_at' => now()]);
        UatReport::create(['user_id' => $joined[2]->id, 'page' => '/teams', 'title' => 'Slow', 'severity' => 'minor']);

        $h = PilotHealth::for($cohort);
        $this->assertSame([10, 9, 90, 1, 1, 1, 1, 2, 0, 1, true], [$h['invited'], $h['joined'], $h['joinedPercent'], $h['active7'], $h['teams'], $h['goals'], $h['sessions7'], $h['checkins'], $h['nps'], $h['open'], $h['onboarded']]);
        $this->assertSame('Finding my mentor', $h['comments'][0]['hard']);

        $this->artisan('pilot:weekly-report')->assertSuccessful();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->partner->id, 'title' => 'Pilot this week: Pilot 2027']);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id, 'title' => 'Pilot this week: Pilot 2027']);

        $this->actingAs($this->admin)->get('/admin/pilot')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/pilot')->has('pilots', 1)->where('checkins.answered', 2));
        $this->actingAs($this->admin)->get('/admin/pilot/export')->assertOk();
        $this->actingAs($this->partner)->get('/admin/pilot')->assertForbidden();
    }

    public function test_check_ins_open_at_day_7_and_30_and_can_be_answered_or_put_off(): void
    {
        $week = User::factory()->create(['created_at' => now()->subDays(7)->subHour()]);
        $month = User::factory()->create(['created_at' => now()->subDays(31)]);
        $old = User::factory()->create(['created_at' => now()->subDays(200)]);
        $fresh = User::factory()->create(['created_at' => now()->subDays(2)]);
        $this->artisan('checkins:send')->assertSuccessful();
        $this->artisan('checkins:send')->assertSuccessful();

        $this->assertSame([7], CheckinSurvey::where('user_id', $week->id)->pluck('day')->all());
        // Someone who joined a month ago is past the day-7 window, so only the day-30 check-in opens.
        $this->assertSame([30], CheckinSurvey::where('user_id', $month->id)->pluck('day')->all());
        $this->assertSame(0, CheckinSurvey::whereIn('user_id', [$old->id, $fresh->id, $this->admin->id])->count());
        $this->assertDatabaseHas('user_notifications', ['user_id' => $week->id, 'title' => 'How is your first week going?']);

        $this->actingAs($week)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('checkinDay', 7));
        $survey = CheckinSurvey::where('user_id', $week->id)->sole();
        $this->actingAs($month)->post("/check-in/{$survey->id}", ['score' => 9])->assertNotFound();
        $this->actingAs($week)->post("/check-in/{$survey->id}", ['score' => 11])->assertSessionHasErrors('score');
        $this->actingAs($week)->post("/check-in/{$survey->id}", ['score' => 9, 'wish' => 'WhatsApp reminders'])->assertRedirect('/dashboard');
        $this->assertSame(9, $survey->fresh()?->score);
        $this->actingAs($week)->get('/check-in')->assertInertia(fn (Assert $page) => $page->component('checkin')->where('survey', null));

        $monthSurvey = CheckinSurvey::where('user_id', $month->id)->where('day', 30)->sole();
        $this->actingAs($month)->post("/check-in/{$monthSurvey->id}", ['dismiss' => true])->assertRedirect('/dashboard');
        $this->assertNotNull($monthSurvey->fresh()?->dismissed_at);
        $this->actingAs($month)->get('/check-in')->assertInertia(fn (Assert $page) => $page->where('survey', null));
    }
}
