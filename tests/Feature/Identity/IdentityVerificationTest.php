<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    private function person(string $role, array $attributes = []): User
    {
        $user = User::factory()->create(['active_role' => $role] + $attributes);
        $user->assignRole($role);

        return $user;
    }

    private function submit(User $user): IdentityVerification
    {
        $this->actingAs($user)->post(route('identity.verification.store'), [
            'id_document' => UploadedFile::fake()->create('id.pdf', 200, 'application/pdf'),
            'selfie' => UploadedFile::fake()->image('me.jpg'),
        ])->assertSessionHasNoErrors();

        return IdentityVerification::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    public function test_only_roles_that_need_it_are_asked_to_verify(): void
    {
        $this->actingAs($this->person('student'))->get(route('identity.verification.show'))
            ->assertInertia(fn ($page) => $page->component('identity/verify-identity')->where('required', false));

        $mentor = $this->person('mentor');
        $mentor->profile()->create(['completed_at' => now()]);
        $this->actingAs($mentor)->get('/dashboard')
            ->assertInertia(fn ($page) => $page->where('nextStep.title', 'Verify your identity'));
    }

    public function test_documents_are_stored_privately_and_the_provider_runs_first(): void
    {
        $verification = $this->submit($this->person('investor'));

        $this->assertSame(VerificationStatus::Submitted, $verification->status);
        $this->assertSame('approved', $verification->provider_status);
        $this->assertCount(2, $verification->documents);
        Storage::disk('documents')->assertExists($verification->documents->first()->path);
    }

    public function test_a_second_submission_waits_for_the_first_review(): void
    {
        $user = $this->person('mentor');
        $this->submit($user);

        $this->actingAs($user)->post(route('identity.verification.store'), [
            'id_document' => UploadedFile::fake()->create('id.pdf', 10, 'application/pdf'),
            'selfie' => UploadedFile::fake()->image('me.jpg'),
        ])->assertSessionHasErrors('id_document');
    }

    public function test_staff_queue_shows_oldest_first_with_waiting_time(): void
    {
        $first = $this->submit($this->person('mentor'));
        $this->travel(2)->hours();
        $this->submit($this->person('investor', ['email' => 'reject-me@example.com']));
        $this->travel(26)->hours();

        $staff = $this->person('moderator');
        $this->actingAs($staff)->get(route('identity.admin.kyc.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/kyc/index')
                ->has('queue', 2)
                ->where('queue.0.id', $first->id)
                ->where('queue.0.waitingHours', 28)
                ->where('queue.1.providerStatus', 'rejected'));
    }

    public function test_only_staff_can_review(): void
    {
        $verification = $this->submit($this->person('mentor'));

        $this->actingAs($this->person('investor'))->get(route('identity.admin.kyc.index'))->assertForbidden();
        $this->actingAs($this->person('founder'))->post(route('identity.admin.kyc.decide', $verification), ['decision' => 'approve'])->assertForbidden();
    }

    public function test_approval_gives_the_verified_badge_and_is_audited(): void
    {
        $mentor = $this->person('mentor');
        $verification = $this->submit($mentor);
        $staff = $this->person('admin');

        $this->actingAs($staff)->get(route('identity.admin.kyc.show', $verification))->assertOk()
            ->assertInertia(fn ($page) => $page->has('documents', 2));

        $this->actingAs($staff)->post(route('identity.admin.kyc.decide', $verification), ['decision' => 'approve'])
            ->assertRedirect(route('identity.admin.kyc.index'));

        $this->assertNotNull($mentor->fresh()->verified_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'kyc.approve']);
        $this->actingAs($mentor->fresh())->get('/dashboard')->assertInertia(fn ($page) => $page->where('auth.user.verified_at', fn ($v) => $v !== null));

        $this->actingAs($staff)->post(route('identity.admin.kyc.decide', $verification), ['decision' => 'reject', 'note' => 'x'])->assertStatus(409);
    }

    public function test_rejecting_or_asking_for_more_needs_a_note(): void
    {
        $user = $this->person('mentor');
        $verification = $this->submit($user);
        $staff = $this->person('moderator');

        $this->actingAs($staff)->post(route('identity.admin.kyc.decide', $verification), ['decision' => 'more_info'])->assertSessionHasErrors('note');
        $this->actingAs($staff)->post(route('identity.admin.kyc.decide', $verification), ['decision' => 'more_info', 'note' => 'The photo is blurry.']);

        $this->assertNull($user->fresh()->verified_at);
        $this->actingAs($user)->get(route('identity.verification.show'))
            ->assertInertia(fn ($page) => $page->where('latest.status', 'more_info')->where('latest.reviewNote', 'The photo is blurry.'));

        // The person can send new documents after a "more information" request.
        $this->submit($user);
    }

    public function test_identity_documents_are_visible_only_to_the_person_and_staff(): void
    {
        $user = $this->person('mentor');
        $document = $this->submit($user)->documents->first();

        $this->assertTrue($user->can('download', $document));
        $this->assertTrue($this->person('moderator')->can('download', $document));
        $this->assertFalse($this->person('mentor')->can('download', $document));
    }
}
