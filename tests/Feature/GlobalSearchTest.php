<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ventures\Models\Idea;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** S67 Global search: a person's own ideas for everyone; people only for staff. */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_people_are_found_by_staff_only_and_own_ideas_by_their_owner(): void
    {
        $owner = User::factory()->create(['name' => 'Zanele Owner']);
        $owner->assignRole('student');
        Idea::forceCreate(['owner_id' => $owner->id, 'title' => 'Spaza van share', 'teaser' => 'Shared deliveries', 'body' => str_repeat('Detail ', 40), 'status' => 'draft', 'slug' => 'spaza-van-share', 'sector' => 'agriculture', 'deal' => 'sale']);

        $groups = fn ($response) => collect($response->json('results'))->pluck('group')->unique()->values()->all();

        $mine = $this->actingAs($owner)->getJson('/search?q=spaza')->assertOk();
        $this->assertContains('My ideas', $groups($mine));
        $this->assertSame('/ideas/spaza-van-share', collect($mine->json('results'))->firstWhere('group', 'My ideas')['href']);

        $someone = User::factory()->create();
        $someone->assignRole('student');
        $this->assertNotContains('People (staff)', $groups($this->actingAs($someone)->getJson('/search?q=Zanele')));
        $this->assertNotContains('My ideas', $groups($this->actingAs($someone)->getJson('/search?q=spaza')));

        $staff = User::factory()->create();
        $staff->assignRole('admin');
        $found = $this->actingAs($staff)->getJson('/search?q=Zanele')->assertOk();
        $this->assertContains('People (staff)', $groups($found));
    }
}
