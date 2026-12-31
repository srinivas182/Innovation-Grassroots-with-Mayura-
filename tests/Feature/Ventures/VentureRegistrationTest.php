<?php

namespace Tests\Feature\Ventures;

use App\Models\User;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VentureRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    private function founder(): User
    {
        $user = User::factory()->create(['active_role' => 'founder']);
        $user->assignRole('founder');

        return $user;
    }

    /** @return array<string, mixed> */
    private function company(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'market_ready',
            'name' => 'Lima Cold Rooms',
            'tagline' => 'Solar cold rooms for small farmers',
            'description' => 'Farmers lose a third of their harvest. We rent solar cold rooms by the crate.',
            'legal_name' => 'Lima Cold Rooms (Pty) Ltd',
            'cipc_number' => '2021/123456/07',
            'stage' => 'pilot',
            'sector' => 'agriculture',
            'province' => 'limpopo',
        ], $overrides);
    }

    private function registerVenture(User $founder): Venture
    {
        $this->actingAs($founder)->post(route('ventures.store'), $this->company())->assertSessionHasNoErrors();

        return Venture::where('name', 'Lima Cold Rooms')->firstOrFail();
    }

    public function test_founder_home_shows_an_empty_state_then_ventures(): void
    {
        $founder = $this->founder();

        $this->actingAs($founder)->get('/ventures')->assertOk()
            ->assertInertia(fn ($page) => $page->component('ventures/index')->has('ventures', 0)->where('canCreate', true));

        $this->registerVenture($founder);

        $this->actingAs($founder)->get('/ventures')
            ->assertInertia(fn ($page) => $page->has('ventures', 1)->where('ventures.0.status', 'draft'));
    }

    public function test_registering_creates_a_draft_with_founder_and_data_room_folders(): void
    {
        $founder = $this->founder();

        $response = $this->actingAs($founder)->post(route('ventures.store'), $this->company());
        $venture = Venture::firstOrFail();

        $response->assertRedirect(route('ventures.setup', [$venture, 'people']));
        $this->assertSame(VentureStatus::Draft, $venture->status);
        $this->assertSame('lima-cold-rooms', $venture->slug);
        $this->assertSame(['Company', 'Financial', 'Legal', 'Intellectual property', 'Team'], $venture->folders->pluck('name')->all());
        $this->assertTrue($venture->people()->where('user_id', $founder->id)->where('is_founder', true)->exists());
        $this->assertDatabaseHas('audit_events', ['action' => 'venture.created']);
    }

    public function test_cipc_number_format_is_checked(): void
    {
        $this->actingAs($this->founder())->post(route('ventures.store'), $this->company(['cipc_number' => '123456']))
            ->assertSessionHasErrors('cipc_number');
    }

    public function test_only_founders_register_businesses_and_only_team_leads_register_projects(): void
    {
        $student = User::factory()->create();
        $student->assignRole('student');

        $this->actingAs($student)->get(route('ventures.create'))->assertForbidden();
        $this->actingAs($student)->post(route('ventures.store'), $this->company())->assertForbidden();

        $team = Team::create(['name' => 'Grade 11 Robotics', 'slug' => 'g11-robotics', 'created_by' => $student->id]);
        $team->members()->attach($student->id, ['role' => 'lead', 'joined_at' => now()]);

        $this->actingAs($student)->post(route('ventures.store'), $this->company(['kind' => 'market_ready']))->assertForbidden();
        $this->actingAs($student)->post(route('ventures.store'), $this->company(['kind' => 'team_project', 'team_id' => $team->id, 'cipc_number' => null]))
            ->assertSessionHasNoErrors();

        $venture = Venture::firstOrFail();
        $this->assertSame($team->id, $venture->team_id);

        $teammate = User::factory()->create();
        $team->members()->attach($teammate->id, ['role' => 'member', 'joined_at' => now()]);
        $this->actingAs($teammate)->get(route('ventures.setup', [$venture, 'company']))->assertOk();
    }

    public function test_only_the_ventures_founders_can_see_or_edit_it(): void
    {
        $venture = $this->registerVenture($this->founder());
        $stranger = $this->founder();

        $this->actingAs($stranger)->get(route('ventures.setup', [$venture, 'company']))->assertForbidden();
        $this->actingAs($stranger)->patch(route('ventures.update', $venture), $this->company(['name' => 'Hijacked']))->assertForbidden();
        $this->actingAs($stranger)->get('/ventures')->assertInertia(fn ($page) => $page->has('ventures', 0));
    }

    public function test_people_shareholding_cannot_exceed_100_percent(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);
        $founderRow = $venture->people()->firstOrFail();

        $this->actingAs($founder)->put(route('ventures.people.update', $venture), ['people' => [
            ['id' => $founderRow->id, 'name' => $founder->name, 'role' => 'both', 'shareholding' => 60],
            ['name' => 'Sipho Ndlovu', 'role' => 'shareholder', 'shareholding' => 45],
        ]])->assertSessionHasErrors('people');

        $this->actingAs($founder)->put(route('ventures.people.update', $venture), ['people' => [
            ['id' => $founderRow->id, 'name' => $founder->name, 'role' => 'both', 'shareholding' => 60],
            ['name' => 'Sipho Ndlovu', 'role' => 'shareholder', 'shareholding' => 40],
        ]])->assertRedirect(route('ventures.setup', [$venture, 'documents']));

        $this->assertSame(2, $venture->people()->count());

        // Founders cannot be removed by leaving them out of the list.
        $this->actingAs($founder)->put(route('ventures.people.update', $venture), ['people' => [
            ['name' => 'Sipho Ndlovu', 'role' => 'shareholder', 'shareholding' => 40],
        ]]);
        $this->assertTrue($venture->people()->where('user_id', $founder->id)->exists());
    }

    public function test_documents_are_stored_privately_with_a_checksum(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);
        $folder = $venture->folders()->where('name', 'Company')->firstOrFail();

        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), [
            'file' => UploadedFile::fake()->create('CIPC certificate.pdf', 120, 'application/pdf'),
            'folder_id' => $folder->id,
        ])->assertSessionHasNoErrors();

        $document = $venture->documents()->firstOrFail();
        $this->assertSame('CIPC certificate.pdf', $document->original_name);
        $this->assertSame($folder->id, $document->folder_id);
        $this->assertSame(64, strlen($document->checksum));
        $this->assertStringNotContainsString('CIPC', $document->path, 'Stored names are random.');
        Storage::disk('documents')->assertExists($document->path);
        $this->assertArrayNotHasKey('path', $document->toArray());
    }

    public function test_uploads_are_limited_by_type_size_and_folder(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);
        $folder = $venture->folders()->firstOrFail();
        $otherFolder = $this->registerOtherVenture()->folders()->firstOrFail();

        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => UploadedFile::fake()->create('run.exe', 10), 'folder_id' => $folder->id])
            ->assertSessionHasErrors('file');
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => UploadedFile::fake()->create('big.pdf', 21000, 'application/pdf'), 'folder_id' => $folder->id])
            ->assertSessionHasErrors('file');
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'folder_id' => $otherFolder->id])
            ->assertSessionHasErrors('folder_id');
    }

    private function registerOtherVenture(): Venture
    {
        $other = $this->founder();
        $this->actingAs($other)->post(route('ventures.store'), $this->company(['name' => 'Other Co', 'cipc_number' => '2020/654321/07']));

        return Venture::where('name', 'Other Co')->firstOrFail();
    }

    public function test_downloads_need_a_signed_link_and_permission(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), [
            'file' => UploadedFile::fake()->createWithContent('plan.pdf', '%PDF-1.4 plan'),
            'folder_id' => $venture->folders()->firstOrFail()->id,
        ]);
        $document = $venture->documents()->firstOrFail();

        $this->actingAs($founder)->get(route('ventures.documents.download', $document))->assertForbidden();

        $url = $this->actingAs($founder)->get(route('ventures.setup', [$venture, 'documents']))
            ->viewData('page')['props']['venture']['folders'][0]['documents'][0]['url'];

        $response = $this->actingAs($founder)->get($url);
        $response->assertOk()->assertDownload('plan.pdf');
        $this->assertSame('%PDF-1.4 plan', $response->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => 'document.downloaded']);

        $this->actingAs($this->founder())->get($url)->assertForbidden();

        $this->travel(6)->minutes();
        $this->actingAs($founder)->get($url)->assertForbidden();
    }

    public function test_deleting_a_document_removes_the_file(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), [
            'file' => UploadedFile::fake()->image('logo.png'), 'folder_id' => $venture->folders()->firstOrFail()->id,
        ]);
        $document = $venture->documents()->firstOrFail();

        $this->actingAs($this->founder())->delete(route('ventures.documents.destroy', $document))->assertForbidden();
        $this->actingAs($founder)->delete(route('ventures.documents.destroy', $document));

        Storage::disk('documents')->assertMissing($document->path);
        $this->assertSoftDeleted($document);
    }

    public function test_submitting_for_review_needs_the_basics(): void
    {
        $founder = $this->founder();
        $venture = $this->registerVenture($founder);

        $this->actingAs($founder)->post(route('ventures.submit', $venture))->assertSessionHasErrors('submit');

        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), [
            'file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'folder_id' => $venture->folders()->firstOrFail()->id,
        ]);
        // S64 One document is not enough: Company, Financial, Legal and Intellectual property each need one.
        $this->actingAs($founder)->post(route('ventures.submit', $venture))
            ->assertSessionHasErrors(['submit' => 'Before submitting, add a document in Financial, Legal, Intellectual property.']);
        $this->fillRequiredFolders($venture);
        $this->actingAs($founder)->post(route('ventures.submit', $venture))->assertRedirect(route('ventures.index'));

        $venture->refresh();
        $this->assertSame(VentureStatus::InReview, $venture->status);
        $this->assertNotNull($venture->submitted_at);
    }
}
