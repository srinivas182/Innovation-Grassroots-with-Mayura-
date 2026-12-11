<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Staging only: everything a prospect demo needs on top of DemoSeeder, with Phase 2 switched on so
 * the investor can commit, sign by code and pay into (sandbox) escrow, and lead a syndicate.
 * The legal sign-off it records is marked DEMO; it never runs on production.
 */
class DemoShowcaseSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->environment('production'), 403, 'The demo showcase never runs on production.');
        $this->call(DemoSeeder::class);
        $people = collect(DemoSeeder::PEOPLE)->map(fn (array $p): User => User::where('email', $p[1])->firstOrFail());

        // Investing on, with partners in their manual (staff-recorded) mode: no real money moves.
        SiteSettings::set('deals', [...(array) SiteSettings::get('deals'), 'commitments_enabled' => true,
            'legal_signoff_by' => 'DEMO ONLY: not a real legal sign-off', 'legal_signoff_on' => now()->toDateString(), 'minimum' => 1000]);
        foreach (['escrow' => 'escrow_com', 'nominee' => 'gogetta', 'fica' => 'easyequities'] as $role => $key) {
            $partner = InvestmentPartner::where('key', $key)->firstOrFail();
            $partner->update(['enabled' => true, 'mode' => 'sandbox', 'payment_instructions' => 'DEMO: pay with reference {reference}. No real payment is needed.']);
            Partners::assign($role, $partner);
        }

        // The demo investor is ready to commit and to lead a syndicate.
        $investor = $people['investor'];
        InvestorProfile::where('user_id', $investor->id)->update(['investor_category' => 'everyday', 'readiness_passed_at' => now()]);
        FicaCheck::firstOrCreate(['user_id' => $investor->id], ['status' => 'verified', 'source_of_funds' => 'salary', 'source_details' => 'Demo engineer',
            'proof_of_address_path' => 'demo', 'expires_at' => now()->addYear()]);
        $academy = Course::where('slug', 'angel-investor-academy')->first();
        if ($academy !== null) {
            app(IssueCertificate::class)->handle($investor, $academy);
        }

        // A second venture with an open round below the milestone-plan threshold.
        $founder = $people['founder'];
        $team = Team::firstOrCreate(['slug' => 'demo-kasi-solar'], ['name' => 'Kasi Solar team', 'created_by' => $founder->id, 'invite_code' => 'DEMO02']);
        $team->members()->syncWithoutDetaching([$founder->id => ['role' => 'lead', 'joined_at' => now()]]);
        $venture = Venture::firstOrCreate(['slug' => 'demo-kasi-solar'], [
            'team_id' => $team->id, 'created_by' => $founder->id, 'kind' => 'market_ready', 'name' => 'Kasi Solar', 'tagline' => 'Pay-as-you-go solar for spaza shops',
            'description' => 'Kasi Solar rents solar kits to township spaza shops, paid weekly by phone, so fridges keep running through load-shedding.',
            'legal_name' => 'Kasi Solar (Pty) Ltd', 'cipc_number' => '2023/654321/07', 'stage' => 'raise', 'status' => 'live', 'sector' => 'energy',
            'province' => 'gauteng', 'listed_at' => now()->subWeeks(2), 'submitted_at' => now()->subMonth(),
        ]);
        Pitch::firstOrCreate(['venture_id' => $venture->id], ['status' => 'listed', 'deal_type' => 'equity', 'amount' => 300000,
            'story' => 'Spaza owners lose stock every time the power goes. 120 shops are on the waiting list.']);

        VentureJob::firstOrCreate(['slug' => 'demo-solar-installer-learnership'], [
            'venture_id' => $venture->id, 'posted_by' => $founder->id, 'title' => 'Solar installer learnership', 'kind' => 'learnership',
            'description' => 'Twelve months learning to install and service solar kits, with a stipend and a recognised qualification.',
            'pay_amount' => 4500, 'pay_period' => 'month', 'province' => 'gauteng', 'remote' => false, 'skills' => ['electrical', 'customer service'],
            'closes_on' => now()->addMonth()->toDateString(), 'status' => 'open',
        ]);

        $organisation = Organisation::where('slug', 'demo-big-bank')->first();
        Event::firstOrCreate(['slug' => 'demo-day-gauteng'], [
            'organisation_id' => $organisation?->id, 'created_by' => $people['admin']->id, 'title' => 'Gauteng demo day', 'kind' => 'demo_day',
            'description' => 'Five ventures pitch to investors and corporate buyers.', 'starts_at' => now()->addWeeks(2)->setTime(14, 0),
            'ends_at' => now()->addWeeks(2)->setTime(17, 0), 'location' => 'Johannesburg', 'online' => true, 'capacity' => 120, 'published_at' => now(),
        ]);

        $this->sprintNineteen($people, $venture);
    }

    /**
     * S19 Prospect feedback: students and innovators, prototype evidence, a builder mentor's offer
     * and ledger, the organisation's mentor community and Idea Bank 2.0.
     *
     * @param  Collection<string, User>  $people
     */
    private function sprintNineteen(Collection $people, Venture $kasi): void
    {
        $people['student']->profile?->update(['innovator_type' => 'university', 'institution' => 'University of Johannesburg', 'study_year' => 3]);
        $people['founder']->profile?->update(['innovator_type' => 'community']);

        $lima = Venture::where('slug', 'demo-lima-water')->firstOrFail();
        PrototypeEvidence::firstOrCreate(['venture_id' => $lima->id, 'level' => 4], ['created_by' => $people['founder']->id, 'users_tested' => 40,
            'summary' => 'Filter units ran for six weeks at two Limpopo schools; 40 families used them daily and the water passed lab tests.',
            'verified_at' => now()->subWeeks(2), 'verified_by' => $people['admin']->id, 'verification_note' => 'Saw the units running on a video call; lab report in the data room.']);
        PrototypeEvidence::firstOrCreate(['venture_id' => $kasi->id, 'level' => 3], ['created_by' => $people['founder']->id, 'users_tested' => 6,
            'summary' => 'First kit installed at six spaza shops in Soweto: fridges stayed cold through load-shedding.']);

        // The demo mentor builds prototypes and asks for shares only if a venture goes to market.
        $mentor = $people['mentor'];
        MentorOffer::updateOrCreate(['mentor_id' => $mentor->id], ['kind' => 'builder', 'hours_per_month' => 12, 'cash_min' => 20000, 'cash_max' => 80000,
            'services' => ['design', 'rnd', 'prototype'], 'ask' => 'equity', 'equity_percent' => 8, 'vesting_months' => 24,
            'notes' => 'I fund materials and design for the first working unit. Most teams do not reach market; when one does, I take a small stake.', 'published_at' => now()]);
        $team = Team::where('slug', 'demo-lima')->firstOrFail();
        $team->update(['mentor_investment_shared_at' => now()]);
        MentorInvestment::firstOrCreate(['mentor_id' => $mentor->id, 'team_id' => $team->id, 'description' => 'Filter housings and pumps for the school pilot'],
            ['category' => 'prototype', 'amount' => 35000, 'spent_on' => now()->subMonths(2)->toDateString(), 'receipt_path' => 'demo/receipt.pdf', 'verified_at' => now()->subMonth(), 'verified_by' => $people['admin']->id]);
        MentorInvestment::firstOrCreate(['mentor_id' => $mentor->id, 'team_id' => $team->id, 'description' => 'Industrial designer, two weeks'],
            ['category' => 'design', 'amount' => 12000, 'spent_on' => now()->subMonths(3)->toDateString()]);

        // Big Bank runs a mentor community with the demo mentor in it.
        $organisation = Organisation::where('slug', 'demo-big-bank')->firstOrFail();
        $organisation->update(['mentor_code' => 'BIGBANK1']);
        OrganisationMentor::firstOrCreate(['organisation_id' => $organisation->id, 'mentor_id' => $mentor->id], ['status' => 'active', 'joined_at' => now()->subMonths(5)]);
        MentorProfile::where('user_id', $mentor->id)->update(['home_organisation_id' => $organisation->id]);
        $team->update(['organisation_id' => $organisation->id]);
        $mentorship = Mentorship::where('team_id', $team->id)->where('mentor_id', $mentor->id)->first();
        if ($mentorship !== null) {
            MentorRating::firstOrCreate(['mentorship_id' => $mentorship->id, 'user_id' => $people['founder']->id], ['score' => 5, 'comment' => 'Practical and quick to reply.']);
        }

        // Idea Bank 2.0: a validated idea and one looking for a team, plus a live challenge.
        Idea::where('slug', 'demo-borehole-controller')->update(['readiness' => 'validated', 'interviews' => 14]);
        $teamIdea = Idea::firstOrCreate(['slug' => 'demo-taxi-rank-charging'], ['owner_id' => $people['student']->id, 'title' => 'Phone charging lockers at taxi ranks',
            'teaser' => 'Coin-and-card lockers that charge commuters\' phones while they work, run by local youth.',
            'body' => str_repeat('Lockers with solar panels; commuters pay R5 by card or cash; a youth co-op maintains them and shares the revenue. ', 3),
            'sector' => 'energy', 'deal' => 'team', 'status' => 'draft', 'readiness' => 'validated', 'interviews' => 22]);
        if ($teamIdea->fingerprint === null) {
            $teamIdea->forceFill(['fingerprint' => $teamIdea->computeFingerprint(), 'registered_at' => now()->subWeek(), 'status' => 'listed'])->save();
        }
        Challenge::firstOrCreate(['slug' => 'demo-cash-free-spaza'], ['organisation_id' => $organisation->id, 'created_by' => $people['organisation_admin']->id,
            'title' => 'Cash-free payments for spaza shops', 'summary' => 'Help township shops take card and QR payments without high fees.',
            'brief' => 'Big Bank will pilot the best solution in 50 shops.', 'sector' => 'retail', 'prize_description' => 'A paid pilot in 50 shops and R50 000',
            'prize_value' => 50000, 'criteria' => [], 'pathways' => [], 'opens_at' => now()->subWeek(), 'closes_at' => now()->addMonth(), 'published_at' => now()->subWeek()]);
    }
}
