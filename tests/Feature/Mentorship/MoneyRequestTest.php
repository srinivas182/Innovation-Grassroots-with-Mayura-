<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MoneyRequest;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Models\UserNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** S30 The team asks its mentor for money with an invoice; the mentor approves, pays outside the platform and uploads proof; the team confirms. */
class MoneyRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $mentor;

    private Team $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(config('filesystems.default'));
        Storage::fake('documents');
        $this->student = User::factory()->create(['name' => 'Thandi Mokoena']);
        $this->student->assignRole('student');
        $this->mentor = User::factory()->create(['name' => 'Sipho Ndlovu', 'verified_at' => now()]);
        $this->mentor->assignRole('mentor');
        $this->team = Team::create(['name' => 'Solar fridges', 'slug' => 'solar-fridges', 'invite_code' => 'SOLAR1', 'created_by' => $this->student->id]);
        $this->team->members()->attach($this->student->id, ['role' => 'lead', 'joined_at' => now()]);
        Mentorship::create(['team_id' => $this->team->id, 'mentor_id' => $this->mentor->id, 'started_at' => now()]);
    }

    private function ask(array $extra = []): MoneyRequest
    {
        $this->actingAs($this->student)->post('/teams/solar-fridges/money', [
            'category' => 'prototype', 'amount' => 8000, 'purpose' => 'Solar panel and compressor for the first fridge prototype', 'payee' => 'supplier',
            'supplier_name' => 'Sun Parts CC', 'invoice' => UploadedFile::fake()->create('invoice.pdf', 40, 'application/pdf'), ...$extra,
        ])->assertSessionHasNoErrors();

        return MoneyRequest::latest('id')->firstOrFail();
    }

    public function test_request_approve_pay_with_proof_and_confirm_lands_in_the_ledger(): void
    {
        $money = $this->ask();
        $this->assertTrue(UserNotification::where('user_id', $this->mentor->id)->where('title', 'Solar fridges asked you for R8 000')->exists());

        // Only the mentor decides; the team cannot mark it paid.
        $this->actingAs($this->student)->post("/teams/solar-fridges/money/{$money->id}/decide", ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/paid", ['paid_on' => now()->toDateString(), 'payment_reference' => 'FNB-778812'])
            ->assertSessionHasErrors('proof');
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/paid", [
            'paid_on' => now()->toDateString(), 'payment_reference' => 'FNB-778812', 'proof' => UploadedFile::fake()->create('pop.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $money->fresh()?->status);

        // The team sees the invoice and the proof, and confirms it arrived.
        $this->actingAs($this->student)->get("/teams/solar-fridges/money/{$money->id}/proof")->assertOk();
        $this->actingAs($this->student)->get('/teams/solar-fridges/mentor-investment')->assertInertia(fn (Assert $p) => $p
            ->where('requests.0.status', 'paid')->where('requests.0.reference', 'FNB-778812')->where('canRequest', true));
        $this->actingAs($this->student)->post("/teams/solar-fridges/money/{$money->id}/confirm", ['received' => true])->assertSessionHasNoErrors();

        $entry = MentorInvestment::sole();
        $this->assertSame([8000, 'prototype', $this->mentor->id, null], [$entry->amount, $entry->category, $entry->mentor_id, $entry->verified_at]);
        $this->assertNotNull($entry->receipt_path);
        $this->assertSame(['received', $entry->id], [$money->fresh()?->status, $money->fresh()?->mentor_investment_id]);

        // Strangers see nothing.
        $this->actingAs(User::factory()->create())->get("/teams/solar-fridges/money/{$money->id}/invoice")->assertForbidden();
    }

    public function test_student_bank_details_are_encrypted_and_only_the_paying_mentor_sees_them_and_a_missing_payment_reaches_hq(): void
    {
        $money = $this->ask(['payee' => 'student', 'supplier_name' => '', 'bank' => 'Capitec', 'holder' => 'T Mokoena', 'account' => '1234567890', 'branch' => '470010']);
        $this->assertStringNotContainsString('1234567890', (string) DB::table('mentor_money_requests')->value('bank_details'));
        $this->actingAs($this->student)->get('/teams/solar-fridges/mentor-investment')->assertInertia(fn (Assert $p) => $p->where('requests.0.bank.account', '•••• 7890'));

        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/decide", ['decision' => 'approve']);
        $this->actingAs($this->mentor)->get('/teams/solar-fridges/mentor-investment')->assertInertia(fn (Assert $p) => $p->where('requests.0.bank.account', '1234567890'));
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/paid", [
            'paid_on' => now()->toDateString(), 'payment_reference' => 'ABSA-1', 'proof' => UploadedFile::fake()->image('pop.jpg'),
        ]);

        $this->actingAs($this->student)->post("/teams/solar-fridges/money/{$money->id}/confirm", ['received' => false])->assertSessionHasErrors('note');
        $this->actingAs($this->student)->post("/teams/solar-fridges/money/{$money->id}/confirm", ['received' => false, 'note' => 'Nothing in my account yet.']);
        $this->assertSame('problem', $money->fresh()?->status);
        $this->assertSame(0, MentorInvestment::count());

        $staff = User::factory()->create();
        $staff->assignRole('moderator');
        $this->actingAs($staff)->get('/admin/mentor-investments')->assertInertia(fn (Assert $p) => $p->where('problems.0.note', 'Nothing in my account yet.'));
    }

    public function test_declining_needs_a_reason_and_requests_need_an_invoice(): void
    {
        $this->actingAs($this->student)->post('/teams/solar-fridges/money', ['category' => 'prototype', 'amount' => 500, 'purpose' => 'Paint and wire for the box', 'payee' => 'supplier', 'supplier_name' => 'Build It'])
            ->assertSessionHasErrors('invoice');
        $money = $this->ask();
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/decide", ['decision' => 'decline'])->assertSessionHasErrors('note');
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/decide", ['decision' => 'decline', 'note' => 'Get a second quote first.'])->assertSessionHasNoErrors();
        $this->assertTrue(UserNotification::where('user_id', $this->student->id)->where('body', 'Get a second quote first.')->exists());
        $this->actingAs($this->mentor)->post("/teams/solar-fridges/money/{$money->id}/paid", ['paid_on' => now()->toDateString(), 'payment_reference' => 'x'])->assertStatus(409);
    }
}
