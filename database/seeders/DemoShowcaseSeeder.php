<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Seeder;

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
    }
}
