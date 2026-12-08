<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Ecosystem\Models\PlatformGoal;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Platform\Billing\Models\Invoice;
use App\Modules\Platform\Billing\Models\Plan;
use App\Modules\Ventures\Models\Venture;
use App\Support\Excel\XlsxWriter;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class GoalsAndAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->travelTo(Carbon::parse('2027-05-12 10:00', 'Africa/Johannesburg'));
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    private function venture(string $name, string $province, ?string $submitted = '2027-03-01'): Venture
    {
        return Venture::create(['created_by' => User::factory()->create()->id, 'kind' => 'market_ready', 'name' => $name, 'slug' => str($name)->slug()->value(),
            'stage' => 'pilot', 'status' => 'in_review', 'province' => $province, 'sector' => 'agriculture', 'submitted_at' => $submitted]);
    }

    public function test_goals_by_year_and_province_show_progress_and_only_public_goals_appear_on_the_dashboard(): void
    {
        $this->venture('Alpha', 'gauteng');
        $this->venture('Beta', 'gauteng');
        $this->venture('Gamma', 'western_cape');
        $this->venture('Old', 'gauteng', '2026-11-01');

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($moderator)->post(route('ecosystem.admin.platform-goals.store'), ['metric' => 'venturesRegistered', 'period' => '2027', 'target' => 4])->assertForbidden();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.platform-goals.store'), ['metric' => 'mentorsJoined', 'period' => '2027', 'province' => 'gauteng', 'target' => 10])->assertSessionHasErrors('province');
        $this->actingAs($this->admin)->post(route('ecosystem.admin.platform-goals.store'), ['metric' => 'venturesRegistered', 'period' => '2027', 'province' => 'gauteng', 'target' => 4, 'public' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.platform-goals.store'), ['metric' => 'venturesRegistered', 'period' => '2027-q1', 'target' => 2])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecosystem.admin.platform-goals.store'), ['metric' => 'venturesRegistered', 'period' => '2027', 'province' => 'gauteng', 'target' => 9])->assertSessionHasErrors('metric');

        $this->actingAs($moderator)->get('/admin/goals/platform')->assertInertia(fn ($p) => $p->has('goals', 2)
            ->where('goals.0.period', '2027-q1')->where('goals.0.actual', 3)->where('goals.0.percent', 150)
            ->where('goals.1.scope', 'Gauteng')->where('goals.1.actual', 2)->where('goals.1.percent', 50));
        auth()->logout();
        $this->get('/impact')->assertInertia(fn ($p) => $p->has('goals', 1)->where('goals.0.label', 'Ventures submitted')->where('goals.0.actual', 2));

        $goal = PlatformGoal::where('period', '2027-q1')->firstOrFail();
        $this->actingAs($this->admin)->put(route('ecosystem.admin.platform-goals.update', $goal), ['public' => true]);
        auth()->logout();
        $this->get('/impact')->assertInertia(fn ($p) => $p->has('goals', 2));
    }

    public function test_a_checked_result_reaches_the_public_dashboard_at_once(): void
    {
        $venture = $this->venture('Lima Water', 'gauteng');
        $this->get('/impact')->assertInertia(fn ($p) => $p->where('impact.projectsFunded', 0));
        $round = FundingRound::create(['venture_id' => $venture->id, 'status' => 'closed', 'price_per_share' => '10', 'holders_before' => [], 'cap_table' => [],
            'total_raised' => 250000, 'closed_at' => now()]);
        $this->get('/impact')->assertInertia(fn ($p) => $p->where('impact.projectsFunded', 0));
        $round->update(['status' => 'verified', 'verified_at' => now()]);
        // No waiting for the ten-minute cache.
        $this->get('/impact')->assertInertia(fn ($p) => $p->where('impact.projectsFunded', 1)->where('impact.investmentRaised', 250000));
    }

    public function test_funnel_engagement_and_revenue_export_to_excel(): void
    {
        $this->admin->forceFill(['created_at' => now()->subYear()])->save();
        $people = User::factory()->count(4)->create(['created_at' => now()->subDays(10), 'mobile_verified_at' => now()]);
        $people[3]->forceFill(['mobile_verified_at' => null])->save();
        $course = Course::create(['slug' => 'c', 'title' => 'C', 'track' => 'foundation', 'level' => 'beginner', 'language' => 'en', 'minutes' => 5, 'position' => 1, 'published_at' => now()]);
        Enrollment::create(['user_id' => $people[0]->id, 'course_id' => $course->id, 'completed_at' => now()]);
        $this->actingAs($people[1])->get('/dashboard');
        $this->actingAs($people[1])->get('/dashboard');
        $this->assertSame(1, DB::table('user_activity_days')->where('user_id', $people[1]->id)->count());
        Invoice::forceCreate(['reference' => 'R1', 'user_id' => $people[0]->id, 'plan_id' => Plan::where('key', 'listing_package')->value('id'), 'kind' => 'new',
            'description' => 'Listing package', 'price_cents' => 100000, 'discount_cents' => 0, 'subtotal_cents' => 100000, 'vat_cents' => 15000, 'total_cents' => 115000,
            'vat_rate' => '15.00', 'vat_registered' => true, 'seller' => [], 'buyer' => [], 'status' => 'paid', 'paid_at' => now(), 'due_at' => now()]);

        $this->actingAs($people[0])->get('/admin/analytics')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/analytics')->assertInertia(fn ($p) => $p->component('admin/analytics')
            ->where('funnel.0.people', 4)->where('funnel.1.people', 3)->where('funnel.1.percent', 75)->where('funnel.2.people', 1)
            ->where('engagement.0.activePeople', 3)->where('revenue.0.rands', 1150)->where('revenue.0.audience', 'Listing package'));

        $response = $this->actingAs($this->admin)->get('/admin/analytics/export')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents((string) $path, $response->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open((string) $path));
        $this->assertStringContainsString('name="Funnel"', (string) $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('name="Revenue"', (string) $zip->getFromName('xl/workbook.xml'));
        $this->assertStringContainsString('Mobile verified', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('<v>1150</v>', (string) $zip->getFromName('xl/worksheets/sheet3.xml'));
        $zip->close();
    }

    public function test_the_excel_writer_keeps_text_as_text_and_names_columns(): void
    {
        $this->assertSame(['A', 'Z', 'AA', 'AB', 'BA'], array_map([XlsxWriter::class, 'column'], [0, 25, 26, 27, 52]));
        $bytes = (new XlsxWriter)->sheet('Odd: [name]/x', ['Header'], [['=HYPERLINK("http://evil")'], [42], ["Bad\x01char & <tag>"]])->bytes();
        $path = (string) tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('t="inlineStr"><is><t xml:space="preserve">=HYPERLINK(&quot;http://evil&quot;)', $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('Badchar &amp; &lt;tag&gt;', $sheet);
        $this->assertStringContainsString('name="Odd   name  x"', (string) $zip->getFromName('xl/workbook.xml'));
    }
}
