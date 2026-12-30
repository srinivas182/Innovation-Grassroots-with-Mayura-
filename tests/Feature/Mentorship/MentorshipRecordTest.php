<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Home\ActionInbox;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRecord;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\RecordSignature;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S42–S43 The signed evidence pack: click-to-sign by both sides, and the Mentorship Record PDF with a QR check. */
class MentorshipRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $lead;

    private User $mentor;

    private Team $team;

    private Mentorship $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        $this->lead = User::factory()->create(['name' => 'Thandi']);
        $this->mentor = User::factory()->create(['name' => 'Sipho']);
        $this->team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $this->lead->id, 'invite_code' => 'SOLAR1']);
        $this->team->members()->attach($this->lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->m = Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()->subMonths(2)]);
        Meeting::create(['team_id' => $this->team->id, 'mentorship_id' => $this->m->id, 'booked_by' => $this->lead->id, 'starts_at' => '2027-02-10 16:00', 'minutes' => 60,
            'join_url' => 'https://meet.jit.si/x', 'provider' => 'jitsi', 'status' => 'completed']);
        $p = PlanMilestone::create(['team_id' => $this->team->id, 'title' => 'First prototype', 'status' => 'done', 'position' => 1,
            'team_signed_by' => $this->lead->id, 'team_signed_at' => now(), 'mentor_signed_by' => $this->mentor->id, 'mentor_signed_at' => now()]);
        TeamPlan::create(['team_id' => $this->team->id, 'team_signed_by' => $this->lead->id, 'team_signed_at' => now(), 'mentor_signed_by' => $this->mentor->id, 'mentor_signed_at' => now()]);
    }

    public function test_both_sides_click_to_sign_and_a_changed_statement_asks_again(): void
    {
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record')->assertInertia(fn (Assert $p) => $p->component('workspace/record')
            ->where('side', 'team')->where('items.0.key', 'agreement')->where('items.0.complete', false)->where('items.1.key', 'plan')->where('items.1.complete', true)
            ->where('items.2.title', 'First prototype')->where('items.5.key', 'hours:2027-02'));
        $this->assertContains('record-'.$this->m->id, array_column(ActionInbox::for($this->lead, 'student'), 'key'));

        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/record/sign', ['item' => 'hours:2027-02'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/record/sign', ['item' => 'hours:2027-02', 'confirm' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->post('/teams/solarcool/workspace/record/sign', ['item' => 'hours:2027-02', 'confirm' => true]);
        $this->assertSame(2, RecordSignature::where('item', 'hours:2027-02')->count());
        $this->assertStringContainsString('1 session, 1 hour', (string) RecordSignature::where('side', 'team')->value('statement'));
        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/record/sign', ['item' => 'plan', 'confirm' => true])->assertNotFound();

        // A session added to a signed month changes the statement: both must sign again.
        Meeting::create(['team_id' => $this->team->id, 'mentorship_id' => $this->m->id, 'booked_by' => $this->lead->id, 'starts_at' => '2027-02-20 16:00', 'minutes' => 30,
            'join_url' => 'https://meet.jit.si/y', 'provider' => 'jitsi', 'status' => 'completed']);
        $this->actingAs($this->mentor)->get('/teams/solarcool/workspace/record')->assertInertia(fn (Assert $p) => $p
            ->where('items.5.complete', false)->where('items.5.note', 'Changed since it was signed: sign again.')->where('items.5.mentor.current', false));
    }

    public function test_the_record_pdf_has_a_code_anyone_can_check_without_private_details(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->post('/teams/solarcool/workspace/record/issue')->assertForbidden();
        $response = $this->actingAs($this->mentor)->post('/teams/solarcool/workspace/record/issue');
        $record = MentorshipRecord::firstOrFail();
        $response->assertRedirect('/teams/solarcool/workspace/record/'.$record->code);
        // Retest 28 Dec: from the page (an Inertia request) the browser is told to open the file itself.
        $this->actingAs($this->mentor)->withHeaders(['X-Inertia' => 'true'])->post('/teams/solarcool/workspace/record/issue')
            ->assertStatus(409)->assertHeader('X-Inertia-Location');
        $this->flushHeaders();
        $this->assertNotNull($record->document_id);
        $pdf = $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record/'.$record->code);
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->streamedContent());
        $this->assertSame(1, $record->summary['sessions']);

        $this->get('/records/'.$record->code)->assertOk()->assertInertia(fn (Assert $p) => $p->component('records/check')
            ->where('record.team', 'SolarCool')->where('record.mentor', 'Sipho')->where('record.milestones', 1)->missing('record.money'));
        $this->get('/records/NOTAREAL1')->assertInertia(fn (Assert $p) => $p->where('record', null));
    }

    public function test_journey_steps_need_both_sides_and_then_everyone_gets_a_certificate(): void
    {
        $venture = Venture::create(['team_id' => $this->team->id, 'created_by' => $this->lead->id, 'kind' => 'team_project', 'name' => 'SolarCool', 'slug' => 'solarcool-v', 'stage' => 'prototype', 'status' => 'draft']);
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record')->assertInertia(fn (Assert $p) => $p
            ->where('items.3.key', 'confirm:prototype')->where('items.3.signable', false)->where('items.3.note', 'Waiting for the team to add its working prototype here on the Record tab.'));
        PrototypeEvidence::create(['venture_id' => $venture->id, 'created_by' => $this->lead->id, 'level' => 3, 'users_tested' => 12, 'summary' => 'Fridge runs on solar for a week.']);

        $this->actingAs($this->lead)->post('/teams/solarcool/workspace/record/sign', ['item' => 'confirm:prototype', 'confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame(0, Achievement::where('type', 'prototype_complete')->count());
        $this->actingAs($this->mentor)->post('/teams/solarcool/workspace/record/sign', ['item' => 'confirm:prototype', 'confirm' => true]);
        $this->assertSame(2, Achievement::where('type', 'prototype_complete')->count());

        // A milestone done by both gives everyone a milestone certificate.
        $p = PlanMilestone::create(['team_id' => $this->team->id, 'title' => 'Pilot at school', 'status' => 'review', 'position' => 2, 'team_signed_by' => $this->lead->id, 'team_signed_at' => now()]);
        $this->actingAs($this->mentor)->post("/teams/solarcool/workspace/plan/{$p->id}/review", ['decision' => 'approve']);
        $this->assertSame(2, Achievement::where('type', 'milestone_done')->where('subject_id', $p->id)->count());
        $this->actingAs($this->lead)->get('/teams/solarcool/workspace/record')->assertInertia(fn (Assert $page) => $page->has('certificates', 4));
    }
}
