<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Support\Demographics;
use App\Modules\Identity\Support\DemographicsReport;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S23.4 B-BBEE for reporting only: categories from the consented answers, and the optional B-BBEE profile of ventures. */
class BbbeeReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function venture(User $founder, string $name): Venture
    {
        return Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => $name, 'slug' => str($name)->slug()->value(), 'stage' => 'pilot', 'status' => 'draft']);
    }

    public function test_founders_give_an_optional_bbbee_profile_that_is_never_public(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $venture = $this->venture($founder, 'Kasi Solar');
        $base = ['name' => 'Kasi Solar', 'stage' => 'pilot', 'sector' => 'energy', 'province' => 'gauteng'];

        $this->actingAs($founder)->patch('/ventures/kasi-solar', $base + ['bbbee_level' => '9'])->assertSessionHasErrors('bbbee_level');
        $this->actingAs($founder)->patch('/ventures/kasi-solar', $base + ['black_ownership' => 51, 'black_women_ownership' => 60])->assertSessionHasErrors('black_women_ownership');
        $this->actingAs($founder)->patch('/ventures/kasi-solar', $base + ['bbbee_level' => '1', 'black_ownership' => 100, 'black_women_ownership' => 51, 'black_youth_ownership' => 30])
            ->assertSessionHasNoErrors();
        $venture->refresh();
        $this->assertSame(['1', 100.0, 51.0, 30.0], [$venture->bbbee_level, $venture->black_ownership, $venture->black_women_ownership, $venture->black_youth_ownership]);
        // Leaving them out keeps the venture valid.
        $this->actingAs($founder)->patch('/ventures/kasi-solar', $base)->assertSessionHasNoErrors();
    }

    public function test_the_ventures_report_counts_levels_and_ownership_bands_with_small_groups_hidden(): void
    {
        $founder = User::factory()->create();
        foreach (range(1, 6) as $i) {
            $this->venture($founder, "Level one {$i}")->update(['bbbee_level' => '1', 'black_ownership' => 100]);
        }
        $this->venture($founder, 'Level four')->update(['bbbee_level' => '4', 'black_ownership' => 30]);
        $this->venture($founder, 'Unknown');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($founder)->get('/admin/reports/bbbee')->assertForbidden();
        $this->actingAs($admin)->get('/admin/reports/bbbee')->assertOk()->assertInertia(fn ($page) => $page->component('admin/bbbee')
            ->where('report.total', 8)->where('report.given', 7)
            ->where('report.dimensions.level.rows', fn ($rows) => collect($rows)->firstWhere('label', 'Level 1')['count'] === 6
                && collect($rows)->firstWhere('label', 'Level 4')['count'] === 'under 5')
            ->where('report.dimensions.black_ownership.rows', fn ($rows) => collect($rows)->firstWhere('label', '51% or more')['count'] === 6));
        $this->actingAs($admin)->get('/admin/reports/bbbee.xlsx')->assertOk();
        $this->actingAs($admin)->get('/admin/reports')->assertInertia(fn ($page) => $page->where('groups', fn ($groups) => str_contains(json_encode($groups), 'B-BBEE profile of ventures')));
    }

    public function test_bbbee_categories_come_from_the_consented_answers(): void
    {
        $people = collect(range(1, 6))->map(function (int $i): User {
            $u = User::factory()->create(['date_of_birth' => now()->subYears(20 + $i)]);
            $u->assignRole(Role::Student->value);
            Demographics::save($u, ['gender' => 'woman', 'disability' => $i === 1 ? 'yes' : 'no', 'population_group' => $i <= 5 ? 'african' : 'white']);

            return $u;
        });
        $report = DemographicsReport::forUserIds($people->pluck('id'), 'Test group');
        $rows = collect($report['dimensions']['bbbee']['rows'])->keyBy('label');
        $this->assertSame(5, $rows['Black people']['count']);
        $this->assertSame(5, $rows['Black women']['count']);
        $this->assertSame(5, $rows['Black youth (18–35)']['count']);
        $this->assertSame('under 5', $rows['Black people with disabilities']['count']);
    }
}
