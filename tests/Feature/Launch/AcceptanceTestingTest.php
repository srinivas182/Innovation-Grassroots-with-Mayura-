<?php

namespace Tests\Feature\Launch;

use App\Models\User;
use App\Modules\Platform\Launch\Models\UatReport;
use App\Modules\Platform\Launch\Models\UatSignoff;
use App\Modules\Platform\Launch\Uat;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AcceptanceTestingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $tester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['uat.enabled' => true, 'uat.scripts' => [
            'guardian' => ['label' => 'Parent or guardian', 'steps' => ['consent' => ['Give consent', '/settings'], 'withdraw' => ['Withdraw consent', '/settings']]],
            'investor' => ['label' => 'Investor', 'steps' => ['pitches' => ['Browse pitches', '/investor/pitches']]],
        ]]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->tester = User::factory()->create();
        $this->tester->assignRole('guardian');
    }

    public function test_testing_is_hidden_unless_switched_on(): void
    {
        config(['uat.enabled' => false]);
        $this->actingAs($this->tester)->get('/uat')->assertNotFound();
        $this->actingAs($this->tester)->post('/uat/reports', ['page' => '/', 'title' => 'x', 'severity' => 'minor'])->assertNotFound();
    }

    public function test_a_tester_sees_only_the_scripts_for_their_roles(): void
    {
        $this->actingAs($this->tester)->get('/uat')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('uat/index')->has('scripts', 1)->where('scripts.0.role', 'guardian')->has('scripts.0.steps', 2));
        $this->actingAs($this->tester)->post('/uat/steps/investor/pitches', ['result' => 'pass'])->assertNotFound();
        $this->actingAs($this->admin)->get('/uat')->assertInertia(fn (Assert $page) => $page->has('scripts', 2));
    }

    public function test_a_failed_step_opens_a_problem_and_blocks_sign_off_until_fixed(): void
    {
        $this->actingAs($this->tester)->post('/uat/steps/guardian/consent', ['result' => 'fail'])->assertSessionHasErrors('note');
        $this->actingAs($this->tester)->post('/uat/steps/guardian/consent', ['result' => 'fail', 'note' => 'The link said expired'])->assertSessionHasNoErrors();
        $report = UatReport::sole();
        $this->assertSame(['guardian', 'consent', 'major', 'open'], [$report->role, $report->step, $report->severity, $report->status]);

        $this->actingAs($this->tester)->post('/uat/steps/guardian/withdraw', ['result' => 'pass']);
        $this->actingAs($this->tester)->post('/uat/steps/guardian/consent', ['result' => 'pass']);
        // Every step passes now, but the major problem is still open.
        $this->assertFalse(Uat::canSignOff('guardian'));
        $this->actingAs($this->admin)->post('/admin/uat/signoffs/guardian', ['signed_by' => 'Client Tester'])->assertSessionHasErrors('signed_by');

        $this->actingAs($this->admin)->put("/admin/uat/reports/{$report->id}", ['severity' => 'major', 'status' => 'fixed', 'note' => 'Links now last 7 days'])->assertSessionHasNoErrors();
        $this->assertNotNull($report->fresh()?->resolved_at);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->tester->id]);

        $this->actingAs($this->admin)->post('/admin/uat/signoffs/guardian', ['signed_by' => 'Client Tester'])->assertSessionHasNoErrors();
        $this->assertSame('Client Tester', UatSignoff::sole()->signed_by);
        $this->assertFalse(Uat::complete());
        $this->assertDatabaseHas('audit_events', ['action' => 'uat.signed_off']);
    }

    public function test_the_report_button_records_the_page_browser_and_screenshot(): void
    {
        Storage::fake('local');
        $this->actingAs($this->tester)->withHeader('User-Agent', 'Mozilla/5.0 Pixel 7')->post('/uat/reports', [
            'page' => '/settings?tab=privacy', 'title' => 'Save button does nothing', 'severity' => 'blocker',
            'screenshot' => UploadedFile::fake()->image('shot.png', 400, 800),
        ])->assertSessionHasNoErrors();
        $report = UatReport::sole();
        $this->assertSame('/settings?tab=privacy', $report->page);
        $this->assertSame('Mozilla/5.0 Pixel 7', $report->browser);
        $this->assertNotNull($report->screenshot_path);
        Storage::disk('local')->assertExists((string) $report->screenshot_path);
        // Blockers alert the administrators at once.
        $this->assertDatabaseHas('user_notifications', ['user_id' => $this->admin->id]);

        $this->actingAs($this->tester)->get("/admin/uat/reports/{$report->id}/screenshot")->assertForbidden();
        $this->actingAs($this->admin)->get("/admin/uat/reports/{$report->id}/screenshot")->assertOk();
        $this->actingAs($this->admin)->get('/admin/uat?role=guardian')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/uat')->has('reports', 1)->has('progress', 2));
        $this->actingAs($this->admin)->get('/admin/uat/export')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_every_script_step_points_to_a_real_page(): void
    {
        $this->refreshApplication();
        foreach (config('uat.scripts') as $role => $script) {
            foreach ($script['steps'] as $key => [$text, $url]) {
                $this->assertNotEmpty($text);
                $path = ltrim($url, '/');
                $this->assertTrue(
                    collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r): bool => $r->uri() === ($path === '' ? '/' : $path) && in_array('GET', $r->methods(), true)),
                    "{$role}.{$key} points to {$url}, which is not a page."
                );
            }
        }
    }
}
