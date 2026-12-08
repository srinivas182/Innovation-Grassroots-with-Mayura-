<?php

namespace Tests\Feature\Syndicates;

use App\Models\User;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\Syndicate;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Platform\Integrations\Fakes\FakeMessaging;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Database\Seeders\AngelAcademySeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Storage;

/** Shared set-up for syndicate tests: a listed venture, a lead, investors, partners and signing. */
trait SyndicateFixtures
{
    private User $founder;

    private User $admin;

    private User $lead;

    private Venture $venture;

    private int $mobile = 100;

    protected function setUpSyndicates(): void
    {
        $this->seed(RolesSeeder::class);
        $this->seed(AngelAcademySeeder::class);
        Storage::fake('documents');
        $this->founder = User::factory()->create(['name' => 'Ayanda Zulu', 'mobile' => '+27821110000', 'mobile_verified_at' => now()]);
        $this->founder->assignRole('founder');
        $team = Team::create(['name' => 'Lima', 'slug' => 'lima', 'created_by' => $this->founder->id, 'invite_code' => 'LIMA01']);
        $team->members()->attach($this->founder->id, ['role' => 'lead', 'joined_at' => now()]);
        $this->venture = Venture::create(['team_id' => $team->id, 'created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Lima Water',
            'slug' => 'lima-water', 'legal_name' => 'Lima Water (Pty) Ltd', 'stage' => 'pilot', 'status' => 'live', 'listed_at' => now()]);
        // Below the milestone-plan threshold (S15), so syndicate tests need no plan.
        Pitch::create(['venture_id' => $this->venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 400000]);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->lead = $this->investor('Lerato Lead');
    }

    protected function investor(string $name, bool $fica = true): User
    {
        $user = User::factory()->create(['name' => $name, 'verified_at' => now(), 'mobile' => '+27822220'.($this->mobile++), 'mobile_verified_at' => now()]);
        $user->assignRole('investor');
        // S15.4 The investor check is passed before the first commitment.
        InvestorProfile::create(['user_id' => $user->id, 'plan' => 'member', 'onboarded_at' => now(), 'investor_category' => 'everyday', 'readiness_passed_at' => now()]);
        if ($fica) {
            FicaCheck::create(['user_id' => $user->id, 'status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'Engineer', 'proof_of_address_path' => 'x', 'expires_at' => now()->addYear()]);
        }

        return $user;
    }

    protected function goLive(): void
    {
        SiteSettings::set('deals', ['commitments_enabled' => true, 'legal_signoff_by' => 'Example Attorneys', 'legal_signoff_on' => '2026-12-01', 'minimum' => 1000]);
        $escrow = InvestmentPartner::where('key', 'escrow_com')->firstOrFail();
        $escrow->update(['enabled' => true, 'payment_instructions' => 'Pay {reference}']);
        Partners::assign('escrow', $escrow);
        $nominee = InvestmentPartner::where('key', 'gogetta')->firstOrFail();
        $nominee->update(['enabled' => true]);
        Partners::assign('nominee', $nominee);
    }

    protected function qualify(User $lead): void
    {
        app(IssueCertificate::class)->handle($lead, Course::where('slug', 'angel-investor-academy')->firstOrFail());
        $other = Venture::create(['created_by' => $this->founder->id, 'kind' => 'market_ready', 'name' => 'Earlier', 'slug' => 'earlier-'.$lead->id, 'stage' => 'pilot', 'status' => 'live']);
        $round = FundingRound::create(['venture_id' => $other->id, 'status' => 'verified', 'price_per_share' => 1, 'holders_before' => [], 'cap_table' => [], 'total_raised' => 10000, 'closed_at' => now(), 'verified_at' => now()]);
        Commitment::create(['venture_id' => $other->id, 'user_id' => $lead->id, 'amount' => 10000, 'status' => 'closed', 'round_id' => $round->id]);
    }

    protected function open(array $overrides = []): Syndicate
    {
        $this->actingAs($this->lead)->post(route('investing.syndicates.store'), [
            'name' => 'Lima Angels', 'venture_id' => $this->venture->id, 'target' => 100000, 'minimum_ticket' => 5000, 'carry_percent' => 15,
            'closes_at' => now()->addDays(30)->toDateString(), 'terms' => 'Water for 10 000 homes.', 'lead_amount' => 5000, 'conflicts' => 'None', ...$overrides,
        ])->assertSessionHasNoErrors();

        return Syndicate::latest('id')->firstOrFail();
    }

    /** Backs with the agreement signed by one-time code; returns the backing. */
    protected function backAndSign(Syndicate $syndicate, User $backer, int $amount): Commitment
    {
        $this->actingAs($backer)->post(route('investing.syndicates.back', $syndicate), ['amount' => $amount, 'risks' => true])->assertRedirect();
        $commitment = Commitment::where('syndicate_id', $syndicate->id)->where('user_id', $backer->id)->latest('id')->firstOrFail();
        $document = LegalDocument::findOrFail($commitment->legal_document_id);
        $this->actingAs($backer)->post(route('investing.sign-code'), ['channel' => 'sms']);
        $sent = app(FakeMessaging::class)->sentTo((string) $backer->mobile);
        preg_match('/(?<!\d)\d{6}(?!\d)/', json_encode(end($sent)) ?: '', $m);
        $this->actingAs($backer)->post(route('platform.legal.sign', $document), ['agree' => true, 'code' => $m[0]])->assertSessionHasNoErrors();

        return $commitment->fresh() ?? $commitment;
    }
}
