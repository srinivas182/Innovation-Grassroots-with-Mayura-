<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Platform\Achievements\Achievement;
use App\Modules\Platform\Achievements\Achievements;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** S22.5 Process certificates (programme completion, verification, once only) and Admin → Reports. */
class ReportsAndCertificatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_organisations_mark_programme_completion_and_each_person_gets_one_certificate(): void
    {
        $admin = User::factory()->create();
        $org = Organisation::create(['name' => 'Soweto Maker Lab', 'slug' => 'soweto-maker-lab', 'type' => 'maker_space', 'verified_at' => now()]);
        $org->members()->attach($admin->id, ['role' => 'admin']);
        $programme = Programme::create(['organisation_id' => $org->id, 'name' => 'Hardware Bootcamp', 'slug' => 'hardware-bootcamp']);
        $cohort = Cohort::create(['programme_id' => $programme->id, 'name' => 'March 2027', 'invite_code' => 'HWBC2027']);
        $learner = User::factory()->create(['name' => 'Thabo Mokoena']);
        $id = DB::table('cohort_participants')->insertGetId(['cohort_id' => $cohort->id, 'user_id' => $learner->id, 'name' => 'Thabo Mokoena', 'status' => 'joined']);
        $invited = DB::table('cohort_participants')->insertGetId(['cohort_id' => $cohort->id, 'user_id' => null, 'name' => 'No account', 'status' => 'invited']);

        $this->actingAs($learner)->post("/cohorts/{$cohort->id}/complete", ['participants' => [$id]])->assertForbidden();
        $this->actingAs($admin)->post("/cohorts/{$cohort->id}/complete", ['participants' => [$id, $invited]])->assertSessionHas('status', '1 certificates issued.');
        $this->actingAs($admin)->post("/cohorts/{$cohort->id}/complete", ['participants' => [$id]]);
        $achievement = Achievement::sole();
        $this->assertSame(['programme_completion', 'Completed Hardware Bootcamp (March 2027)', 'Soweto Maker Lab'], [$achievement->type, $achievement->title, $achievement->issuer]);
        $this->assertNotNull(DB::table('cohort_participants')->where('id', $id)->value('completed_at'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $learner->id, 'title' => 'New certificate: Completed Hardware Bootcamp (March 2027)']);

        $this->get('/certificates/'.$achievement->code)->assertInertia(fn ($p) => $p->where('certificate.course', 'Completed Hardware Bootcamp (March 2027)')->where('certificate.revoked', false));
        $achievement->update(['revoked_at' => now()]);
        $this->get('/certificates/'.$achievement->code)->assertInertia(fn ($p) => $p->where('certificate.revoked', true));
        $this->get('/certificates/GE-NONE-NONE')->assertInertia(fn ($p) => $p->where('certificate', null));
    }

    public function test_issuing_twice_for_the_same_subject_returns_the_same_certificate(): void
    {
        $user = User::factory()->create();
        $org = Organisation::create(['name' => 'Org', 'slug' => 'org', 'type' => 'incubator']);
        $a = Achievements::issue($user, 'challenge_winner', 'Winner: Water', 'Org', $org);
        $b = Achievements::issue($user, 'challenge_winner', 'Winner: Water', 'Org', $org);
        $this->assertSame($a->id, $b->id);
        $this->assertMatchesRegularExpression('/^GE-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $a->code);
    }

    public function test_reports_page_lists_every_report_for_staff_only(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->get('/admin/reports')->assertOk()->assertInertia(fn ($p) => $p->component('admin/reports')
            ->has('groups', 4)->where('groups.0.reports.0.title', 'Demographics of innovators and mentors')->has('certificates', 11));
        $member = User::factory()->create();
        $member->assignRole('student');
        $this->actingAs($member)->get('/admin/reports')->assertForbidden();
    }
}
