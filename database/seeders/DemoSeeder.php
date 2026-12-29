<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\Story;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Investing\Escrow\EscrowPayment;
use App\Modules\Investing\Models\Commitment;
use App\Modules\Investing\Models\FundingRound;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\WeeklyUpdate;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * S9.1 Demo people and data for the end-to-end journeys (and for demos). One person per role, all
 * with the password below. Never run this on production: it refuses to.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo-Journey-2027!';

    /** Role => [name, email, mobile]. */
    public const PEOPLE = [
        'student' => ['Lebo Learner', 'learner@demo.grassroots.test', '+27820000001'],
        'founder' => ['Ayanda Founder', 'founder@demo.grassroots.test', '+27820000002'],
        'mentor' => ['Sipho Mentor', 'mentor@demo.grassroots.test', '+27820000003'],
        'investor' => ['Thandi Investor', 'investor@demo.grassroots.test', '+27820000004'],
        'organisation_admin' => ['Olwethu Partner', 'partner@demo.grassroots.test', '+27820000005'],
        'admin' => ['Platform Admin', 'admin@demo.grassroots.test', '+27820000006'],
        'idea_buyer' => ['Bongani Buyer', 'buyer@demo.grassroots.test', '+27820000007'],
    ];

    public function run(): void
    {
        abort_if(app()->environment('production'), 403, 'The demo seeder never runs on production.');
        $this->call([RolesSeeder::class, FoundationTrackSeeder::class, AngelAcademySeeder::class]);

        $people = [];
        foreach (self::PEOPLE as $role => [$name, $email, $mobile]) {
            $user = User::where('email', $email)->first() ?? User::forceCreate([
                'name' => $name, 'email' => $email, 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD), 'mobile' => $mobile,
                'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(30)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms',
                'terms_accepted_at' => now(), 'verified_at' => in_array($role, ['mentor', 'investor', 'admin', 'idea_buyer'], true) ? now() : null,
            ]);
            $user->syncRoles([$role]);
            $people[$role] = $user;
        }

        // Founder's team, mentored, with a live, listed and funded venture.
        $team = Team::firstOrCreate(['slug' => 'demo-lima'], ['name' => 'Lima Water team', 'created_by' => $people['founder']->id, 'invite_code' => 'DEMO01']);
        $team->members()->syncWithoutDetaching([$people['founder']->id => ['role' => 'lead', 'joined_at' => now()]]);
        MentorProfile::firstOrCreate(['user_id' => $people['mentor']->id], ['headline' => 'Agri-water engineer and mentor', 'bio' => 'Twenty years building water businesses, from borehole crews to solar pumping co-ops. I help teams price a pilot, find their first paying customer and keep good records.',
            'capacity' => 3, 'availability' => ['tue' => ['evening'], 'sat' => ['morning']], 'languages' => ['English', 'isiZulu'], 'sectors' => ['agriculture']]);
        Mentorship::firstOrCreate(['team_id' => $team->id, 'mentor_id' => $people['mentor']->id], ['status' => 'active', 'started_at' => now()->subMonths(4)]);
        if (! WeeklyUpdate::where('team_id', $team->id)->whereDate('week_of', now()->startOfWeek())->exists()) {
            WeeklyUpdate::create(['team_id' => $team->id, 'week_of' => now()->startOfWeek()->toDateString(), 'author_id' => $people['founder']->id,
                'wins' => 'Signed a second farming co-op', 'blockers' => 'Pump parts are late', 'asks' => 'An introduction to a parts supplier']);
        }

        $venture = Venture::firstOrCreate(['slug' => 'demo-lima-water'], [
            'team_id' => $team->id, 'created_by' => $people['founder']->id, 'kind' => 'market_ready', 'name' => 'Lima Water', 'tagline' => 'Solar pumps that keep small farms watered',
            'description' => 'Lima Water installs and services solar water pumps for smallholder farmers in KwaZulu-Natal.', 'legal_name' => 'Lima Water (Pty) Ltd',
            'cipc_number' => '2021/123456/07', 'stage' => 'pilot', 'status' => 'live', 'sector' => 'agriculture', 'province' => 'kwazulu_natal', 'listed_at' => now()->subMonths(3),
            'submitted_at' => now()->subMonths(4),
        ]);
        // S54 Lima Water was already trading when it joined: HQ let it in through due diligence, without the Venture Builder certificate.
        if ($venture->market_access_at === null) {
            $venture->forceFill(['market_access_at' => now()->subMonths(2), 'market_access_note' => 'Existing business: approved by HQ due diligence'])->save();
        }
        Pitch::firstOrCreate(['venture_id' => $venture->id], ['status' => 'listed', 'deal_type' => 'equity', 'amount' => 500000, 'story' => 'Farmers lose crops when diesel pumps fail.',
            'diaspora_showcase_at' => now()]);

        InvestorProfile::firstOrCreate(['user_id' => $people['investor']->id], ['plan' => 'member', 'onboarded_at' => now(), 'investor_type' => 'individual', 'portfolio_public' => true]);
        PitchLinkAnswer::firstOrCreate(['user_id' => $people['investor']->id, 'venture_id' => $venture->id], ['linked' => false, 'answered_at' => now()]);
        if (! FundingRound::where('venture_id', $venture->id)->exists()) {
            $round = FundingRound::create(['venture_id' => $venture->id, 'status' => 'verified', 'price_per_share' => '10', 'holders_before' => [['name' => 'Ayanda Founder', 'shares' => 90000]],
                'cap_table' => [
                    ['name' => 'Ayanda Founder', 'before' => 90000, 'new' => 0, 'total' => 90000, 'percent' => 90.0, 'investor_id' => null, 'amount' => 0],
                    ['name' => 'Thandi Investor', 'before' => 0, 'new' => 10000, 'total' => 10000, 'percent' => 10.0, 'investor_id' => $people['investor']->id, 'amount' => 100000],
                ],
                'total_raised' => 100000, 'closed_by' => $people['founder']->id, 'closed_at' => now()->subMonths(2), 'verified_at' => now()->subMonths(2)]);
            $commitment = Commitment::create(['venture_id' => $venture->id, 'user_id' => $people['investor']->id, 'amount' => 100000, 'status' => 'closed', 'round_id' => $round->id]);
            $commitment->forceFill(['created_at' => now()->subMonths(3)])->save();
            // QA GE-005 The money went through escrow (BR-25): paid in, then released when the round was verified.
            $partner = InvestmentPartner::where('key', 'tradesafe')->first();
            if ($partner !== null) {
                // QA E2E-02 Includes the 5% success fee on the funds raised, and Lima Water's payout account at the partner.
                $venture->forceFill(['escrow_token' => 'demo-tradesafe-token-lima'])->save();
                EscrowPayment::create(['commitment_id' => $commitment->id, 'partner_id' => $partner->id, 'reference' => 'GE-DEMOLIMA', 'amount' => 100000, 'fee' => 1500,
                    'success_fee_percent' => 5, 'success_fee' => 5000, 'status' => 'released', 'paid_at' => now()->subMonths(3)->addDays(2), 'released_at' => now()->subMonths(2), 'reconciled_at' => now()->subMonths(2)])
                    ->forceFill(['created_at' => now()->subMonths(3)])->save();
            }
        }
        $period = now()->startOfMonth()->subMonth();
        VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->exists() || VentureUpdate::create(['venture_id' => $venture->id, 'period' => $period->toDateString(),
            'revenue' => 85000, 'customers' => 42, 'jobs' => 6, 'cash' => 310000, 'highlights' => 'Two new co-ops and our first repeat order.',
            'asks' => 'Introductions to municipal buyers', 'submitted_by' => $people['founder']->id, 'submitted_at' => now()->startOfMonth()->addDays(5),
        ]);

        // A partner organisation run by the organisation admin.
        $organisation = Organisation::firstOrCreate(['slug' => 'demo-big-bank'], ['name' => 'Big Bank Enterprise Development', 'type' => 'corporate', 'verified_at' => now(), 'province' => 'gauteng']);
        $organisation->members()->syncWithoutDetaching([$people['organisation_admin']->id => ['role' => 'admin']]);

        // An idea in the Idea Bank, by the learner.
        Idea::firstOrCreate(['slug' => 'demo-borehole-controller'], [
            'owner_id' => $people['student']->id, 'title' => 'Borehole pump controller', 'teaser' => 'A low-cost controller that cuts diesel use for rural boreholes.',
            'body' => str_repeat('A pressure-sensing switch and an SMS alert when the tank is full. ', 4), 'sector' => 'water_sanitation', 'deal' => 'either',
            'asking_price' => 50000, 'fingerprint' => hash('sha256', 'demo-borehole-controller'), 'registered_at' => now()->subWeek(), 'status' => 'listed',
        ]);

        Story::firstOrCreate(['slug' => 'demo-how-lima-water-grew'], [
            'kind' => 'story', 'title' => 'How Lima Water reached 40 farms', 'summary' => 'A pump, a mentor and a co-op.', 'body' => "## The start\n\nIt began with one farm. Thabo's father lost half a season of tomatoes when the diesel pump broke in a dry February. Ayanda, an agricultural engineering student, built a small solar pump from second-hand parts and fitted it in a weekend.\n\n## Finding a mentor\n\nThrough Grassroots Enterprise the team found Sipho, who had spent twenty years building water businesses. He helped them price the pump on instalments, write down what a working install looks like and sell to a farming co-op instead of one farm at a time.\n\n## Forty farms later\n\nLima Water now waters forty farms across two co-ops. Investors backed the first round through escrow, and the money was released when our team verified it. The next milestone, ten more paid installs, is already under review.",
            'venture_id' => $venture->id, 'published_at' => now()->subDays(3),
        ]);
        // S24 POPIA permission for the demo people, so they can sign straight in.
        foreach ($people as $person) {
            if (DataConsent::needed($person)) {
                DataConsent::grant($person, 'demo');
            }
        }
    }
}
