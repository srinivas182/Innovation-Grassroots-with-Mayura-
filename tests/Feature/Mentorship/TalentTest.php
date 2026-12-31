<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Ecosystem\Support\ImpactMetrics;
use App\Modules\Mentorship\Models\CofounderIntro;
use App\Modules\Mentorship\Models\CofounderProfile;
use App\Modules\Mentorship\Models\JobApplication;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Platform\Models\Conversation;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TalentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    /** @param array<string, mixed> $profile */
    private function person(string $name, array $profile = [], array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['name' => $name, 'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(24)]);
        $user->assignRole('student');
        if ($profile !== []) {
            CofounderProfile::create($profile + ['user_id' => $user->id, 'active' => true, 'commitment' => 'part_time', 'stage' => 'idea', 'pitch' => str_repeat('Building something. ', 3)]);
        }

        return $user;
    }

    public function test_cofounder_suggestions_rank_complementary_skills_and_filter_by_province_and_skill(): void
    {
        $me = $this->person('Thabo Nkosi');
        $this->actingAs($me)->put('/cofounders/profile', [
            'active' => true, 'skills' => ['software'], 'looking_for' => ['sales', 'finance'], 'commitment' => 'part_time', 'stage' => 'idea',
            'pitch' => 'An app that helps spaza shops order stock together and pay less.', 'sectors' => ['retail'], 'province' => 'gauteng',
        ])->assertSessionHasNoErrors();

        $this->person('Naledi Mokoena', ['skills' => ['sales', 'finance'], 'looking_for' => ['software'], 'sectors' => ['retail'], 'province' => 'gauteng']);
        $this->person('Sipho Dlamini', ['skills' => ['sales'], 'looking_for' => ['marketing'], 'province' => 'limpopo']);
        $this->person('Zanele Khumalo', ['skills' => ['legal'], 'looking_for' => ['legal'], 'province' => 'gauteng']); // no fit
        $this->person('Unverified Person', ['skills' => ['sales'], 'looking_for' => ['software']], ['mobile_verified_at' => null]);
        $this->person('Young Learner', ['skills' => ['sales'], 'looking_for' => ['software']], ['date_of_birth' => now()->subYears(16)]);

        $this->actingAs($me)->get('/cofounders')->assertInertia(fn ($p) => $p->component('talent/cofounders')->has('suggestions', 2)
            ->where('suggestions.0.name', 'Naledi')->where('suggestions.0.fit.theyBring', ['sales', 'finance'])->where('suggestions.0.fit.sameProvince', true)
            ->where('suggestions.1.name', 'Sipho'));
        $this->actingAs($me)->get('/cofounders?province=limpopo')->assertInertia(fn ($p) => $p->has('suggestions', 1)->where('suggestions.0.name', 'Sipho'));
        $this->actingAs($me)->get('/cofounders?skill=finance')->assertInertia(fn ($p) => $p->has('suggestions', 1)->where('suggestions.0.name', 'Naledi'));

        $minor = $this->person('Teen Founder', [], ['date_of_birth' => now()->subYears(16)]);
        $this->actingAs($minor)->get('/cofounders')->assertInertia(fn ($p) => $p->where('blocked', 'Co-founder matching is for people aged 18 and over.'));
    }

    public function test_contact_opens_only_after_an_introduction_is_accepted(): void
    {
        $me = $this->person('Thabo Nkosi', ['skills' => ['software'], 'looking_for' => ['sales']]);
        $her = $this->person('Naledi Mokoena', ['skills' => ['sales'], 'looking_for' => ['software']]);

        $this->actingAs($me)->post(route('mentorship.cofounders.intro', $her), ['message' => 'Hi'])->assertSessionHasErrors('message');
        $this->actingAs($me)->post(route('mentorship.cofounders.intro', $her), ['message' => 'I build apps and need someone who loves selling.'])->assertSessionHasNoErrors();
        $this->actingAs($me)->post(route('mentorship.cofounders.intro', $her), ['message' => 'I build apps and need someone who loves selling.'])->assertSessionHasErrors('message');
        $this->assertTrue(UserNotification::where('user_id', $her->id)->where('title', 'like', 'Thabo would like to meet you%')->exists());
        $this->assertSame(0, Conversation::count());

        $intro = CofounderIntro::firstOrFail();
        $this->actingAs($me)->post(route('mentorship.cofounders.respond', $intro), ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($her)->get('/cofounders')->assertInertia(fn ($p) => $p->where('received.0.name', 'Thabo'));
        $this->actingAs($her)->post(route('mentorship.cofounders.respond', $intro), ['decision' => 'accept']);
        $conversation = Conversation::firstOrFail();
        $this->assertTrue($conversation->hasParticipant($me) && $conversation->hasParticipant($her));
        $this->actingAs($me)->get('/cofounders')->assertInertia(fn ($p) => $p->where('connections.0.name', 'Naledi Mokoena')->where('connections.0.conversation', $conversation->id));
    }

    public function test_hires_count_as_jobs_created_only_when_both_confirm(): void
    {
        $founder = User::factory()->create();
        $founder->assignRole('founder');
        $this->actingAs($founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Lima Water', 'stage' => 'pilot', 'cipc_number' => '2021/123456/07']);
        $venture = Venture::firstOrFail();
        $venture->update(['province' => 'limpopo', 'sector' => 'water_sanitation', 'status' => 'live']);

        $post = ['title' => 'Field technician intern', 'kind' => 'internship', 'description' => str_repeat('Install and check water meters with our team. ', 3),
            'pay_period' => 'month', 'province' => 'limpopo', 'closes_on' => now()->addWeeks(3)->toDateString()];
        $this->actingAs($founder)->post(route('mentorship.jobs.store', $venture), $post)->assertSessionHasErrors('pay_amount');
        $this->actingAs($founder)->post(route('mentorship.jobs.store', $venture), array_merge($post, ['pay_amount' => 4500, 'kind' => 'learnership']))->assertSessionHasErrors('seta');
        $this->actingAs($founder)->post(route('mentorship.jobs.store', $venture), $post + ['pay_amount' => 4500])->assertSessionHasNoErrors();
        $job = VentureJob::firstOrFail();

        $applicant = $this->person('Kagiso Mabena');
        $this->actingAs($applicant)->get('/jobs?province=limpopo')->assertInertia(fn ($p) => $p->where('jobs.data.0.payAmount', 4500));
        $this->actingAs($applicant)->post(route('mentorship.jobs.apply', $job), [
            'note' => 'I studied electrical engineering at TVET and live in Giyani.', 'cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $minor = $this->person('Young Learner', [], ['date_of_birth' => now()->subYears(16)]);
        $this->actingAs($minor)->post(route('mentorship.jobs.apply', $job), ['note' => str_repeat('I would like to help. ', 3)])->assertForbidden();

        $application = JobApplication::firstOrFail();
        $cv = $this->actingAs($founder)->get(route('mentorship.jobs.manage', $venture))->viewData('page')['props']['jobs'][0]['applications'][0]['cv'];
        $this->actingAs($founder)->get($cv)->assertOk();
        $this->actingAs($this->person('Stranger'))->get($cv)->assertForbidden();

        $this->actingAs($applicant)->post(route('mentorship.jobs.stage', $application), ['stage' => 'hired'])->assertForbidden();
        $this->actingAs($founder)->post(route('mentorship.jobs.stage', $application), ['stage' => 'hired'])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->jobsCreated());

        $this->actingAs($applicant)->post(route('mentorship.jobs.confirm', $application))->assertSessionHasNoErrors();
        $this->assertTrue($application->fresh()?->isConfirmedHire());
        $this->assertSame(1, $this->jobsCreated());
        $this->assertSame(0, $this->jobsCreated('gauteng'));
        $this->actingAs($founder)->get(route('mentorship.jobs.manage', $venture))->assertInertia(fn ($p) => $p->where('hires', 1));
    }

    private function jobsCreated(?string $province = null): int
    {
        Cache::flush();

        return app(ImpactMetrics::class)->totals(['province' => $province])['jobsCreated'];
    }
}
