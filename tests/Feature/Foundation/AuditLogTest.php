<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Models\AuditEvent;
use App\Modules\Ventures\Enums\VentureStage;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_record_is_logged_with_the_actor(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $org = Organisation::create(['name' => 'Limpopo Hub', 'slug' => 'limpopo-hub', 'type' => OrganisationType::CommunityHub]);

        $event = AuditEvent::where('action', 'organisation.created')->sole();
        $this->assertSame($user->id, $event->actor_id);
        $this->assertSame($org->getMorphClass(), $event->subject_type);
        $this->assertSame('Limpopo Hub', $event->after['name'] ?? null);
    }

    public function test_updates_store_before_and_after_values_only_for_changed_fields(): void
    {
        $org = Organisation::create(['name' => 'Old name', 'slug' => 'org', 'type' => OrganisationType::Incubator]);

        $org->update(['name' => 'New name']);

        $event = AuditEvent::where('action', 'organisation.updated')->sole();
        $this->assertSame(['name' => 'Old name'], $event->before);
        $this->assertSame(['name' => 'New name'], $event->after);
    }

    public function test_deletes_are_logged(): void
    {
        $user = User::factory()->create();
        $team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $user->id]);
        $venture = Venture::create(['team_id' => $team->id, 'name' => 'SolarCool', 'slug' => 'solarcool', 'stage' => VentureStage::Pilot]);

        $venture->delete();

        $this->assertDatabaseHas('audit_events', ['action' => 'venture.deleted', 'subject_id' => $venture->id]);
        $this->assertSame(VentureStage::Pilot, $venture->stage);
        $this->assertSame($team->id, $venture->team?->id);
    }

    public function test_sensitive_values_are_never_stored(): void
    {
        $event = app(RecordAuditEvent::class)->handle('user.updated', null, ['password' => 'old'], ['password' => 'new', 'name' => 'Thandi']);

        $this->assertSame(['name' => 'Thandi'], $event->after);
        $this->assertNull($event->before);
    }
}
