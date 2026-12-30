<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\IncubationApplication;
use App\Modules\Ventures\Models\IncubationIntake;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReferral;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S60 Minutes of 30 Dec, point 9: pitching, market access, incubation, commercialisation and referral support. */
class VentureGrowthTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, Venture} */
    private function venture(VentureStatus $status): array
    {
        $this->seed(RolesSeeder::class);
        $founder = User::factory()->create(['active_role' => 'founder']);
        $founder->assignRole('founder');
        $venture = Venture::create(['created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Abhi venture', 'slug' => 'abhi', 'status' => $status, 'sector' => 'agriculture']);

        return [$founder, $venture];
    }

    public function test_only_pitching_is_open_until_hq_approves(): void
    {
        [$founder, $venture] = $this->venture(VentureStatus::Draft);
        $this->actingAs($founder)->get('/ventures/abhi/grow')->assertInertia(fn (Assert $p) => $p->component('ventures/grow')->where('approved', false)
            ->where('stages.0.key', 'pitching')->where('stages.0.status', 'to_do')->where('stages.1.status', 'locked')->where('stages.4.status', 'locked'));
        $this->actingAs($founder)->post('/ventures/abhi/grow/traction', ['month' => now()->format('Y-m'), 'customers' => 1, 'revenue' => 100, 'jobs' => 1])->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/ventures/abhi/grow')->assertForbidden();
    }

    public function test_incubator_opens_an_intake_and_accepts_an_approved_venture(): void
    {
        [$founder, $venture] = $this->venture(VentureStatus::Live);
        $lerato = User::factory()->create();
        $hub = Organisation::create(['name' => 'Ubuntu Hub', 'slug' => 'ubuntu-hub', 'type' => 'incubator', 'verified_at' => now()]);
        $hub->members()->attach($lerato->id, ['role' => 'admin']);

        $this->actingAs($founder)->get('/organisations/ubuntu-hub/incubation')->assertForbidden();
        $this->actingAs($lerato)->post('/organisations/ubuntu-hub/incubation', ['title' => 'March intake', 'description' => 'short'])->assertSessionHasErrors('description');
        $this->actingAs($lerato)->post('/organisations/ubuntu-hub/incubation', ['title' => 'March intake', 'description' => 'Six months of coaching, a workshop and a demo day with buyers.',
            'sectors' => ['agriculture'], 'seats' => 10])->assertSessionHas('status', 'Intake open. Approved ventures can now apply from their Grow tab.');
        $intake = IncubationIntake::firstOrFail();

        $this->actingAs($founder)->get('/ventures/abhi/grow')->assertInertia(fn (Assert $p) => $p->where('intakes.0.title', 'March intake')->where('intakes.0.fits', true)
            ->where('stages.2.status', 'to_do'));
        $this->actingAs($founder)->post("/ventures/abhi/grow/incubation/{$intake->id}", ['motivation' => 'short'])->assertSessionHasErrors('motivation');
        $this->actingAs($founder)->post("/ventures/abhi/grow/incubation/{$intake->id}", ['motivation' => 'We need coaching on pricing and a place to build pumps.'])
            ->assertSessionHas('status', 'Applied to Ubuntu Hub. They were told and will reply here.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $lerato->id, 'action_url' => '/organisations/ubuntu-hub/incubation']);
        $this->actingAs($founder)->post("/ventures/abhi/grow/incubation/{$intake->id}", ['motivation' => 'Again: we need coaching on pricing and a workshop.'])->assertStatus(409);

        $application = IncubationApplication::firstOrFail();
        $this->actingAs($lerato)->get('/organisations/ubuntu-hub/incubation')->assertInertia(fn (Assert $p) => $p->where('intakes.0.applications.0.venture', 'Abhi venture')
            ->has('intakes.0.applications.0.passport'));
        $this->actingAs($lerato)->post("/incubation-applications/{$application->id}/decide", ['decision' => 'declined'])->assertSessionHasErrors('note');
        $this->actingAs($lerato)->post("/incubation-applications/{$application->id}/decide", ['decision' => 'accepted'])->assertSessionHas('status', 'Accepted. The founder was told.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $founder->id, 'action_url' => '/ventures/abhi/grow#incubation']);
        $this->actingAs($founder)->get('/ventures/abhi/grow')->assertInertia(fn (Assert $p) => $p->where('stages.2.status', 'done')->where('intakes.0.application.status', 'accepted'));
    }

    public function test_monthly_sales_count_towards_commercialisation_and_funding_waits_for_verified_documents(): void
    {
        [$founder, $venture] = $this->venture(VentureStatus::Live);
        $this->actingAs($founder)->post('/ventures/abhi/grow/traction', ['month' => now()->addMonth()->format('Y-m'), 'customers' => 1, 'revenue' => 1, 'jobs' => 0])
            ->assertSessionHasErrors(['month' => 'The month cannot be in the future.']);
        foreach ([2, 1, 0] as $ago) {
            $this->actingAs($founder)->post('/ventures/abhi/grow/traction', ['month' => now()->subMonthsNoOverflow($ago)->format('Y-m'), 'customers' => 10 + $ago, 'revenue' => 5000, 'jobs' => 2])
                ->assertSessionHasNoErrors();
        }
        // The same month again replaces it.
        $this->actingAs($founder)->post('/ventures/abhi/grow/traction', ['month' => now()->format('Y-m'), 'customers' => 30, 'revenue' => 9000, 'jobs' => 3])->assertSessionHasNoErrors();
        $this->actingAs($founder)->get('/ventures/abhi/grow')->assertInertia(fn (Assert $p) => $p->has('traction', 3)->where('traction.2.revenue', 9000)
            ->where('stages.3.status', 'done')->where('documentsVerified', false));
    }

    public function test_hq_refers_a_venture_to_a_partner_and_the_founder_says_whether_it_helped(): void
    {
        [$founder, $venture] = $this->venture(VentureStatus::Live);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($founder)->post('/ventures/abhi/grow/referrals', ['kind' => 'banking', 'need' => 'too short'])->assertSessionHasErrors('need');
        $this->actingAs($founder)->post('/ventures/abhi/grow/referrals', ['kind' => 'banking', 'need' => 'A business account that takes card payments at markets.'])
            ->assertSessionHas('status', 'Sent to HQ. They will refer you to a partner and tell you here.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'action_url' => '/admin/venture-referrals']);
        $referral = VentureReferral::firstOrFail();

        $this->actingAs($founder)->get('/admin/venture-referrals')->assertForbidden();
        $this->actingAs($admin)->post("/admin/venture-referrals/{$referral->id}", ['action' => 'refer'])->assertSessionHasErrors('partner_name');
        $this->actingAs($admin)->post("/admin/venture-referrals/{$referral->id}", ['action' => 'refer', 'partner_name' => 'FNB Business Hub', 'partner_contact' => 'Mpho, 011 000 0000'])
            ->assertSessionHas('status', 'Referred. The founder was told who to contact.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $founder->id, 'action_url' => '/ventures/abhi/grow#referrals']);
        $this->actingAs($founder)->post("/ventures/abhi/grow/referrals/{$referral->id}", ['helped' => true, 'outcome' => 'Account opened in a week.'])->assertSessionHasNoErrors();
        $this->actingAs($founder)->get('/ventures/abhi/grow')->assertInertia(fn (Assert $p) => $p->where('referrals.0.status', 'helped')->where('referrals.0.partner', 'FNB Business Hub')
            ->where('stages.4.status', 'done'));
    }
}
