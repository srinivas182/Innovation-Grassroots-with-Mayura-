<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Platform\Ai\AiInteraction;
use App\Modules\Platform\Ai\AiPrompt;
use App\Modules\Platform\Ai\AiPrompts;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class AiCopilotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    public function test_the_mentor_briefing_is_built_from_the_dashboard_labelled_and_kept_only_after_editing(): void
    {
        $mentor = User::factory()->create(['verified_at' => now()]);
        $mentor->assignRole('mentor');
        $founder = User::factory()->create();
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($founder->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()]);
        WeeklyUpdate::create(['team_id' => $team->id, 'author_id' => $founder->id, 'week_of' => now()->startOfWeek(), 'wins' => 'Signed the first co-op', 'blockers' => 'Pump parts late']);

        $this->actingAs($founder)->post(route('platform.ai.briefing', 'mentor'))->assertForbidden();
        $this->actingAs($mentor)->post(route('platform.ai.briefing', 'nonsense'))->assertForbidden();
        $this->actingAs($mentor)->post(route('platform.ai.briefing', 'mentor'))->assertSessionHasNoErrors();
        $draft = AiInteraction::where('purpose', 'dashboard.mentor')->firstOrFail();
        $this->assertSame(AiInteraction::DRAFT, $draft->status);
        $this->assertStringContainsString('TEAM Lima', $draft->input);
        $this->assertStringContainsString('Signed the first co-op', $draft->input);
        $this->assertSame(AiPrompts::get('dashboard.mentor'), $draft->system_prompt);
        $this->actingAs($mentor)->get('/mentor/dashboard')->assertInertia(fn ($p) => $p->where('briefing.draft.id', $draft->id)->where('briefing.kept', null));

        // Someone else cannot keep it; the mentor keeps an edited version.
        $this->actingAs($founder)->post(route('platform.ai.decide', $draft), ['action' => 'keep', 'text' => 'x'])->assertNotFound();
        $this->actingAs($mentor)->post(route('platform.ai.decide', $draft), ['action' => 'keep', 'text' => 'Lima first: chase the pump parts.'])->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertSame([AiInteraction::APPROVED, 'Lima first: chase the pump parts.'], [$draft->status, $draft->final_output]);
        $this->actingAs($mentor)->get('/mentor/dashboard')->assertInertia(fn ($p) => $p->where('briefing.draft', null)->where('briefing.kept.text', 'Lima first: chase the pump parts.'));
        // A kept draft cannot be decided again.
        $this->actingAs($mentor)->post(route('platform.ai.decide', $draft), ['action' => 'discard'])->assertNotFound();

        // A new briefing replaces an open draft.
        $this->actingAs($mentor)->post(route('platform.ai.briefing', 'mentor'));
        $this->actingAs($mentor)->post(route('platform.ai.briefing', 'mentor'));
        $this->assertSame(1, AiInteraction::where('purpose', 'dashboard.mentor')->where('status', AiInteraction::DRAFT)->count());
    }

    public function test_staff_review_prompts_and_new_versions_are_used_from_then_on(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->actingAs($moderator)->get('/admin/ai')->assertInertia(fn ($p) => $p->component('admin/ai')->where('prompts.0.key', 'session_summary')->where('prompts.0.isDefault', true));
        $this->actingAs($moderator)->post(route('platform.admin.ai.prompt', 'dashboard.staff'), ['body' => str_repeat('New staff instruction. ', 4)])->assertForbidden();
        $this->actingAs($admin)->post(route('platform.admin.ai.prompt', 'unknown.key'), ['body' => str_repeat('x', 50)])->assertNotFound();
        $this->actingAs($admin)->post(route('platform.admin.ai.prompt', 'dashboard.staff'), ['body' => str_repeat('New staff instruction. ', 4)])->assertSessionHasNoErrors();
        $this->assertSame(trim(str_repeat('New staff instruction. ', 4)), AiPrompts::get('dashboard.staff'));

        $this->actingAs($admin)->post(route('platform.ai.briefing', 'staff'))->assertSessionHasNoErrors();
        $this->assertSame(AiPrompts::get('dashboard.staff'), AiInteraction::where('purpose', 'dashboard.staff')->firstOrFail()->system_prompt);
        $this->actingAs($admin)->get('/admin')->assertInertia(fn ($p) => $p->whereNot('briefing.draft', null));

        // Reviewing a default records it as version 1.
        $this->actingAs($admin)->post(route('platform.admin.ai.review', 'readiness_gaps'))->assertSessionHasNoErrors();
        $this->assertNotNull(AiPrompt::where('key', 'readiness_gaps')->where('version', 1)->firstOrFail()->reviewed_at);
        $this->actingAs($admin)->get('/admin/ai')->assertInertia(fn ($p) => $p->where('stats.0.purpose', 'dashboard.staff')->where('stats.0.drafts', 1));
    }

    public function test_every_ai_use_in_the_code_has_a_reviewable_instruction(): void
    {
        $purposes = [];
        foreach ((new Finder)->files()->in(app_path())->name('*.php') as $file) {
            preg_match_all("/->draft\\('([a-z_.]+)'/", $file->getContents(), $m);
            foreach ($m[1] as $purpose) {
                $purposes[] = str_starts_with($purpose, 'copilot.') ? 'copilot' : $purpose;
            }
        }
        $this->assertNotEmpty($purposes);
        foreach (array_unique($purposes) as $purpose) {
            $this->assertArrayHasKey($purpose, AiPrompts::registry(), "AI use '{$purpose}' has no instruction staff can review.");
        }
        foreach (['mentor', 'investor', 'organisation', 'staff'] as $context) {
            $this->assertArrayHasKey('dashboard.'.$context, AiPrompts::registry());
        }
    }
}
