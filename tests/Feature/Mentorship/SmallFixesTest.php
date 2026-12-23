<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Support\CalendarLinks;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** S46 Small items from the 23 Dec minutes: how long a mentor supports a team, and sessions into Google/Outlook/phone calendars. */
class SmallFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_offer_says_for_how_long_the_mentor_supports_a_team(): void
    {
        $this->seed(RolesSeeder::class);
        $mentor = User::factory()->create();
        $mentor->assignRole('mentor');
        $this->actingAs($mentor)->put(route('mentorship.offer.save'), ['kind' => 'adviser', 'hours_per_month' => 4, 'support_months' => 6, 'ask' => 'none', 'publish' => true])
            ->assertSessionHasNoErrors();
        $offer = MentorOffer::where('mentor_id', $mentor->id)->firstOrFail();
        $this->assertSame(6, $offer->support_months);
        $this->assertSame(6, $offer->terms()['supportMonths']);
        $this->assertStringContainsString('4 hours a month for 6 months', $offer->summary());
        $this->actingAs($mentor)->put(route('mentorship.offer.save'), ['kind' => 'adviser', 'hours_per_month' => 4, 'support_months' => 99, 'ask' => 'none'])
            ->assertSessionHasErrors('support_months');
    }

    public function test_a_session_goes_into_google_outlook_or_a_phone_calendar(): void
    {
        $lead = User::factory()->create();
        $mentor = User::factory()->create();
        $team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $lead->id, 'invite_code' => 'SOLAR1']);
        $team->members()->attach($lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $m = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'started_at' => now()]);
        $meeting = Meeting::create(['team_id' => $team->id, 'mentorship_id' => $m->id, 'booked_by' => $lead->id, 'starts_at' => Carbon::parse('2027-03-02 16:00', 'Africa/Johannesburg'),
            'minutes' => 45, 'join_url' => 'https://meet.jit.si/solarcool-1', 'provider' => 'jitsi', 'status' => 'scheduled', 'agenda' => 'Pricing']);

        $links = CalendarLinks::for($meeting);
        $this->assertStringContainsString('dates=20270302T140000Z%2F20270302T144500Z', $links['google']);
        $this->assertStringStartsWith('https://outlook.live.com/calendar/0/deeplink/compose?', $links['outlook']);
        $this->assertStringContainsString('startdt=2027-03-02T14%3A00%3A00Z', $links['office']);

        $ics = $this->actingAs($lead)->get($links['ics']);
        $ics->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertStringContainsString("DTSTART:20270302T140000Z\r\nDTEND:20270302T144500Z", (string) $ics->getContent());
        $this->assertStringContainsString('SUMMARY:Mentoring: SolarCool', (string) $ics->getContent());
        $this->actingAs(User::factory()->create())->get($links['ics'])->assertForbidden();
    }
}
