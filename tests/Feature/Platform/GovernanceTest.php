<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Identity\Enums\AccountStatus;
use App\Modules\Identity\Models\RoleGrantRequest;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\ConflictDeclaration;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\ConflictCheck;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('local');
    }

    private function user(string ...$roles): User
    {
        $u = User::factory()->create();
        $u->assignRole($roles === [] ? ['student'] : $roles);

        return $u;
    }

    private function venture(User $founder): Venture
    {
        $team = Team::create(['name' => 'SolarCool', 'slug' => 'solarcool', 'created_by' => $founder->id, 'invite_code' => 'SOLAR1']);
        $team->members()->attach($founder->id, ['role' => 'lead', 'joined_at' => now()]);

        return Venture::create(['team_id' => $team->id, 'created_by' => $founder->id, 'name' => 'SolarCool', 'slug' => 'solarcool', 'kind' => 'team_project', 'stage' => 'prototype', 'status' => 'draft']);
    }

    public function test_conflict_check_covers_declarations_membership_and_mentoring(): void
    {
        $founder = $this->user('founder');
        $venture = $this->venture($founder);
        $mentor = $this->user('mentor');
        $moderator = $this->user('moderator');

        $this->assertNotEmpty(ConflictCheck::reasons($founder, $venture));
        $this->assertFalse(ConflictCheck::conflicted($moderator, $venture));

        Mentorship::create(['team_id' => $venture->team_id, 'mentor_id' => $mentor->id, 'started_at' => now()]);
        $this->assertContains('You mentor (or mentored) the team.', ConflictCheck::reasons($mentor, $venture));

        $this->actingAs($moderator)->post(route('platform.conflicts.store'), ['subject_type' => 'venture', 'subject_label' => 'solarcool', 'relationship' => 'family'])
            ->assertSessionHasNoErrors();
        $declaration = ConflictDeclaration::firstOrFail();
        $this->assertSame($venture->id, $declaration->subject_id);
        $this->assertTrue(ConflictCheck::conflicted($moderator, $venture));

        $this->actingAs($this->user())->delete(route('platform.conflicts.withdraw', $declaration))->assertForbidden();
        $this->actingAs($moderator)->delete(route('platform.conflicts.withdraw', $declaration));
        $this->assertFalse(ConflictCheck::conflicted($moderator, $venture));
        $this->assertDatabaseHas('audit_events', ['action' => 'conflict.withdrawn']);
    }

    public function test_queue_puts_safeguarding_first_and_disputes_have_targets(): void
    {
        $person = $this->user();
        $staff = $this->user('moderator');

        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'dispute', 'reason' => 'mentor_conduct', 'subject' => 'Missed sessions', 'details' => 'Our mentor has missed three sessions.'])
            ->assertSessionHas('status', 'case-opened');
        SafeguardingCase::create(['source' => 'automatic', 'reason' => 'contact_sharing', 'involves_minor' => false]);
        SafeguardingCase::create(['source' => 'automatic', 'reason' => 'contact_sharing', 'involves_minor' => true]);

        $dispute = SafeguardingCase::where('kind', 'dispute')->firstOrFail();
        $this->assertEqualsWithDelta(72, now()->diffInHours($dispute->due_at), 1);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $staff->id]);

        $this->actingAs($staff)->get('/admin/cases')->assertInertia(fn ($p) => $p->component('admin/cases/index')->has('cases', 3)
            ->where('cases.0.kind', 'safeguarding')->where('cases.0.involvesMinor', true)->where('cases.1.kind', 'safeguarding')->where('cases.2.kind', 'dispute'));

        $this->actingAs($staff)->post(route('platform.admin.cases.assign', $dispute));
        $this->assertSame('in_progress', $dispute->fresh()->status);
        $this->actingAs($staff)->post(route('platform.admin.cases.close', $dispute), ['outcome' => 'resolved', 'resolution' => 'We spoke to the mentor.']);
        $this->assertSame('resolved', $dispute->fresh()->status);
        $this->actingAs($person)->get('/support')->assertInertia(fn ($p) => $p->where('cases.0.status', 'resolved')->where('cases.0.resolution', 'We spoke to the mentor.'));
        $this->actingAs($person)->get('/admin/cases')->assertForbidden();
    }

    public function test_overdue_cases_escalate_once_and_alert_admins(): void
    {
        $admin = $this->user('admin');
        $case = SafeguardingCase::create(['source' => 'automatic', 'reason' => 'harassment', 'involves_minor' => false]);
        $this->travel(25)->hours();

        $this->artisan('cases:escalate-overdue')->assertSuccessful();
        $this->artisan('cases:escalate-overdue')->assertSuccessful();

        $this->assertSame('escalated', $case->fresh()->status);
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->count());
        $this->assertDatabaseHas('case_notes', ['case_id' => $case->id, 'kind' => 'escalated']);
    }

    public function test_popia_access_prepares_a_download_and_deletion_anonymises(): void
    {
        $person = $this->user('founder');
        $staff = $this->user('moderator');

        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'popia', 'reason' => 'access']);
        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'popia', 'reason' => 'access'])->assertSessionHasErrors('reason');
        $access = SafeguardingCase::where('reason', 'access')->firstOrFail();
        $this->assertEqualsWithDelta(30, now()->diffInDays($access->due_at), 1);

        $this->actingAs($staff)->post(route('platform.admin.cases.close', $access), ['outcome' => 'resolved', 'resolution' => 'Your copy is ready.']);
        $this->actingAs($this->user())->get(route('platform.support.download', $access))->assertNotFound();
        $download = $this->actingAs($person)->get(route('platform.support.download', $access))->assertOk();
        $this->assertStringContainsString($person->email, $download->streamedContent());
        $this->assertStringNotContainsString('password', $download->streamedContent());

        $this->actingAs($person)->post(route('platform.support.store'), ['kind' => 'popia', 'reason' => 'deletion']);
        $deletion = SafeguardingCase::where('reason', 'deletion')->firstOrFail();
        $this->actingAs($staff)->post(route('platform.admin.cases.close', $deletion), ['outcome' => 'resolved', 'resolution' => 'Deleted.']);

        $person->refresh();
        $this->assertSame('Deleted user', $person->name);
        $this->assertNull($person->mobile);
        $this->assertSame(AccountStatus::Suspended, $person->status);
        $this->assertSame([], $person->roleNames());
        $this->assertDatabaseHas('audit_events', ['action' => 'popia.account_deleted']);
    }

    public function test_admins_manage_users_and_admin_role_needs_a_second_admin(): void
    {
        $admin = $this->user('admin');
        $second = $this->user('admin');
        $person = $this->user('student');

        $this->actingAs($this->user('moderator'))->get('/admin/users')->assertForbidden();
        $this->actingAs($admin)->get('/admin/users?q='.urlencode($person->email))->assertInertia(fn ($p) => $p->component('admin/users/index')->has('users.data', 1));

        $this->actingAs($admin)->put(route('identity.admin.users.roles', $person), ['roles' => ['student', 'mentor', 'admin']])->assertSessionHas('status', 'roles-awaiting-approval');
        $this->assertSame(['mentor', 'student'], collect($person->fresh()->roleNames())->sort()->values()->all());
        $grant = RoleGrantRequest::firstOrFail();

        $this->actingAs($admin)->post(route('identity.admin.users.grants.decide', $grant), ['decision' => 'approve'])->assertSessionHasErrors('grant');
        $this->actingAs($second)->post(route('identity.admin.users.grants.decide', $grant), ['decision' => 'approve']);
        $this->assertTrue($person->fresh()->hasRole('admin'));

        $this->actingAs($admin)->put(route('identity.admin.users.roles', $admin), ['roles' => ['student']])->assertSessionHasErrors('roles');
        $this->actingAs($admin)->post(route('identity.admin.users.suspend', $admin), ['reason' => 'testing'])->assertStatus(422);

        $this->actingAs($admin)->post(route('identity.admin.users.suspend', $person), ['reason' => 'Repeated harassment reports']);
        $this->assertSame(AccountStatus::Suspended, $person->fresh()->status);
        $this->actingAs($admin)->post(route('identity.admin.users.restore', $person));
        $this->assertSame(AccountStatus::Active, $person->fresh()->status);

        foreach (['user.roles_changed', 'user.role_grant_approved', 'user.suspended', 'user.restored'] as $action) {
            $this->assertDatabaseHas('audit_events', ['action' => $action, 'subject_id' => $person->id]);
        }
        $this->actingAs($admin)->get(route('identity.admin.users.show', $person))->assertInertia(fn ($p) => $p->where('history.0.action', 'user.restored'));
    }
}
