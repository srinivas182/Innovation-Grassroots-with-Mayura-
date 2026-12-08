<?php

namespace Tests\Feature\Launch;

use App\Models\User;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Platform\Launch\LaunchStages;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LaunchStagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['mobile_verified_at' => now()]);
        $this->admin->assignRole('admin');
    }

    public function test_the_launch_check_runs_per_stage(): void
    {
        $this->artisan('launch:check --stage=open')->assertFailed()
            ->expectsOutputToContain('Stage: Day one')
            ->expectsOutputToContain('OPEN Push to the app on Expo (INTEGRATION_PUSH_DRIVER=expo)')
            ->doesntExpectOutputToContain('Securities lawyer sign-off');
        $this->artisan('launch:check --stage=investing')->assertFailed()
            ->expectsOutputToContain('OPEN Securities lawyer sign-off recorded (Admin → Deals)')
            ->expectsOutputToContain('OPEN An escrow partner is active')
            ->expectsOutputToContain('DONE Every active partner passed its checks (licence, contract, test)');
        $this->artisan('launch:check --stage=everything')->assertExitCode(2);
    }

    public function test_investing_is_switched_on_only_when_its_partners_are_checked(): void
    {
        config(['launch.partner_checks' => true]);
        $form = ['commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys', 'legal_signoff_on' => now()->toDateString(), 'minimum' => 1000];
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), $form)->assertSessionHasErrors(['commitments_enabled' => 'Not yet: An escrow partner is active. See Admin → Launch.']);

        $escrow = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $escrow->update(['enabled' => true, 'licence_number' => 'DFPI 963', 'licence_checked_on' => now(), 'contract_signed_on' => now(), 'test_passed_at' => now()]);
        Partners::assign('escrow', $escrow);
        $nominee = InvestmentPartner::where('key', 'gogetta')->firstOrFail();
        $nominee->update(['enabled' => true]);
        Partners::assign('nominee', $nominee); // assigned outside production checks: still blocks the switch
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), $form)->assertSessionHasErrors('commitments_enabled');

        $nominee->update(['licence_number' => 'FSP 50011', 'licence_checked_on' => now(), 'contract_signed_on' => now(), 'test_passed_at' => now()]);
        $this->actingAs($this->admin)->put(route('investing.admin.deals.settings'), $form)->assertSessionHasNoErrors();
    }

    public function test_admin_sets_the_go_live_date_and_report_recipients(): void
    {
        $this->actingAs($this->admin)->get('/admin/launch')->assertInertia(fn (Assert $page) => $page->component('admin/launch')
            ->where('stages.0.key', 'open')->where('stages.1.key', 'investing')->where('hypercare.active', false));
        $this->actingAs($this->admin)->put('/admin/launch', ['live_on' => now()->toDateString(), 'report_to' => ['not-an-email']])->assertSessionHasErrors('report_to.0');
        $this->actingAs($this->admin)->put('/admin/launch', ['live_on' => now()->toDateString(), 'report_to' => ['client@example.co.za']])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/admin/launch')->assertInertia(fn (Assert $page) => $page->where('hypercare.active', true)->where('settings.report_to', ['client@example.co.za']));
    }

    public function test_backups_count_as_off_server_with_a_bucket_or_a_fresh_nightly_copy(): void
    {
        $marker = storage_path(LaunchStages::OFFSITE_MARKER);
        @unlink($marker);
        config(['launch.backup.disk' => 'local']);
        $this->assertFalse(LaunchStages::backupsOffServer());
        touch($marker, now()->subHours(30)->timestamp);
        $this->assertFalse(LaunchStages::backupsOffServer());
        touch($marker);
        $this->assertTrue(LaunchStages::backupsOffServer());
        unlink($marker);
        config(['launch.backup.disk' => 's3']);
        $this->assertTrue(LaunchStages::backupsOffServer());
    }
}
