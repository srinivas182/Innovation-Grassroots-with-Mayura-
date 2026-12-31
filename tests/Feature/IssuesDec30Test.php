<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\RecordSignature;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Ventures\Enums\VentureStatus;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReview;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S58 Issues reported on 30 Dec 2026. */
class IssuesDec30Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
    }

    /** @return array{User, User, Team, Mentorship} */
    private function mentoredTeam(): array
    {
        $lead = User::factory()->create(['name' => 'Abhishek', 'active_role' => 'student']);
        $lead->assignRole('student');
        $mentor = User::factory()->create(['name' => 'Mohit', 'active_role' => 'mentor']);
        $mentor->assignRole('mentor');
        $team = Team::create(['name' => "Abhishek's idea", 'slug' => 'abhi', 'created_by' => $lead->id, 'invite_code' => 'ABHI01']);
        $team->members()->attach($lead->id, ['role' => 'lead', 'joined_at' => now()]);
        $m = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'started_at' => now(), 'status' => 'active']);

        return [$lead, $mentor, $team, $m];
    }

    public function test_the_team_adds_its_prototype_in_the_workspace_and_both_sides_can_then_sign_it(): void
    {
        [$lead, $mentor, $team, $m] = $this->mentoredTeam();
        $record = fn (User $u) => $this->actingAs($u)->get('/teams/abhi/workspace/record');
        $record($lead)->assertInertia(fn (Assert $p) => $p->where('items', fn ($items) => collect($items)->firstWhere('key', 'confirm:prototype')['needsPrototype'] === true));

        // Only a team member adds it, at level 3 or more.
        $this->actingAs($mentor)->post('/teams/abhi/workspace/record/prototype', ['level' => 3, 'users_tested' => 4, 'summary' => 'A solar pump that fills a tank.'])->assertForbidden();
        $this->actingAs($lead)->post('/teams/abhi/workspace/record/prototype', ['level' => 2, 'users_tested' => 4, 'summary' => 'short'])
            ->assertSessionHasErrors(['level', 'summary']);
        $this->actingAs($lead)->post('/teams/abhi/workspace/record/prototype', ['level' => 3, 'users_tested' => 4, 'summary' => 'A solar pump that fills a 200 litre tank a day.'])
            ->assertSessionHas('status', 'Prototype added. Now sign “Prototype complete”; your mentor was asked to sign too.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $mentor->id, 'action_url' => '/teams/abhi/workspace/record#journey']);

        foreach ([$lead, $mentor] as $person) {
            $this->actingAs($person)->post('/teams/abhi/workspace/record/sign', ['item' => 'confirm:prototype', 'confirm' => true])->assertSessionHasNoErrors();
        }
        $this->assertSame(2, RecordSignature::where('mentorship_id', $m->id)->where('item', 'confirm:prototype')->count());
        $this->actingAs($lead)->get('/teams/abhi/workspace/market')->assertInertia(fn (Assert $p) => $p->where('journey.0.done', true)->where('journey.1.done', true));
    }

    public function test_the_buyer_says_they_paid_and_hq_confirms_it_from_the_escrow_page(): void
    {
        $seller = User::factory()->create(['name' => 'Abhishek']);
        $buyer = User::factory()->create(['name' => 'Surbhi']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $idea = Idea::create(['owner_id' => $seller->id, 'slug' => 'abhi-idea', 'title' => 'Abhishek Idea', 'teaser' => str_repeat('Farming tips. ', 4), 'body' => str_repeat('How. ', 50),
            'sector' => 'agriculture', 'deal' => 'sale', 'asking_price' => 5000, 'status' => 'listed', 'registered_at' => now()]);
        $offer = IdeaOffer::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'deal' => 'sale', 'amount' => 5000, 'status' => 'concluded', 'concluded_at' => now(),
            'commission_percent' => 10, 'commission_amount' => 500, 'escrow_reference' => 'GE-IDEA-000002']);

        $this->actingAs($seller)->post(route('ventures.idea-offers.paid', $offer))->assertForbidden();
        $this->actingAs($buyer)->post(route('ventures.idea-offers.paid', $offer), ['note' => 'FNB ref 123'])->assertSessionHasErrors('proof');
        $this->actingAs($buyer)->post(route('ventures.idea-offers.paid', $offer), ['note' => 'FNB ref 123', 'proof' => UploadedFile::fake()->createWithContent('pop.pdf', '%PDF-1.4 proof')])
            ->assertSessionHas('status', 'Proof of payment sent. HQ checks it with the escrow partner and completes the transaction; you will be told.');
        $this->assertDatabaseHas('user_notifications', ['user_id' => $admin->id, 'action_url' => '/admin/escrow#idea-sales']);

        $this->actingAs($admin)->get('/admin/escrow')->assertInertia(fn (Assert $p) => $p->has('ideaSales', 1)->where('ideaSales.0.step', 'received')
            ->where('ideaSales.0.reference', 'GE-IDEA-000002')->whereNot('ideaSales.0.buyerPaid', null));
        $this->actingAs($admin)->post(route('ventures.admin.idea-deals.act', $offer), ['action' => 'received', 'note' => 'TradeSafe 998',
            'receipt' => UploadedFile::fake()->createWithContent('receipt.pdf', '%PDF-1.4 receipt')])
            ->assertSessionHas('status', 'Transaction completed. The invoice and completion certificate were issued; the buyer and the seller can see them.');
        $this->assertSame('transferred', $offer->fresh()?->status);
        $this->actingAs($admin)->get('/admin/escrow')->assertInertia(fn (Assert $p) => $p->where('ideaSales.0.step', 'released'));
    }

    public function test_a_submitted_venture_goes_into_hqs_review_queue_and_uploads_are_checked(): void
    {
        $founder = User::factory()->create(['active_role' => 'founder']);
        $founder->assignRole('founder');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $this->actingAs($founder)->post(route('ventures.store'), ['sector' => 'agriculture', 'province' => 'gauteng', 'kind' => 'market_ready', 'name' => 'Abhi venture', 'tagline' => 'Agriculture venture',
            'description' => 'Cold rooms for farmers in small towns.', 'legal_name' => 'Abhi company', 'cipc_number' => '2021/123457/07', 'stage' => 'idea',
            'black_ownership' => 50, 'black_women_ownership' => 50, 'black_youth_ownership' => 50])->assertSessionHasNoErrors();
        $venture = Venture::where('name', 'Abhi venture')->firstOrFail();
        [$company, $financial] = $venture->folders()->orderBy('position')->take(2)->get()->all();

        $file = UploadedFile::fake()->createWithContent('cipc.pdf', '%PDF-1.4 '.str_repeat('cipc certificate ', 200));
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => $file, 'folder_id' => $company->id])->assertSessionHasNoErrors();
        $again = UploadedFile::fake()->createWithContent('copy.pdf', '%PDF-1.4 '.str_repeat('cipc certificate ', 200));
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => $again, 'folder_id' => $financial->id])
            ->assertSessionHasErrors(['file' => 'You already uploaded this file to Company. Each folder needs its own document, for example the CIPC certificate in Company and bank statements in Financial.']);
        $tiny = UploadedFile::fake()->createWithContent('empty.pdf', '');
        $this->actingAs($founder)->post(route('ventures.documents.store', $venture), ['file' => $tiny, 'folder_id' => $financial->id])->assertSessionHasErrors('file');
        $this->assertSame(1, $venture->documents()->count());

        $this->fillRequiredFolders($venture);
        $this->actingAs($founder)->post(route('ventures.submit', $venture))->assertRedirect(route('ventures.index'));
        $this->assertSame(VentureStatus::InReview, $venture->fresh()?->status);
        $review = VentureReview::where('venture_id', $venture->id)->firstOrFail();
        $this->assertSame('queued', $review->status);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $moderator->id, 'action_url' => '/admin/reviews/'.$review->id]);
        $this->actingAs($moderator)->get('/admin/reviews')->assertInertia(fn (Assert $p) => $p->has('active', 1)->where('active.0.venture', 'Abhi venture'));
    }
}
