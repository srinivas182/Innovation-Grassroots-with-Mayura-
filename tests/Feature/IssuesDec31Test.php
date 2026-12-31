<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S64 Mohit's issues of 31 Dec: required venture details and documents, and staff pointed to the HQ queue. */
class IssuesDec31Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_stage_sector_and_province_are_required(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('student');
        $this->actingAs($founder)->post(route('ventures.store'), ['kind' => 'team_project', 'name' => 'Kasi Jobs', 'stage' => 'idea'])
            ->assertSessionHasErrors(['sector', 'province']);
        $this->actingAs($founder)->post(route('ventures.store'), ['kind' => 'team_project', 'name' => 'Kasi Jobs', 'sector' => 'agriculture', 'province' => 'gauteng'])
            ->assertSessionHasErrors(['stage']);
    }

    public function test_staff_are_pointed_to_due_diligence(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('admin');
        $this->actingAs($staff)->get('/ventures')->assertInertia(fn (Assert $p) => $p->where('hqQueue', 0)->where('hqWaiting', []));
        $this->actingAs($staff)->get('/admin/verifications')->assertInertia(fn (Assert $p) => $p->where('ventureReviews', 0));

        $founder = User::factory()->create();
        $founder->assignRole('student');
        $this->actingAs($founder)->get('/ventures')->assertInertia(fn (Assert $p) => $p->where('hqQueue', null));
    }
}
