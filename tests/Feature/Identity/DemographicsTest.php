<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Cohort;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Programme;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\Demographic;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\Demographics;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Platform\Governance\PopiaRequests;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** S22.1 Optional demographics with their own consent, and the totals-only report. */
class DemographicsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function person(string $role, array $attrs = []): User
    {
        $user = User::factory()->create(['mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(22)] + $attrs);
        $user->assignRole($role);

        return $user;
    }

    public function test_answers_need_their_own_consent_and_withdrawal_deletes_them(): void
    {
        $user = $this->person(Role::Student->value);
        $this->actingAs($user)->get('/settings/about-you')->assertOk();

        $this->actingAs($user)->put('/settings/about-you', ['gender' => 'woman'])->assertSessionHasErrors('consent');
        $this->assertDatabaseCount('demographics', 0);

        $this->actingAs($user)->put('/settings/about-you', [
            'consent' => true, 'gender' => 'woman', 'disability' => 'yes', 'disability_types' => ['hearing', 'nonsense'], 'population_group' => 'african',
        ])->assertSessionHasErrors('disability_types.1');

        $this->actingAs($user)->put('/settings/about-you', [
            'consent' => true, 'gender' => 'woman', 'disability' => 'yes', 'disability_types' => ['hearing'], 'population_group' => 'african',
        ])->assertSessionHasNoErrors();
        $row = Demographic::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(['hearing'], $row->disability_types);
        $this->assertTrue(Consents::hasAccepted($user, Demographics::PURPOSE));

        // The audit log records the change but never the answers.
        $audit = DB::table('audit_events')->where('action', 'demographics.updated')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('african', json_encode($audit));

        $this->actingAs($user)->delete('/settings/about-you')->assertRedirect();
        $this->assertDatabaseCount('demographics', 0);
        $this->assertFalse(Consents::hasAccepted($user, Demographics::PURPOSE));
    }

    public function test_disability_types_are_dropped_unless_disability_is_yes(): void
    {
        $user = $this->person(Role::Founder->value);
        Demographics::save($user, ['disability' => 'no', 'disability_types' => ['sight']]);
        $this->assertNull(Demographic::where('user_id', $user->id)->value('disability_types'));
    }

    public function test_report_shows_totals_and_hides_small_groups(): void
    {
        foreach (range(1, 6) as $i) {
            Demographics::save($this->person(Role::Student->value), ['gender' => 'woman', 'population_group' => 'african']);
        }
        Demographics::save($this->person(Role::Founder->value), ['gender' => 'man']);
        $this->person(Role::Mentor->value, ['date_of_birth' => now()->subYears(52)]);

        $report = DemographicsReport::build([]);
        $this->assertSame(7, $report['innovators']['total']);
        $gender = collect($report['innovators']['dimensions']['gender']['rows'])->keyBy('label');
        $this->assertSame(6, $gender['Woman']['count']);
        $this->assertSame('under 5', $gender['Man']['count']);
        $this->assertNull($gender['Man']['percent']);
        $this->assertSame('under 5', $report['mentors']['total']);
        $age = collect($report['innovators']['dimensions']['age']['rows'])->keyBy('label');
        $this->assertSame(7, $age['18–24']['count']);
    }

    public function test_staff_see_the_report_others_do_not_and_organisations_see_only_their_people(): void
    {
        $admin = $this->person(Role::Admin->value);
        $student = $this->person(Role::Student->value);
        $this->actingAs($admin)->get('/admin/reports/demographics')->assertOk();
        $this->actingAs($admin)->get('/admin/reports/demographics.xlsx')->assertOk();
        $this->actingAs($student)->get('/admin/reports/demographics')->assertForbidden();

        $orgAdmin = $this->person(Role::OrganisationAdmin->value);
        $org = Organisation::create(['name' => 'Maker Lab', 'slug' => 'maker-lab', 'type' => OrganisationType::MakerSpace]);
        $org->members()->attach($orgAdmin->id, ['role' => 'admin']);
        $other = Organisation::create(['name' => 'Other', 'slug' => 'other', 'type' => OrganisationType::Incubator]);
        $programme = Programme::create(['organisation_id' => $org->id, 'name' => 'Build', 'slug' => 'build']);
        $cohort = Cohort::create(['programme_id' => $programme->id, 'name' => 'C1', 'invite_code' => 'ABCD1234']);
        foreach (range(1, 5) as $i) {
            $p = $this->person(Role::Student->value);
            DB::table('cohort_participants')->insert(['cohort_id' => $cohort->id, 'user_id' => $p->id, 'name' => $p->name, 'status' => 'joined']);
        }

        $this->actingAs($orgAdmin)->get('/organisations/maker-lab/demographics')
            ->assertOk()->assertInertia(fn ($page) => $page->where('report.innovators.total', 5)->where('scope.slug', 'maker-lab'));
        $this->actingAs($orgAdmin)->get('/organisations/other/demographics')->assertForbidden();
        $this->actingAs($orgAdmin)->get('/admin/reports/demographics.xlsx?scope=maker-lab')->assertOk();
        $this->actingAs($orgAdmin)->get('/admin/reports/demographics.xlsx?scope=other')->assertForbidden();
        $this->assertTrue(OrganisationType::MakerSpace->assistsSignUps());
        $this->assertFalse($other->type->assistsSignUps());
    }

    public function test_popia_export_includes_and_deletion_removes_demographics(): void
    {
        $user = $this->person(Role::Student->value);
        Demographics::save($user, ['gender' => 'woman']);
        $this->assertArrayHasKey('demographics', PopiaRequests::TABLES);
        app(PopiaRequests::class)->anonymise($user);
        $this->assertDatabaseCount('demographics', 0);
    }
}
