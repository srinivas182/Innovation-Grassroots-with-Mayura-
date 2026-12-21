<?php

namespace Tests\Feature\Ecosystem;

use App\Models\User;
use App\Modules\Ecosystem\Enums\OrganisationType;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Sponsors\SponsorProfile;
use App\Modules\Identity\Models\MemberCheck;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\SignUpDetails;
use Tests\TestCase;

/** S27 Every South African campus listed, one campus ambassador a campus, and sponsors who sign up themselves. */
class CampusesAndSponsorsTest extends TestCase
{
    use RefreshDatabase;
    use SignUpDetails;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake('documents');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('moderator');
    }

    private function signUp(string $key, string $role, array $extra = [], ?string $fails = null): ?User
    {
        $email = $key.'@example.com';
        auth()->logout();
        $response = $this->post('/register', [
            'name' => 'Lerato '.ucfirst($key), 'email' => $email, 'mobile' => '082 555 '.str_pad((string) (crc32($key) % 10000), 4, '0', STR_PAD_LEFT),
            'date_of_birth' => now()->subYears(21)->toDateString(), 'password' => 'password', 'password_confirmation' => 'password',
            'roles' => [$role], 'accept_terms' => true, 'accept_data' => true, ...self::aboutYou(), ...$extra,
        ]);
        auth()->logout();
        if ($fails !== null) {
            $response->assertSessionHasErrors($fails);

            return null;
        }
        $response->assertSessionHasNoErrors();
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['mobile_verified_at' => now(), 'email_verified_at' => now()])->save();

        return $user->fresh();
    }

    private function sendForChecking(User $user, bool $registration = false): MemberCheck
    {
        $this->actingAs($user)->post(route('identity.verification.store'), [
            'id_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'), 'selfie' => UploadedFile::fake()->image('me.jpg'), 'from' => 'trust',
        ]);
        $this->actingAs($user)->post(route('identity.trust.conduct'), ['accept' => true])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('identity.trust.criminal-consent'), ['accept' => true])->assertSessionHasNoErrors();
        if ($registration) {
            $this->actingAs($user)->post(route('identity.trust.upload'), ['kind' => 'registration', 'file' => UploadedFile::fake()->create('reg.pdf', 50, 'application/pdf')]);
        }
        $this->actingAs($user)->post(route('identity.trust.send'))->assertSessionHasNoErrors();
        $check = MemberCheck::where('user_id', $user->id)->sole();
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/criminal", ['result' => 'clear', 'reference' => 'SAPS-9'])->assertSessionHasNoErrors();

        return $check;
    }

    public function test_every_public_university_and_tvet_college_is_listed(): void
    {
        $this->assertSame(26, Campus::where('kind', 'university')->distinct()->count('institution'));
        $this->assertSame(50, Campus::where('kind', 'tvet')->distinct()->count('institution'));
        $this->assertGreaterThan(90, Campus::where('kind', 'university')->count());
        $this->assertSame(9, Campus::distinct()->count('province'));
        $this->get('/register')->assertInertia(fn (Assert $p) => $p->has('campuses', Campus::count())->has('sponsorTypes'));
    }

    public function test_one_ambassador_a_campus_from_sign_up_to_hq_approval(): void
    {
        $campus = Campus::where('institution', 'University of Johannesburg')->where('name', 'Soweto Campus')->sole();
        $first = $this->signUp('first', 'campus_ambassador', ['campus_id' => $campus->id]);
        $this->assertNotNull($first);
        $this->assertSame([$first->id, Campus::PENDING], [$campus->fresh()?->ambassador_id, $campus->fresh()?->ambassador_status]);

        // The campus is taken while HQ checks the first ambassador.
        $this->signUp('second', 'campus_ambassador', ['campus_id' => $campus->id], fails: 'campus_id');
        $this->assertNull(User::where('email', 'second@example.com')->first());
        $this->get('/register')->assertInertia(fn (Assert $p) => $p->where('campuses', fn ($list) => collect($list)->firstWhere('id', $campus->id)['taken'] === true));

        // Ambassadors are held for the Verified member check, which shows their campus.
        $this->actingAs($first)->get('/dashboard')->assertRedirect(route('identity.trust.show'));
        $this->actingAs($first)->get('/trust-check')->assertInertia(fn (Assert $p) => $p
            ->where('steps', fn ($steps) => collect($steps)->firstWhere('key', 'campus')['passed'] === true)->where('campusId', $campus->id));
        $check = $this->sendForChecking($first);
        $this->actingAs($this->staff)->get("/admin/verifications/{$check->id}")->assertInertia(fn (Assert $p) => $p->where('person.campus', 'University of Johannesburg · Soweto Campus'));
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();

        $campus->refresh();
        $chapter = Organisation::findOrFail($campus->organisation_id);
        $this->assertSame([Campus::ACTIVE, OrganisationType::CampusChapter], [$campus->ambassador_status, $chapter->type]);
        $this->assertTrue($chapter->members()->where('users.id', $first->id)->wherePivot('role', 'ambassador')->exists());
        $this->assertTrue(ReferralCode::where('user_id', $first->id)->where('organisation_id', $chapter->id)->exists());
        $this->assertTrue($first->fresh()?->hasRole('campus_ambassador'));

        // A chapter admin cannot add a second ambassador to the same campus.
        $other = User::factory()->create();
        $this->actingAs($this->staff)->post("/organisations/{$chapter->slug}/ambassadors", ['email' => $other->email])->assertSessionHasErrors('email');

        // HQ frees the campus, and someone else can take it.
        $this->actingAs($this->staff)->post("/admin/campuses/{$campus->id}/release")->assertSessionHasNoErrors();
        $this->assertNull($campus->fresh()?->ambassador_id);
        $this->assertFalse($chapter->members()->where('users.id', $first->id)->wherePivot('role', 'ambassador')->exists());
        $this->assertNotNull($this->signUp('third', 'campus_ambassador', ['campus_id' => $campus->id]));
    }

    public function test_a_rejected_ambassador_frees_the_campus(): void
    {
        $campus = Campus::where('kind', 'tvet')->firstOrFail();
        $person = $this->signUp('reject', 'campus_ambassador', ['campus_id' => $campus->id]);
        $this->assertNotNull($person);
        $check = $this->sendForChecking($person);
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'reject', 'note' => 'Not a student here.'])->assertSessionHasNoErrors();
        $this->assertNull($campus->fresh()?->ambassador_id);
    }

    public function test_a_sponsor_signs_up_and_gets_the_sponsor_portal_once_hq_approves(): void
    {
        // The sponsor type is required.
        $this->signUp('sponsor', 'sponsor', ['organisation_name' => 'Gauteng Department of Economic Development'], fails: 'sponsor_type');
        $this->assertNull(User::where('email', 'sponsor@example.com')->first());

        $sponsor = $this->signUp('funder', 'sponsor', ['organisation_name' => 'Gauteng Department of Economic Development', 'sponsor_type' => 'government_department']);
        $this->assertNotNull($sponsor);
        $this->assertTrue($sponsor->hasRole('organisation_admin'));
        $this->assertSame('sponsor', $sponsor->profile?->joined_as);
        $this->actingAs($sponsor)->get('/trust-check')->assertInertia(fn (Assert $p) => $p->where('role.label', 'Sponsor / funder'));
        $this->actingAs($sponsor)->get('/sponsor')->assertRedirect(route('identity.trust.show'));

        $check = $this->sendForChecking($sponsor, registration: true);
        $this->actingAs($this->staff)->get('/admin/verifications')->assertInertia(fn (Assert $p) => $p->where('rows.0.role', 'Sponsor / funder'));
        $this->actingAs($this->staff)->post("/admin/verifications/{$check->id}/decision", ['decision' => 'approve'])->assertSessionHasNoErrors();

        $organisation = Organisation::where('name', 'Gauteng Department of Economic Development')->sole();
        $this->assertSame(OrganisationType::GovernmentDepartment, $organisation->type);
        $this->assertNotNull($organisation->verified_at);
        $this->assertTrue(SponsorProfile::where('organisation_id', $organisation->id)->exists());
        $this->actingAs($sponsor->fresh() ?? $sponsor)->get('/sponsor')->assertOk();
    }

    public function test_students_choose_their_campus_and_many_students_share_one(): void
    {
        $campus = Campus::where('institution', 'Tshwane University of Technology')->firstOrFail();
        foreach (['amo', 'bongi'] as $key) {
            $student = $this->signUp($key, 'innovator', ['innovator_type' => 'university', 'campus_id' => $campus->id, 'study_year' => 2,
                'idea_summary' => 'A water filter that schools can build themselves.', 'industries' => ['water_sanitation'], 'assistance' => ['funding']]);
            $this->assertSame([$campus->id, $campus->label()], [$student?->profile?->campus_id, $student?->profile?->institution]);
        }
        $this->assertNull($campus->fresh()?->ambassador_id);

        // Not on the list: they type it. Too short an idea is turned back.
        $typed = $this->signUp('cara', 'innovator', ['innovator_type' => 'university', 'institution' => 'Boston City Campus, Pretoria',
            'idea_summary' => 'A water filter that schools can build themselves.', 'industries' => ['water_sanitation'], 'assistance' => ['funding']]);
        $this->assertSame([null, 'Boston City Campus, Pretoria'], [$typed?->profile?->campus_id, $typed?->profile?->institution]);
        $this->signUp('dumi', 'innovator', ['innovator_type' => 'university', 'campus_id' => $campus->id,
            'idea_summary' => 'Water filters.', 'industries' => ['water_sanitation'], 'assistance' => ['funding']], fails: 'idea_summary');
    }

    public function test_hq_manages_the_campus_list(): void
    {
        $this->actingAs($this->staff)->get('/admin/campuses?province=limpopo&kind=university')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/campuses')->where('campuses.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['province'] === 'limpopo' && $r['kind'] === 'university')));
        $this->actingAs($this->staff)->post('/admin/campuses', ['institution' => 'Ekurhuleni East TVET College', 'name' => 'Kwa-Thema Campus', 'town' => 'Springs', 'province' => 'gauteng', 'kind' => 'tvet'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->post('/admin/campuses', ['institution' => 'Ekurhuleni East TVET College', 'name' => 'Kwa-Thema Campus', 'province' => 'gauteng', 'kind' => 'tvet'])
            ->assertSessionHasErrors('name');

        $csv = "institution,campus,town,province,kind\nEkurhuleni East TVET College,Daveyton Campus,Daveyton,Gauteng,tvet\nEkurhuleni East TVET College,Kwa-Thema Campus,Springs,gauteng,tvet\nNowhere College,Main,,Atlantis,tvet\n";
        $this->actingAs($this->staff)->post('/admin/campuses/import', ['file' => UploadedFile::fake()->createWithContent('campuses.csv', $csv)])
            ->assertSessionHas('success', '1 campuses added. Rows skipped (missing name or unknown province): 4.');

        $hidden = Campus::where('name', 'Daveyton Campus')->sole();
        $this->actingAs($this->staff)->patch("/admin/campuses/{$hidden->id}", ['active' => false])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/register')->assertInertia(fn (Assert $p) => $p->where('campuses', fn ($list) => collect($list)->where('id', $hidden->id)->isEmpty()));

        $student = User::factory()->create();
        $this->actingAs($student)->get('/admin/campuses')->assertForbidden();
    }
}
