<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Models\Industry;
use App\Modules\Identity\Support\Industries;
use App\Support\Labels;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S25 Part A HQ runs the industries list; old sector slugs keep working. */
class IndustriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_the_list_starts_with_common_industries_and_keeps_old_slugs(): void
    {
        $this->assertGreaterThanOrEqual(30, count(Industries::slugs()));
        foreach (array_keys(Industries::FALLBACK) as $old) {
            $this->assertContains($old, Industries::slugs());
        }
        $this->assertSame('Water and sanitation', Labels::of('water_sanitation'));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('industryLabels.water_sanitation', 'Water and sanitation'));
    }

    public function test_staff_add_rename_hide_and_order_industries(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs(User::factory()->create())->get('/admin/industries')->assertForbidden();

        $this->actingAs($staff)->get('/admin/industries')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/industries'));
        $this->actingAs($staff)->post('/admin/industries', ['name' => 'Aquaculture & fish farming'])->assertSessionHasNoErrors();
        $new = Industry::where('name', 'Aquaculture & fish farming')->firstOrFail();
        $this->assertSame('aquaculture_fish_farming', $new->slug);
        $this->assertContains('aquaculture_fish_farming', Industries::slugs());
        $this->actingAs($staff)->post('/admin/industries', ['name' => 'Aquaculture & fish farming'])->assertSessionHasErrors('name');

        $this->actingAs($staff)->patch("/admin/industries/{$new->id}", ['name' => 'Aquaculture'])->assertSessionHasNoErrors();
        $this->assertSame('aquaculture_fish_farming', $new->fresh()?->slug);
        $this->assertSame('Aquaculture', Industries::label('aquaculture_fish_farming'));

        $this->actingAs($staff)->patch("/admin/industries/{$new->id}", ['active' => false]);
        $this->assertNotContains('aquaculture_fish_farming', Industries::slugs());
        $this->assertSame('Aquaculture', Industries::label('aquaculture_fish_farming'));

        $first = Industry::orderBy('sort')->firstOrFail();
        $second = Industry::orderBy('sort')->skip(1)->firstOrFail();
        $this->actingAs($staff)->patch("/admin/industries/{$second->id}", ['move' => 'up']);
        $this->assertSame($second->slug, Industries::slugs()[0]);
        $this->assertSame($first->slug, Industries::slugs()[1]);
    }
}
