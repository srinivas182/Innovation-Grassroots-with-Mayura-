<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Ecosystem\Models\Campus;
use App\Modules\Ecosystem\Models\Challenge;
use App\Modules\Ecosystem\Models\ChallengeSubmission;
use App\Modules\Ecosystem\Models\Event;
use App\Modules\Ecosystem\Models\Organisation;
use App\Modules\Ecosystem\Models\ProviderProfile;
use App\Modules\Ecosystem\Models\QuoteRequest;
use App\Modules\Ecosystem\Models\ReferralCode;
use App\Modules\Ecosystem\Rewards\ChapterReward;
use App\Modules\Ecosystem\Rewards\PayoutDetail;
use App\Modules\Ecosystem\Sponsors\SponsorProfile;
use App\Modules\Ecosystem\Support\SiteSettings;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Models\GuardianConsent;
use App\Modules\Identity\Models\IdentityVerification;
use App\Modules\Identity\Models\MemberCheck;
use App\Modules\Identity\Models\Profile;
use App\Modules\Identity\Support\Consents;
use App\Modules\Identity\Support\DataConsent;
use App\Modules\Identity\Support\Locations;
use App\Modules\Identity\Support\TrustCheck;
use App\Modules\Investing\Fica\FicaCheck;
use App\Modules\Investing\Milestones\MilestonePlan;
use App\Modules\Investing\Models\InvestorDecision;
use App\Modules\Investing\Models\InvestorProfile;
use App\Modules\Investing\Models\InvestorQuestion;
use App\Modules\Investing\Models\PitchIntroduction;
use App\Modules\Investing\Models\PitchLinkAnswer;
use App\Modules\Investing\Models\VentureUpdate;
use App\Modules\Investing\Partners\InvestmentPartner;
use App\Modules\Investing\Partners\Partners;
use App\Modules\Learning\Actions\IssueCertificate;
use App\Modules\Learning\Models\Certificate;
use App\Modules\Learning\Models\Course;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\LessonProgress;
use App\Modules\Mentorship\Models\Meeting;
use App\Modules\Mentorship\Models\MentorApplication;
use App\Modules\Mentorship\Models\MentorFund;
use App\Modules\Mentorship\Models\MentorFundMentor;
use App\Modules\Mentorship\Models\MentorInvestment;
use App\Modules\Mentorship\Models\MentorOffer;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorRating;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\OrganisationMentor;
use App\Modules\Mentorship\Models\PlanActivity;
use App\Modules\Mentorship\Models\PlanComment;
use App\Modules\Mentorship\Models\PlanMilestone;
use App\Modules\Mentorship\Models\PlanTask;
use App\Modules\Mentorship\Models\SessionLog;
use App\Modules\Mentorship\Models\Team;
use App\Modules\Mentorship\Models\TeamGoal;
use App\Modules\Mentorship\Models\TeamPlan;
use App\Modules\Mentorship\Models\VentureJob;
use App\Modules\Mentorship\Support\AcceptancePdf;
use App\Modules\Mentorship\Support\JourneyCertificates;
use App\Modules\Mentorship\Support\MentorshipEvidence;
use App\Modules\Platform\Models\SafeguardingCase;
use App\Modules\Platform\Models\UserNotification;
use App\Modules\Platform\Operations\ContentReport;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Http\Controllers\IdeaController;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Idea;
use App\Modules\Ventures\Models\IdeaBuyerProfile;
use App\Modules\Ventures\Models\IdeaOffer;
use App\Modules\Ventures\Models\IncubationIntake;
use App\Modules\Ventures\Models\Pitch;
use App\Modules\Ventures\Models\PrototypeEvidence;
use App\Modules\Ventures\Models\SellerBankAccount;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Models\VentureReferral;
use App\Modules\Ventures\Models\VentureReview;
use App\Modules\Ventures\Models\VentureTraction;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
        $this->whereTheyAre($people);

        // Investing on, with partners in their manual (staff-recorded) mode: no real money moves.
        SiteSettings::set('deals', [...(array) SiteSettings::get('deals'), 'commitments_enabled' => true,
            'legal_signoff_by' => 'DEMO ONLY: not a real legal sign-off', 'legal_signoff_on' => now()->toDateString(), 'minimum' => 1000]);
        // QA E2E-30 TradeSafe is the escrow partner everywhere in the demo (the recommended South African partner). With no
        // live keys on the test site it runs in staff-recorded (manual) mode, so investors and staff see the same name.
        foreach (['escrow' => 'tradesafe', 'nominee' => 'gogetta', 'fica' => 'easyequities'] as $role => $key) {
            $partner = InvestmentPartner::where('key', $key)->firstOrFail();
            $partner->update(['enabled' => true, 'mode' => 'sandbox', 'payment_instructions' => 'DEMO: pay with reference {reference}. No real payment is needed.']
                + ($key === 'tradesafe' && ! $partner->isConfigured() ? ['driver' => 'manual'] : []));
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
        $this->everyRole($people);
        $this->adminQueues($people);
        $this->homeDemo($people);
        $this->sponsorDemo($people);
        $this->teamPlan($people);
        $this->mentorFund($people);
        $this->acceptances();
        $this->marketStory($people);
        $this->ideaMarket($people);
        $this->growthDemo($people);
        $this->townshipJobs($people);
        // S24 Demo people have given POPIA permission (under-18s through their guardian), so they can sign straight in.
        User::query()->each(function (User $u): void {
            if (DataConsent::current($u) === null) {
                DataConsent::grant($u, $u->date_of_birth !== null && $u->date_of_birth->age < 18 ? 'guardian' : 'demo');
            }
        });

        // S59 Every demo idea seller has a (made-up) payout account, so a demo sale can be paid out.
        Idea::query()->distinct()->pluck('owner_id')->each(fn (int $id) => SellerBankAccount::updateOrCreate(['user_id' => $id],
            ['bank' => ['holder' => (string) User::find($id)?->name, 'bank' => 'DEMO Bank', 'account' => '000000'.str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'branch' => '000000', 'type' => 'Cheque']]));
    }

    /**
     * S21 Enough history for the role home pages to tell a story: monthly updates, mentoring sessions,
     * ratings and goals, a learning streak and a few notifications. Nothing here changes what the role test packs start from.
     *
     * @param  Collection<string, User>  $people
     */
    private function homeDemo(Collection $people): void
    {
        $series = ['demo-lima-water' => [[40000, 12, 2, 180000], [46000, 16, 3, 220000], [52000, 20, 3, 250000], [61000, 25, 4, 270000], [76000, 36, 5, 295000]],
            'demo-kasi-solar' => [[18000, 9, 1, 60000], [22000, 14, 2, 72000], [27000, 19, 2, 81000], [32000, 26, 3, 94000]]];
        foreach ($series as $slug => $months) {
            $venture = Venture::where('slug', $slug)->first();
            if ($venture === null) {
                continue;
            }
            // The newest month for Lima Water is already seeded; the history runs up to it.
            $offset = $slug === 'demo-lima-water' ? 2 : 1;
            foreach (array_reverse($months) as $i => [$revenue, $customers, $jobs, $cash]) {
                $period = now()->startOfMonth()->subMonths($i + $offset);
                VentureUpdate::where('venture_id', $venture->id)->whereDate('period', $period)->exists() || VentureUpdate::create(['venture_id' => $venture->id,
                    'period' => $period->toDateString(), 'revenue' => $revenue, 'customers' => $customers, 'jobs' => $jobs, 'cash' => $cash,
                    'highlights' => 'Steady growth from repeat customers.', 'submitted_by' => $people['founder']->id, 'submitted_at' => $period->copy()->addMonth()->addDays(4)]);
            }
        }

        // Mentoring: past sessions, two booked this week, monthly ratings and the team's goals.
        $mentorship = Mentorship::where('mentor_id', $people['mentor']->id)->where('status', 'active')->first();
        if ($mentorship !== null && ! Meeting::where('mentorship_id', $mentorship->id)->exists()) {
            foreach ([120, 95, 70, 49, 30, 12, 5] as $daysAgo) {
                // QA GE-002 Past sessions were held: completed with the mentor's notes, so every view counts them the same way.
                $held = Meeting::create(['team_id' => $mentorship->team_id, 'mentorship_id' => $mentorship->id, 'booked_by' => $people['founder']->id,
                    'starts_at' => now()->subDays($daysAgo)->setTime(16, 0), 'minutes' => $daysAgo % 2 === 0 ? 60 : 45, 'provider' => 'jitsi', 'status' => 'completed',
                    'join_url' => 'https://meet.jit.si/grassroots-demo-lima', 'agenda' => 'Monthly review: numbers, customers and next steps']);
                SessionLog::create(['meeting_id' => $held->id, 'team_id' => $mentorship->team_id, 'mentor_id' => $people['mentor']->id,
                    'summary' => 'Reviewed the month\'s numbers and agreed next steps on customers and pricing.']);
            }
            foreach ([[now()->addHours(3)->minute(0), 'Pricing for winter'], [now()->startOfWeek()->addDays(3)->setTime(10, 0), 'Investor Q&A practice']] as [$at, $agenda]) {
                Meeting::create(['team_id' => $mentorship->team_id, 'mentorship_id' => $mentorship->id, 'booked_by' => $people['founder']->id,
                    'starts_at' => $at->isPast() ? now()->addDay()->setTime(10, 0) : $at, 'minutes' => 45, 'provider' => 'jitsi',
                    'join_url' => 'https://meet.jit.si/grassroots-demo-lima', 'agenda' => $agenda]);
            }
            foreach ([[5, 'Always prepared, and pushes us on numbers.'], [5, 'Opened doors to two co-ops.'], [4, 'Very helpful on pricing.']] as $i => [$score, $comment]) {
                MentorRating::create(['mentorship_id' => $mentorship->id, 'user_id' => $people['founder']->id, 'score' => $score, 'comment' => $comment,
                    'created_at' => now()->subMonths($i + 1), 'updated_at' => now()->subMonths($i + 1)]);
            }
            foreach ([['Paying customers', 'customers', 50, 42], ['Monthly revenue', 'revenue', 100000, 85000], ['Jobs created', 'jobs', 6, 6], ['Paid pilot with a municipality', 'pilots', 1, 0]] as [$title, $metric, $target, $current]) {
                TeamGoal::firstOrCreate(['team_id' => $mentorship->team_id, 'title' => $title], ['metric' => $metric, 'target' => $target, 'current' => $current, 'due_on' => now()->addMonths(3)->toDateString()]);
            }
        }

        // A learning streak for the demo learner and founder: lessons on each of the last three days.
        foreach ([$people['student'], $people['founder']] as $learner) {
            foreach (Course::whereIn('slug', ['register-and-run-legally', 'pitching-to-investors'])->get() as $course) {
                Enrollment::firstOrCreate(['user_id' => $learner->id, 'course_id' => $course->id]);
            }
            $courseIds = Enrollment::where('user_id', $learner->id)->whereNull('completed_at')->pluck('course_id');
            $lessons = Lesson::whereIn('course_id', $courseIds)->orderBy('course_id')->orderBy('position')->limit(5)->get();
            foreach ($lessons as $i => $lesson) {
                LessonProgress::firstOrCreate(['user_id' => $learner->id, 'lesson_id' => $lesson->id], ['quiz_score' => 80, 'completed_at' => now()->subDays(max(0, 4 - $i))->setTime(19, 30)]);
            }
        }

        // An answered investor question, so both sides see the conversation.
        $kasi = Venture::where('slug', 'demo-kasi-solar')->first();
        if ($kasi !== null) {
            InvestorQuestion::firstOrCreate(['venture_id' => $kasi->id, 'user_id' => $people['investor']->id, 'body' => 'What is the payback period for one spaza kit?'],
                ['shared' => true, 'answer' => 'About seven months at the weekly rental, based on 40 shops.', 'answered_by' => $people['founder']->id, 'answered_at' => now()->subDays(2)]);
        }

        // A few notifications per person for the activity feed.
        $notes = [
            'investor' => [['funding', 'Lima Water sent its monthly update', 'Revenue R85 000 (+12%), 42 customers, 6 jobs.', '/investor/portfolio/demo-lima-water'],
                ['ventures', 'Kasi Solar answered your question', 'About seven months at the weekly rental.', '/investor/pitches/demo-kasi-solar/workspace'],
                ['account', 'Your FICA check is verified', 'Valid for 12 months.', '/investor/fica']],
            'founder' => [['mentoring', 'Sipho booked a session', 'Pricing for winter, today.', '/teams/demo-lima/workspace/meetings'],
                ['funding', 'An investor asked a question about Kasi Solar', 'What is the payback period for one spaza kit?', '/ventures/demo-kasi-solar/investors'],
                ['ventures', 'Kasi Solar is listed for investors', 'Mentor-approved and checked by our team.', '/ventures/demo-kasi-solar/preview']],
            'mentor' => [['mentoring', 'Lima Water rated you 5 stars', 'Always prepared, and pushes us on numbers.', '/mentor/dashboard'],
                ['mentoring', 'Session booked: Pricing for winter', 'Lima Water, today.', '/mentor/sessions']],
            'student' => [['account', 'You are on a learning streak', 'You finished lessons on several days in a row. Learn today to keep it going.', '/learn/courses'],
                ['ventures', 'New challenge: Cash-free payments for spaza shops', 'A paid pilot in 50 shops and R50 000.', '/challenges/demo-cash-free-spaza']],
        ];
        foreach ($notes as $role => $list) {
            $user = $people[$role] ?? null;
            if ($user === null || UserNotification::where('user_id', $user->id)->exists()) {
                continue;
            }
            foreach ($list as $i => [$category, $title, $body, $url]) {
                $n = UserNotification::create(['user_id' => $user->id, 'category' => $category, 'title' => $title, 'body' => $body, 'action_url' => $url,
                    'read_at' => $i === 0 ? null : now()->subHours($i)]);
                $n->forceFill(['created_at' => now()->subHours($i * 7 + 1)])->save();
            }
        }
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
            'prize_value' => 50000, 'criteria' => [['name' => 'Solves the problem', 'weight' => 40], ['name' => 'Can it work', 'weight' => 30], ['name' => 'The team', 'weight' => 30]], 'pathways' => [], 'opens_at' => now()->subWeek(), 'closes_at' => now()->addMonth(), 'published_at' => now()->subWeek()]);
    }

    /** The five roles DemoSeeder does not cover, so every one of the 12 roles can be shown. Same password. */
    public const MORE_PEOPLE = [
        'corporate_admin' => ['Kagiso Corporate', 'corporate@demo.grassroots.test', '+27820000008'],
        'service_provider' => ['Naledi Provider', 'provider@demo.grassroots.test', '+27820000009'],
        'moderator' => ['Mpho Moderator', 'moderator@demo.grassroots.test', '+27820000010'],
        'guardian' => ['Nomsa Guardian', 'guardian@demo.grassroots.test', '+27820000011'],
        'campus_ambassador' => ['Kamo Ambassador', 'ambassador@demo.grassroots.test', '+27820000012'],
    ];

    /** S23.2 A government department that funds the demo chapter's ambassadors. Same password. */
    public const SPONSOR = ['Sizakele Sponsor', 'sponsor@demo.grassroots.test', '+27820000014'];

    /** People who only exist to give the admin queues something to decide (admin test pack). */
    public const QUEUE_PEOPLE = [
        'admin' => ['Second Admin', 'admin2@demo.grassroots.test', '+27820000030'],
        'mentor' => ['Lindiwe Dube', 'lindiwe@demo.grassroots.test', '+27820000031'],
        'investor' => ['Sizwe Ndlovu', 'sizwe@demo.grassroots.test', '+27820000032'],
    ];

    /**
     * One waiting item in each main admin queue, so testers can practise every decision: an identity check, a mentor
     * application, a safeguarding case with a minor, a dispute, a POPIA request, a reported job post and an unchecked
     * prototype. A second administrator makes the two-administrator approval testable.
     *
     * @param  Collection<string, User>  $people
     */
    private function adminQueues(Collection $people): void
    {
        $q = [];
        foreach (self::QUEUE_PEOPLE as $role => [$name, $email, $mobile]) {
            $q[$role] = User::where('email', $email)->first() ?? User::forceCreate([
                'name' => $name, 'email' => $email, 'email_verified_at' => now(), 'password' => Hash::make(DemoSeeder::PASSWORD), 'mobile' => $mobile,
                'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(40)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms',
                'terms_accepted_at' => now(), 'verified_at' => $role === 'admin' ? now() : null,
            ]);
            $q[$role]->syncRoles([$role]);
            $q[$role]->forceFill(['created_at' => now()->subWeek()])->save();
        }

        MentorApplication::firstOrCreate(['user_id' => $q['mentor']->id], ['status' => MentorApplication::SUBMITTED,
            'motivation' => 'I want to help township founders reach their first customers.',
            'experience' => 'Built and sold a logistics business in Tembisa; 12 years in operations.', 'years_experience' => 12,
            'expertise' => ['operations', 'sales'], 'sectors' => ['logistics', 'retail'], 'background_check_consent_at' => now(),
            'background_check' => 'pending', 'submitted_at' => now()->subDays(2)]);
        // QA E2E-01 Two references to call, so every vetting step can be practised; Lindiwe has accepted the code of conduct.
        $application = MentorApplication::where('user_id', $q['mentor']->id)->first();
        if ($application !== null && $application->references()->count() === 0) {
            $application->references()->createMany([
                ['name' => 'Themba Khoza', 'relationship' => 'Former business partner', 'mobile' => '+27820000071', 'email' => 'themba@example.com'],
                ['name' => 'Ruth Mahlangu', 'relationship' => 'Client for 6 years', 'mobile' => '+27820000072', 'email' => null],
            ]);
        }
        Consents::set($q['mentor'], Consents::conductPurpose('mentor'), true);
        $mentorId = IdentityVerification::firstOrCreate(['user_id' => $q['mentor']->id], ['subject' => 'person', 'status' => 'submitted',
            'provider_reference' => 'demo-ref-2', 'provider_status' => 'review', 'submitted_at' => now()->subDays(2)]);

        $investorId = IdentityVerification::firstOrCreate(['user_id' => $q['investor']->id], ['subject' => 'person', 'status' => 'submitted',
            'provider_reference' => 'demo-ref-1', 'provider_status' => 'review', 'applicant_note' => 'Passport used because my ID book is being replaced.',
            'submitted_at' => now()->subDay()]);
        // S28 Sample ID and selfie pictures (clearly marked DEMO), so HQ can open them from the verification steps.
        foreach ([[$mentorId, $q['mentor']], [$investorId, $q['investor']]] as [$verification, $person]) {
            if ($verification->documents()->exists()) {
                continue;
            }
            foreach (['DEMO ID DOCUMENT' => 'demo-id.png', 'DEMO SELFIE' => 'demo-selfie.png'] as $text => $file) {
                app(DocumentStorage::class)->store($this->demoPicture($text.' - '.$person->name, $file), $verification, $person);
            }
        }

        // S26 Part B Verified member: the demo people are verified already; Lindiwe and Sizwe wait in HQ's Verifications
        // with permission for the criminal record check given, so staff can record a result and approve.
        foreach ($people as $person) {
            if (TrustCheck::mainRole($person) !== null && $person->verified_at === null) {
                $person->forceFill(['verified_at' => now()])->save();
            }
            if (($main = TrustCheck::mainRole($person)) !== null) {
                MemberCheck::updateOrCreate(['user_id' => $person->id], ['role' => $main->value, 'status' => MemberCheck::APPROVED,
                    'criminal_consent_at' => now()->subMonth(), 'criminal_result' => 'clear', 'criminal_reference' => 'DEMO-SAPS-'.$person->id,
                    'criminal_checked_at' => now()->subMonth(), 'submitted_at' => now()->subMonth(), 'decided_at' => now()->subMonth()]);
                Consents::set($person, Consents::conductPurpose($main->value), true);
                $check = MemberCheck::where('user_id', $person->id)->first();
                if ($check !== null && in_array($main, TrustCheck::ORGANISATION_ROLES, true) && ! $check->documents()->where('checklist_item', 'registration')->exists()) {
                    app(DocumentStorage::class)->store($this->demoPicture('DEMO REGISTRATION - '.$person->name, 'demo-registration.png'), $check, $person)
                        ->update(['checklist_item' => 'registration']);
                }
                // Issues 24 Dec: verified demo mentors have their two references called, so HQ's list shows 7/7 steps.
                $application = $main === Role::Mentor ? MentorApplication::where('user_id', $person->id)->latest('id')->first() : null;
                if ($application !== null) {
                    if ($application->references()->count() === 0) {
                        $application->references()->createMany([
                            ['name' => 'Demo Reference One', 'relationship' => 'Former colleague', 'mobile' => '+27820000081', 'email' => null],
                            ['name' => 'Demo Reference Two', 'relationship' => 'Client', 'mobile' => '+27820000082', 'email' => null],
                        ]);
                    }
                    $application->references()->whereNull('checked_at')->update(['checked_at' => now()->subMonth()]);
                }
            }
        }
        foreach (['mentor' => 2, 'investor' => 1] as $role => $days) {
            Consents::set($q[$role], Consents::conductPurpose($role), true);
            MemberCheck::updateOrCreate(['user_id' => $q[$role]->id], ['role' => $role, 'status' => MemberCheck::SUBMITTED,
                'criminal_consent_at' => now()->subDays($days), 'submitted_at' => now()->subDays($days)]);
        }

        $learner = $people['student'];
        $teen = User::where('email', 'teen@demo.grassroots.test')->first() ?? $learner;
        if (! SafeguardingCase::where('reporter_id', $teen->id)->where('kind', 'safeguarding')->exists()) {
            SafeguardingCase::create(['kind' => 'safeguarding', 'source' => 'report', 'reporter_id' => $teen->id, 'reason' => 'harassment',
                'details' => 'Someone keeps asking for my WhatsApp number in messages.', 'status' => 'open', 'involves_minor' => $teen->isNot($learner),
                'due_at' => now()->addHours(20)]);
            SafeguardingCase::create(['kind' => 'dispute', 'source' => 'person', 'reporter_id' => $learner->id, 'reason' => 'other',
                'subject' => 'Service provider missed the agreed delivery date', 'details' => 'Paid for a logo design two weeks ago and nothing has been delivered.',
                'status' => 'open', 'involves_minor' => false, 'due_at' => now()->addDays(3)]);
            SafeguardingCase::create(['kind' => 'popia', 'source' => 'person', 'reporter_id' => $learner->id, 'reason' => 'other',
                'subject' => 'Access request: all my personal information', 'details' => 'Please send me a copy of everything you hold about me.',
                'status' => 'open', 'involves_minor' => false, 'due_at' => now()->addDays(30)]);
        }

        $kasi = Venture::where('slug', 'demo-kasi-solar')->firstOrFail();
        $founder = $people['founder'];
        PrototypeEvidence::firstOrCreate(['venture_id' => $kasi->id, 'level' => 3], ['created_by' => $founder->id, 'users_tested' => 12,
            'summary' => 'Working panel-and-battery kit charging 12 phones a day at a spaza shop in Tembisa for two weeks.']);

        $this->listedLikeTheRules($people);

        $job = VentureJob::firstOrCreate(['slug' => 'demo-reported-job'], ['venture_id' => $kasi->id, 'posted_by' => $founder->id,
            'title' => 'Earn R5,000 a day from home', 'kind' => 'part_time', 'description' => 'Send R200 registration fee to start immediately. WhatsApp me.',
            'pay_amount' => 5000, 'pay_period' => 'once', 'province' => 'gauteng', 'remote' => true, 'skills' => ['sales'],
            'closes_on' => now()->addDays(20)->toDateString(), 'status' => 'open']);
        ContentReport::firstOrCreate(['content_type' => 'job', 'content_id' => $job->id], ['reporter_id' => $learner->id, 'reason' => 'scam',
            'details' => 'Asks for a registration fee.', 'status' => 'open']);
    }

    /** A fixed link for the demo guardian's page (staging only; real links are random and stored hashed). */
    public const GUARDIAN_TOKEN = 'demoguardianlinkdemoguardianlinkdemoguardian1234';

    /** @param  Collection<string, User>  $people */
    private function everyRole(Collection $people): void
    {
        $more = [];
        foreach (self::MORE_PEOPLE as $role => [$name, $email, $mobile]) {
            $user = User::where('email', $email)->first() ?? User::forceCreate([
                'name' => $name, 'email' => $email, 'email_verified_at' => now(), 'password' => Hash::make(DemoSeeder::PASSWORD), 'mobile' => $mobile,
                'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(35)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms',
                'terms_accepted_at' => now(), 'verified_at' => in_array($role, ['corporate_admin', 'moderator'], true) ? now() : null,
            ]);
            $user->syncRoles([$role]);
            $more[$role] = $user;
        }

        // A fully vetted demo mentor (listed in the directory, so offers can be compared) and learners on courses,
        // so the public figures and dashboards are not empty in a demo.
        $mentor = $people['mentor'];
        Consents::set($mentor, Consents::conductPurpose('mentor'), true);
        MentorApplication::firstOrCreate(['user_id' => $mentor->id], ['status' => MentorApplication::APPROVED, 'motivation' => 'Help rural teams turn water ideas into businesses.',
            'experience' => 'Twenty years building water businesses.', 'years_experience' => 20, 'expertise' => ['engineering', 'operations'], 'sectors' => ['agriculture'],
            'background_check_consent_at' => now()->subMonths(6), 'background_check' => 'passed', 'submitted_at' => now()->subMonths(6)]);
        MentorProfile::where('user_id', $mentor->id)->update(['stages' => ['prototype', 'pilot'], 'province' => 'limpopo']);
        foreach (Course::where('slug', 'mentor-onboarding')->get() as $course) {
            app(IssueCertificate::class)->handle($mentor, $course);
        }
        $this->moreMentors();
        $this->pendingRequest($people, $mentor);
        $this->milestonePlan($mentor);
        // Demo prep: team details, so mentor match scores mean something.
        Team::where('slug', 'demo-lima')->update(['sector' => 'water_sanitation', 'province' => 'limpopo', 'stage' => 'pilot', 'languages' => json_encode(['English', 'isiZulu'])]);
        Team::where('slug', 'demo-kasi-solar')->update(['sector' => 'energy', 'province' => 'gauteng', 'stage' => 'growth', 'languages' => json_encode(['English', 'Sesotho'])]);
        $foundation = Course::where('track', 'foundation')->orderBy('id')->get();
        foreach ([$people['student'], $people['founder'], $more['campus_ambassador'] ?? null] as $learner) {
            if ($learner === null) {
                continue;
            }
            foreach ($foundation as $i => $course) {
                Enrollment::firstOrCreate(['user_id' => $learner->id, 'course_id' => $course->id], ['completed_at' => $i === 0 ? now()->subWeeks(3) : null]);
            }
        }
        // QA GE-003 Every finished course has its certificate, and a course whose lessons are all done is finished,
        // exactly as when a person finishes the last lesson themselves.
        foreach ([$people['student'], $people['founder'], $more['campus_ambassador'] ?? null] as $learner) {
            if ($learner === null) {
                continue;
            }
            $done = LessonProgress::where('user_id', $learner->id)->whereNotNull('completed_at')->pluck('lesson_id');
            foreach (Enrollment::with('course')->where('user_id', $learner->id)->get() as $enrollment) {
                $lessons = Lesson::where('course_id', $enrollment->course_id)->pluck('id');
                if ($enrollment->completed_at === null && $lessons->isNotEmpty() && $lessons->diff($done)->isEmpty()) {
                    $enrollment->update(['completed_at' => now()->subDay()]);
                }
                if ($enrollment->completed_at !== null) {
                    app(IssueCertificate::class)->handle($learner, $enrollment->course);
                }
            }
        }

        // Corporate / municipality: an enterprise office sponsoring pilots, with its own admin.
        $city = Organisation::firstOrCreate(['slug' => 'demo-city-enterprise'], ['name' => 'Demo City Enterprise Office', 'type' => 'municipality',
            'created_by' => $more['corporate_admin']->id, 'verified_at' => now(), 'province' => 'gauteng']);
        $city->members()->syncWithoutDetaching([$more['corporate_admin']->id => ['role' => 'admin']]);

        // Service provider: a verified listing founders can ask for quotes.
        ProviderProfile::firstOrCreate(['user_id' => $more['service_provider']->id], ['business_name' => 'Naledi Legal and Accounting', 'slug' => 'demo-naledi-legal',
            'summary' => 'CIPC registration, tax and contracts for township start-ups, with a first consultation free.',
            'services' => ['Company registration', 'Bookkeeping', 'Contracts'], 'specialisms' => ['cipc', 'sars', 'legal'], 'provinces' => ['gauteng'], 'remote' => true,
            'price_guide' => 'From R950 for a company registration', 'perk' => 'First consultation free for Grassroots founders',
            'professional_body' => 'SAIPA', 'membership_number' => 'DEMO-12345', 'submitted_at' => now()->subMonth(), 'verified_at' => now()->subWeeks(3),
            'verified_by' => $people['admin']->id]);
        // QA GE-008 A new quote request, so the provider has a lead to answer.
        $naledi = ProviderProfile::where('slug', 'demo-naledi-legal')->first();
        $kasiVenture = Venture::where('slug', 'demo-kasi-solar')->first();
        if ($naledi !== null && ! QuoteRequest::where('provider_profile_id', $naledi->id)->exists()) {
            QuoteRequest::create(['provider_profile_id' => $naledi->id, 'user_id' => $people['founder']->id, 'venture_id' => $kasiVenture?->id,
                'need' => 'We need a shareholders\' agreement before our investment round closes, and help registering for VAT.', 'status' => 'requested']);
        }

        // Parent / guardian: a 16-year-old learner whose guardian has consented. The demo guardian page uses a fixed link.
        $minor = User::where('email', 'teen@demo.grassroots.test')->first() ?? User::forceCreate([
            'name' => 'Zinhle Teen', 'email' => 'teen@demo.grassroots.test', 'email_verified_at' => now(), 'password' => Hash::make(DemoSeeder::PASSWORD),
            'mobile' => '+27820000013', 'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(16)->toDateString(), 'status' => 'active',
            'preferred_channel' => 'sms', 'terms_accepted_at' => now()]);
        $minor->syncRoles(['student']);
        GuardianConsent::firstOrCreate(['minor_id' => $minor->id], ['guardian_name' => $more['guardian']->name, 'guardian_mobile' => $more['guardian']->mobile,
            'relationship' => 'mother', 'token_hash' => hash('sha256', self::GUARDIAN_TOKEN), 'status' => GuardianConsent::CONSENTED,
            'invited_at' => now()->subMonth(), 'consented_at' => now()->subMonth()]);

        // Campus ambassador: a university chapter with a referral link and a leaderboard.
        $chapter = Organisation::firstOrCreate(['slug' => 'demo-uj-chapter'], ['name' => 'Demo University Campus Chapter', 'type' => 'campus_chapter',
            'created_by' => $people['organisation_admin']->id, 'verified_at' => now(), 'province' => 'gauteng']);
        $chapter->members()->syncWithoutDetaching([$people['organisation_admin']->id => ['role' => 'admin'], $more['campus_ambassador']->id => ['role' => 'ambassador']]);
        ReferralCode::firstOrCreate(['user_id' => $more['campus_ambassador']->id, 'organisation_id' => $chapter->id], ['code' => 'demoamb1']);
        // S27 The chapter is the UJ Auckland Park Kingsway campus, and Kamo is its one ambassador.
        Campus::where('institution', 'University of Johannesburg')->where('name', 'Auckland Park Kingsway Campus')
            ->update(['organisation_id' => $chapter->id, 'ambassador_id' => $more['campus_ambassador']->id, 'ambassador_status' => Campus::ACTIVE, 'claimed_at' => now()]);
    }

    /**
     * S23.2 The sponsor portal demo: a department funds the demo chapter (R2 a point, up to R200 a month), the ambassador
     * has agreed to share their name, and three of their sign-ups were verified last month.
     *
     * @param  Collection<string, User>  $people
     */
    private function sponsorDemo(Collection $people): void
    {
        [$name, $email, $mobile] = self::SPONSOR;
        $officer = User::where('email', $email)->first() ?? User::forceCreate([
            'name' => $name, 'email' => $email, 'email_verified_at' => now(), 'password' => Hash::make(DemoSeeder::PASSWORD), 'mobile' => $mobile,
            'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(42)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms',
            'terms_accepted_at' => now(), 'verified_at' => now(),
        ]);
        $officer->syncRoles(['organisation_admin']);
        $department = Organisation::firstOrCreate(['slug' => 'demo-ded'], ['name' => 'Demo Department of Economic Development', 'type' => 'government_department',
            'created_by' => $officer->id, 'verified_at' => now(), 'province' => 'gauteng']);
        $department->members()->syncWithoutDetaching([$officer->id => ['role' => 'admin']]);
        SponsorProfile::firstOrCreate(['organisation_id' => $department->id], ['auto_approve' => false, 'finance_email' => 'finance@demo.grassroots.test', 'monthly_budget' => 5000]);
        $chapter = Organisation::where('slug', 'demo-uj-chapter')->first();
        $ambassador = User::where('email', 'ambassador@demo.grassroots.test')->first();
        if ($chapter === null || $ambassador === null) {
            return;
        }
        ChapterReward::updateOrCreate(['organisation_id' => $chapter->id], ['sponsor_organisation_id' => $department->id, 'enabled' => true,
            'sponsor_name' => $department->name, 'cents_per_point' => 200, 'monthly_cap' => 200, 'default_method' => 'eft']);
        PayoutDetail::updateOrCreate(['user_id' => $ambassador->id], ['method' => 'eft', 'share_with_sponsor_at' => now(),
            'bank' => ['holder' => 'K Ambassador', 'bank' => 'Capitec', 'account' => '1234567890', 'branch' => '470010']]);
        foreach (range(1, 3) as $i) {
            User::where('email', "signup{$i}@demo.grassroots.test")->first() ?? User::forceCreate([
                'name' => "Demo Sign-up {$i}", 'email' => "signup{$i}@demo.grassroots.test", 'password' => Hash::make(DemoSeeder::PASSWORD),
                'mobile' => '+2782000004'.$i, 'mobile_verified_at' => now()->subMonthNoOverflow()->startOfMonth()->addDays(4 + $i),
                'date_of_birth' => now()->subYears(20 + $i)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms', 'terms_accepted_at' => now(),
                'referred_by' => $ambassador->id, 'referred_organisation_id' => $chapter->id,
            ]);
        }
    }

    /**
     * QA GE-004 Listed demo ventures went through the same steps a real one does (BR-18, BR-20): a mentor on record who
     * approved the pitch, an approved due-diligence review with a risk grade and thesis, and the listing fee paid; and
     * their history is dated in order (team, prototype and courses before listing).
     *
     * @param  Collection<string, User>  $people
     */
    private const PITCH_COPY = [
        'demo-kasi-solar' => [
            'problem' => 'Spaza shops lose stock and sales every time the power goes out.',
            'solution' => 'A rented solar kit with a battery that keeps a fridge and lights running, paid weekly by phone.',
            'market' => 'More than 100 000 spaza shops in South Africa; 120 in Tembisa are on our waiting list.',
            'business_model' => 'R95 a week per kit; kits pay back in about seven months.',
            'team' => 'Two founders: an electrician and a former spaza owner, with two installer learners.',
            'traction' => '26 shops paying every week; R32 000 revenue in November.',
            'amount' => 300000, 'equity' => 15, 'preMoney' => 1700000,
            'funds' => [['Solar kits', 70], ['Installer training', 20], ['Collections software', 10]],
        ],
        'demo-lima-water' => [
            'problem' => 'Small farms in Limpopo lose crops in dry spells because diesel pumps are costly and break down.',
            'solution' => 'Solar water pumps sold on instalments to farming co-ops, with a local technician on call.',
            'market' => 'About 30 000 small-scale irrigating farmers in Limpopo; 40 farms and two co-ops already buy from us.',
            'business_model' => 'Pumps on 24-month instalments (R1 450 a month), plus a yearly service plan.',
            'team' => 'An agricultural engineer and a farmer, with a technician trained through our mentor.',
            'traction' => '40 farms watered; R85 000 revenue last month and our first repeat order from a co-op.',
            'amount' => 500000, 'equity' => 20, 'preMoney' => 2000000,
            'funds' => [['Pump stock', 60], ['Technician vehicle and tools', 25], ['Working capital for instalments', 15]],
        ],
    ];

    /**
     * @param  list<array{0: string, 1: int}>  $shares  label and percentage
     * @return list<array{label: string, amount: int}>
     */
    private static function scaleFunds(array $shares, int $amount): array
    {
        $rows = array_map(fn (array $s): array => ['label' => $s[0], 'amount' => (int) round($amount * $s[1] / 100)], $shares);
        $rows[count($rows) - 1]['amount'] += $amount - array_sum(array_column($rows, 'amount'));

        return $rows;
    }

    /** @param  Collection<string, User>  $people */
    private function listedLikeTheRules(Collection $people): void
    {
        $admin = User::where('email', 'admin@demo.grassroots.test')->first();
        $grades = ['demo-kasi-solar' => ['B', 'Strong demand (120 shops waiting) and weekly phone payments; risk is kit theft and collections, covered by tracking and deposits.'],
            'demo-lima-water' => ['B', 'Paying farmers and a working pump; risk is diesel prices and seasonal cash flow, eased by the pilot with the municipality.']];
        foreach ($grades as $slug => [$grade, $thesis]) {
            $venture = Venture::with('team')->where('slug', $slug)->first();
            $pitch = $venture !== null ? Pitch::where('venture_id', $venture->id)->first() : null;
            if ($venture === null || $pitch === null || $venture->listed_at === null) {
                continue;
            }
            $listed = $venture->listed_at;
            $mentorship = Mentorship::firstOrCreate(['team_id' => $venture->team_id, 'mentor_id' => $people['mentor']->id],
                ['status' => 'active', 'started_at' => $listed->copy()->subMonths(3)]);
            $pitch->forceFill(['mentor_approved_by' => $mentorship->mentor_id, 'mentor_approved_at' => $listed->copy()->subDays(10),
                'mentor_note' => 'I have mentored this team; the numbers in the pitch match what I have seen.'])->save();
            VentureReview::firstOrCreate(['venture_id' => $venture->id, 'round' => 1], ['pitch_id' => $pitch->id, 'status' => 'approved',
                'submitted_by' => $venture->created_by, 'assigned_to' => $admin?->id, 'risk_grade' => $grade, 'thesis' => $thesis,
                'submitted_at' => $listed->copy()->subDays(9), 'due_at' => $listed->copy()->subDays(2), 'decided_by' => $admin?->id,
                'decided_at' => $listed->copy()->subDay(), 'decision_note' => 'Checks complete.']);
            // A complete pitch and ownership, as due diligence would have required. QA E2E-20 Each venture gets its own story,
            // and use of funds adds up to the amount raised.
            $copy = self::PITCH_COPY[$slug];
            foreach (['problem', 'solution', 'market', 'business_model', 'team', 'traction'] as $field) {
                if (blank($pitch->{$field}) || $slug === 'demo-lima-water') {
                    $pitch->{$field} = $copy[$field];
                }
            }
            if (! $pitch->hasDeal() || $slug === 'demo-lima-water') {
                $amount = (int) ($pitch->amount ?? $copy['amount']);
                $pitch->fill(['deal_type' => $pitch->deal_type ?? 'equity', 'amount' => $amount,
                    'terms' => ($pitch->terms ?: []) + ['equity_percent' => $copy['equity'], 'pre_money_valuation' => $copy['preMoney']],
                    'use_of_funds' => self::scaleFunds($copy['funds'], $amount)]);
            }
            $pitch->save();
            if ((float) $venture->people()->sum('shareholding') < 100) {
                $venture->people()->delete();
                $venture->people()->create(['user_id' => $venture->created_by, 'name' => User::find($venture->created_by)->name ?? 'Founder', 'role' => 'both',
                    'is_founder' => true, 'shareholding' => 100]);
            }
            // QA E2E-31 Kasi Solar asks investors to sign an NDA before its data room, so the NDA step can be shown and counted.
            if ($slug === 'demo-kasi-solar' && ! $venture->nda_required) {
                $venture->forceFill(['nda_required' => true, 'nda_text' => 'You agree to keep the information in Kasi Solar\'s data room confidential, to use it only to decide whether to invest, and not to share it with anyone outside your own advisers.'])->save();
            }
            if ($venture->listing_fee_paid_at === null && $venture->listing_fee_waived_at === null) {
                $venture->forceFill(['listing_fee_paid_at' => $listed->copy()->subHours(6)])->save();
            }
            // History in order: the team and its prototype come before the listing.
            $venture->team->forceFill(['created_at' => $listed->copy()->subMonths(4)])->save();
            PrototypeEvidence::where('venture_id', $venture->id)->where('created_at', '>', $listed)->update(['created_at' => $listed->copy()->subWeeks(3)]);
            Certificate::whereIn('user_id', $venture->team->members()->pluck('users.id'))->where('issued_at', '>', $listed)
                ->update(['issued_at' => $listed->copy()->subWeeks(5)]);
        }
    }

    /**
     * QA GE-019 Two more fully vetted mentors, so match scores and side-by-side comparison can be shown.
     * They sign in with the demo password but have no seeded work of their own.
     */
    private function moreMentors(): void
    {
        $mentors = [
            ['Thandi Energy Mentor', 'mentor2@demo.grassroots.test', '+27820000091', 'Solar installer turned business coach', 'Built and sold a rooftop solar company in Gauteng. I coach teams on costing installs, safety sign-off and getting onto municipal supplier lists.',
                ['energy', 'manufacturing'], ['English', 'Sesotho'], 'gauteng', ['mon' => ['evening'], 'thu' => ['evening']], ['idea', 'prototype'], ['finance', 'sales']],
            ['Pieter Agri Mentor', 'mentor3@demo.grassroots.test', '+27820000092', 'Farmer and agri-finance adviser', 'Third-generation farmer who now helps small growers get finance. I am good on cash flow, co-op contracts and selling into retail.',
                ['agriculture', 'water_sanitation'], ['English', 'Afrikaans', 'isiXhosa'], 'western_cape', ['wed' => ['morning'], 'sat' => ['morning']], ['pilot', 'growth'], ['finance', 'operations']],
        ];
        $course = Course::where('slug', 'mentor-onboarding')->first();
        foreach ($mentors as [$name, $email, $mobile, $headline, $bio, $sectors, $languages, $province, $availability, $stages, $expertise]) {
            $user = User::where('email', $email)->first() ?? User::forceCreate(['name' => $name, 'email' => $email, 'mobile' => $mobile,
                'password' => Hash::make(DemoSeeder::PASSWORD), 'email_verified_at' => now(), 'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(45)->toDateString(),
                'status' => 'active', 'preferred_channel' => 'sms', 'terms_accepted_at' => now(), 'verified_at' => now()->subMonths(5)]);
            $user->syncRoles(['mentor']);
            Consents::set($user, Consents::conductPurpose('mentor'), true);
            MentorApplication::firstOrCreate(['user_id' => $user->id], ['status' => MentorApplication::APPROVED, 'motivation' => $headline,
                'experience' => $bio, 'years_experience' => 15, 'expertise' => $expertise, 'sectors' => $sectors,
                'background_check_consent_at' => now()->subMonths(5), 'background_check' => 'passed', 'submitted_at' => now()->subMonths(5)]);
            MentorProfile::updateOrCreate(['user_id' => $user->id], ['headline' => $headline, 'bio' => $bio, 'capacity' => 2, 'availability' => $availability,
                'languages' => $languages, 'sectors' => $sectors, 'province' => $province, 'stages' => $stages, 'expertise' => $expertise]);
            if ($course !== null) {
                app(IssueCertificate::class)->handle($user, $course);
            }
        }
    }

    /**
     * Demo prep: a learner team waiting on the mentor, so the inbox decision (accept, ask a question, waitlist or decline)
     * can be shown live.
     *
     * @param  Collection<string, User>  $people
     */
    private function pendingRequest(Collection $people, User $mentor): void
    {
        $learner = $people->get('student');
        if ($learner === null) {
            return;
        }
        $team = Team::firstOrCreate(['slug' => 'demo-thusong-recycling'], ['name' => 'Thusong Recycling team', 'created_by' => $learner->id, 'invite_code' => 'DEMO03',
            'sector' => 'manufacturing', 'province' => 'gauteng', 'languages' => ['English', 'Sesotho'], 'stage' => 'idea']);
        $team->members()->syncWithoutDetaching([$learner->id => ['role' => 'lead', 'joined_at' => now()->subWeeks(3)]]);
        MentorshipRequest::firstOrCreate(['team_id' => $team->id, 'mentor_id' => $mentor->id], [
            'submitted_by' => $learner->id, 'status' => 'open', 'match_score' => 78, 'submitted_at' => now()->subDays(2), 'expires_at' => now()->addDays(5),
            'pitch' => 'We collect cans and plastic from taverns in Thusong and sell to a buy-back centre. We need help pricing collections and finding two more buyers.',
        ]);
    }

    /**
     * QA E2E-19, E2E-32 A published milestone plan on Lima Water: the first tranche released when the round was verified,
     * the second waiting for the mentor's review, so evidence, review and release can be walked through.
     */
    private function milestonePlan(User $mentor): void
    {
        $venture = Venture::where('slug', 'demo-lima-water')->first();
        if ($venture === null || MilestonePlan::where('venture_id', $venture->id)->exists()) {
            return;
        }
        $plan = MilestonePlan::create(['venture_id' => $venture->id, 'status' => 'published', 'published_at' => now()->subMonths(3)]);
        $plan->milestones()->createMany([
            ['position' => 1, 'title' => 'Round verified', 'evidence_required' => 'Released when our team verifies the round.', 'percent' => 40, 'status' => 'released', 'released_at' => now()->subMonths(2)],
            ['position' => 2, 'title' => 'Ten pumps installed and paid for', 'evidence_required' => 'Photos of each install and the ten customer payment records.', 'percent' => 60,
                'due_on' => now()->addMonth()->toDateString(), 'status' => 'submitted', 'submitted_at' => now()->subDays(2), 'mentor_id' => $mentor->id,
                'evidence_text' => 'Ten pumps are in at four co-ops. The install photos and the paid invoices are in the data room under Milestone 2.'],
        ]);
    }

    /**
     * S25 Part B Demo people give a gender and an address the way sign-up asks for them, so HQ's demographics report
     * shows real-looking totals. Fictional addresses only.
     *
     * @param  Collection<string, User>  $people
     */
    private function whereTheyAre(Collection $people): void
    {
        $places = [['gauteng', 'JHB', 'Orlando West', '1804'], ['gauteng', 'TSH', 'Mamelodi', '0122'], ['kwazulu_natal', 'ETH', 'Umlazi', '4031'],
            ['western_cape', 'CPT', 'Khayelitsha', '7784'], ['limpopo', 'LIM354', 'Seshego', '0742'], ['eastern_cape', 'BUF', 'Mdantsane', '5219']];
        $genders = ['woman', 'man', 'woman', 'man', 'prefer_not'];
        $i = 0;
        foreach ($people as $person) {
            [$province, $code, $suburb, $postal] = $places[$i % count($places)];
            $person->profile()->updateOrCreate(['user_id' => $person->id], [
                'gender' => $genders[$i % count($genders)], 'country' => 'ZA', 'province' => $province, 'municipality_code' => $code,
                'city' => Locations::municipality($code), 'suburb' => $suburb, 'street' => ($i + 1).' Demo Street', 'postal_code' => $postal,
            ]);
            $i++;
        }
    }

    /** S28 A plain sample picture for demo uploads (never a real document). */
    private function demoPicture(string $text, string $name): UploadedFile
    {
        $image = imagecreatetruecolor(640, 400);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 226, 240, 236));
        imagerectangle($image, 10, 10, 629, 389, (int) imagecolorallocate($image, 15, 118, 110));
        imagestring($image, 5, 30, 190, $text, (int) imagecolorallocate($image, 15, 23, 42));
        $path = tempnam(sys_get_temp_dir(), 'demo').'.png';
        imagepng($image, $path);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    /**
     * S41b A team plan mid-way: one milestone done and signed by both, one in progress with a late task and a comment,
     * one waiting for the mentor to approve, one not started. The plan itself is signed by the team only.
     *
     * @param  Collection<string, User>  $people
     */
    private function teamPlan(Collection $people): void
    {
        foreach (Mentorship::with('team')->where('mentor_id', $people['mentor']->id)->where('status', 'active')->get() as $ms) {
            $team = $ms->team;
            if (PlanMilestone::where('team_id', $team->id)->where('title', 'not like', 'From your sessions')->count() >= 3) {
                continue;
            }
            $lead = $team->members()->wherePivot('role', 'lead')->first() ?? $team->members()->first();
            $mentor = $people['mentor'];
            $rows = [
                ['Talk to 20 customers', 'Notes from 20 interviews', -60, -30, 'done', [['Write the interview questions', true], ['Do 20 interviews', true], ['Share what we learnt', true]]],
                ['First working prototype', 'Three customers use it for a week', -30, 10, 'doing', [['Buy parts', true], ['Build the first unit', true], ['Test with 3 customers', false, -2], ['Fix what breaks', false, 8]]],
                ['Price that customers pay', 'Five customers pay the price', -20, 5, 'review', [['Try three prices', true], ['Record who paid', true]]],
                ['Apply for seed funding', 'Application sent', 10, 45, 'todo', [['Draft the budget', false, 20], ['Ask the mentor to review', false, 30]]],
            ];
            foreach ($rows as $i => [$title, $doneWhen, $start, $due, $status, $tasks]) {
                $m = PlanMilestone::create(['team_id' => $team->id, 'title' => $title, 'done_when' => $doneWhen, 'starts_on' => now()->addDays($start)->toDateString(),
                    'due_on' => now()->addDays($due)->toDateString(), 'position' => $i, 'status' => $status, 'owner_id' => $lead?->id,
                    'team_signed_by' => in_array($status, ['done', 'review'], true) ? $lead?->id : null, 'team_signed_at' => in_array($status, ['done', 'review'], true) ? now()->subDays(3) : null,
                    'mentor_signed_by' => $status === 'done' ? $mentor->id : null, 'mentor_signed_at' => $status === 'done' ? now()->subDays(2) : null]);
                foreach ($tasks as $j => $t) {
                    PlanTask::create(['plan_milestone_id' => $m->id, 'title' => $t[0], 'position' => $j, 'owner_id' => $lead?->id,
                        'done_at' => $t[1] ? now()->subDays(5) : null, 'done_by' => $t[1] ? $lead?->id : null, 'due_on' => isset($t[2]) ? now()->addDays($t[2])->toDateString() : null]);
                }
                if ($status === 'doing') {
                    PlanComment::create(['plan_milestone_id' => $m->id, 'user_id' => $mentor->id, 'body' => 'Good progress. Send a photo of the unit when it runs.']);
                    PlanComment::create(['plan_milestone_id' => $m->id, 'user_id' => (int) $lead?->id, 'body' => 'Will do after the test on Saturday.']);
                }
                PlanActivity::create(['team_id' => $team->id, 'user_id' => $lead?->id, 'text' => 'added the milestone “'.$title.'”', 'plan_milestone_id' => $m->id]);
            }
            TeamPlan::updateOrCreate(['team_id' => $team->id], ['team_signed_by' => $lead?->id, 'team_signed_at' => now()->subDays(20)]);
            PlanActivity::create(['team_id' => $team->id, 'user_id' => $lead?->id, 'text' => 'signed “Price that customers pay” as done']);
        }
    }

    /**
     * S44 A support organisation's fund backing the demo mentor: the mentor's spending on Lima Water counts against it,
     * and any stake is held by the organisation.
     *
     * @param  Collection<string, User>  $people
     */
    private function mentorFund(Collection $people): void
    {
        $partner = $people['organisation_admin'];
        $org = Organisation::whereHas('members', fn ($q) => $q->where('users.id', $partner->id))->first();
        if ($org === null || MentorFund::where('organisation_id', $org->id)->exists()) {
            return;
        }
        $fund = MentorFund::create(['funder_kind' => 'organisation', 'organisation_id' => $org->id, 'department' => 'Enterprise development', 'owner_id' => $partner->id,
            'name' => 'Township prototypes 2027', 'purpose' => 'Prototype parts, testing and travel for teams our mentors work with.', 'pledged' => 150000, 'status' => 'active']);
        MentorFundMentor::create(['mentor_fund_id' => $fund->id, 'mentor_id' => $people['mentor']->id, 'status' => 'active', 'invited_by' => $partner->id, 'joined_at' => now()->subMonths(2)]);
        MentorInvestment::where('mentor_id', $people['mentor']->id)->update(['mentor_fund_id' => $fund->id]);
    }

    /**
     * S47 The demo mentorships as if accepted in the app: the accepted application with the terms the team saw, the
     * acceptance certificates and the acceptance certificate PDF.
     */
    private function acceptances(): void
    {
        foreach (Mentorship::with('team.members', 'mentor')->whereNull('mentorship_request_id')->get() as $m) {
            $lead = $m->team->members->first();
            if ($lead === null) {
                continue;
            }
            $r = MentorshipRequest::create(['team_id' => $m->team_id, 'mentor_id' => $m->mentor_id, 'submitted_by' => $lead->id, 'status' => 'accepted',
                'pitch' => 'We are building '.$m->team->name.' and want help to test the prototype with real customers and get ready to raise.', 'match_score' => 80,
                'submitted_at' => $m->started_at->copy()->subDays(3), 'expires_at' => $m->started_at->copy()->addDays(4), 'responded_at' => $m->started_at,
                'offer_terms' => MentorOffer::where('mentor_id', $m->mentor_id)->first()?->terms(), 'guardian_required' => false]);
            $m->update(['mentorship_request_id' => $r->id]);
            JourneyCertificates::accepted($r, $m);
            app(AcceptancePdf::class)->issue($r, $m, $m->mentor);
        }
    }

    /**
     * S54 Demo for the minutes of 28 Dec: Nomsa, a community innovator (no college), whose team finished the journey with
     * Thandi Energy Mentor and holds the Venture Builder certificate. Her pitch is listed, three investors fit it (one already
     * interested and waiting for her answer, one said no), and Bongani the idea buyer has offered to licence her idea.
     *
     * @param  Collection<string, User>  $people
     */
    private function marketStory(Collection $people): void
    {
        // Lima Water and Kasi Solar were already running businesses when they joined: HQ let them in through due diligence.
        Venture::whereIn('slug', ['demo-lima-water', 'demo-kasi-solar'])->whereNull('market_access_at')
            ->update(['market_access_at' => now()->subMonths(2), 'market_access_note' => 'Existing business: approved by HQ due diligence']);
        $mentor = User::where('email', 'mentor2@demo.grassroots.test')->first();
        if ($mentor === null || Team::where('slug', 'demo-ecobricks')->exists()) {
            return;
        }
        $make = fn (string $name, string $email, string $mobile, array $roles, int $age): User => tap(User::where('email', $email)->first() ?? User::forceCreate([
            'name' => $name, 'email' => $email, 'mobile' => $mobile, 'password' => Hash::make(DemoSeeder::PASSWORD), 'email_verified_at' => now(), 'mobile_verified_at' => now(),
            'date_of_birth' => now()->subYears($age)->toDateString(), 'status' => 'active', 'preferred_channel' => 'sms', 'terms_accepted_at' => now(), 'verified_at' => now()->subMonths(2),
        ]), fn (User $u) => $u->syncRoles($roles));

        // Zanele has just signed up as a community innovator (no college): no team and no mentor yet, for the live demo of step 1.
        $zanele = $make('Zanele Khumalo', 'zanele@demo.grassroots.test', '+27820000111', ['student', 'founder'], 24);
        Profile::updateOrCreate(['user_id' => $zanele->id], ['joined_as' => 'innovator', 'innovator_type' => 'community', 'province' => 'gauteng', 'completed_at' => now()->subDay(),
            'idea_summary' => 'An app that lets spaza shops order stock together to get wholesale prices.']);
        $nomsa = $make('Nomsa Dube', 'innovator@demo.grassroots.test', '+27820000101', ['student', 'founder'], 27);
        Profile::updateOrCreate(['user_id' => $nomsa->id], ['joined_as' => 'innovator', 'innovator_type' => 'community', 'province' => 'kwazulu_natal', 'completed_at' => now()->subMonths(5)]);
        $team = Team::create(['name' => 'EcoBricks team', 'slug' => 'demo-ecobricks', 'created_by' => $nomsa->id, 'invite_code' => 'DEMO04',
            'sector' => 'manufacturing', 'province' => 'kwazulu_natal', 'languages' => ['English', 'isiZulu'], 'stage' => 'pilot']);
        $team->members()->attach($nomsa->id, ['role' => 'lead', 'joined_at' => now()->subMonths(5)]);
        $m = Mentorship::create(['team_id' => $team->id, 'mentor_id' => $mentor->id, 'status' => 'active', 'started_at' => now()->subMonths(4)]);
        foreach ([['Paver mould works with 60% plastic', now()->subMonths(3)], ['20 test pavers pass the load test', now()->subMonths(2)], ['First paying customer: 400 pavers', now()->subWeeks(3)]] as $i => [$title, $at]) {
            PlanMilestone::create(['team_id' => $team->id, 'title' => $title, 'status' => 'done', 'position' => $i + 1, 'due_on' => $at->toDateString(),
                'team_signed_by' => $nomsa->id, 'team_signed_at' => $at, 'mentor_signed_by' => $mentor->id, 'mentor_signed_at' => $at]);
        }
        $venture = Venture::create(['team_id' => $team->id, 'created_by' => $nomsa->id, 'kind' => 'team_project', 'name' => 'EcoBricks', 'slug' => 'demo-ecobricks',
            'tagline' => 'Paving bricks made from township plastic waste', 'description' => 'EcoBricks collects plastic waste from Umlazi and presses it with sand into paving bricks that are cheaper than concrete. Waste pickers are paid per kilogram.',
            'stage' => 'pilot', 'status' => 'live', 'sector' => 'manufacturing', 'province' => 'kwazulu_natal', 'submitted_at' => now()->subWeeks(2), 'listed_at' => now()->subWeek()]);
        Pitch::create(['venture_id' => $venture->id, 'status' => 'listed', 'deal_type' => 'equity', 'amount' => 250000,
            'story' => 'Umlazi throws away 30 tonnes of plastic a month. Our pavers cost 20% less than concrete and the first 400 are already laid.']);
        PrototypeEvidence::create(['venture_id' => $venture->id, 'level' => 4, 'created_by' => $nomsa->id, 'users_tested' => 25,
            'summary' => '400 pavers laid at a crèche in Umlazi; they passed the load test and cost 20% less than concrete.',
            'verified_at' => now()->subMonth(), 'verified_by' => $people['admin']->id, 'verification_note' => 'Saw the pavers and the load-test report.']);
        // Both sides signed the agreement, the prototype and "Moved to Venture Builder": the certificate is issued by the app itself.
        $this->acceptances();
        foreach (['agreement', 'confirm:prototype', 'confirm:venture'] as $item) {
            foreach ([$nomsa, $mentor] as $who) {
                MentorshipEvidence::sign($m->fresh() ?? $m, $item, $who, '127.0.0.1', 'demo');
            }
        }

        // Investors who fit EcoBricks: manufacturing, pilot stage, KwaZulu-Natal, equity.
        $fits = [
            ['Lerato Mokoena', 'investor2@demo.grassroots.test', '+27820000102', 'individual', ['manufacturing', 'environment'], ['pilot', 'raise'], ['kwazulu_natal'], 20000, 150000],
            ['Ubuntu Seed Fund', 'investor3@demo.grassroots.test', '+27820000103', 'company', ['manufacturing', 'construction'], ['pilot'], [], 100000, 500000],
            ['Kabelo Angel', 'investor4@demo.grassroots.test', '+27820000104', 'individual', ['environment', 'manufacturing'], ['idea', 'prototype'], ['gauteng'], 10000, 50000],
        ];
        foreach ($fits as [$name, $email, $mobile, $type, $sectors, $stages, $provinces, $min, $max]) {
            $investor = $make($name, $email, $mobile, ['investor'], 44);
            InvestorProfile::updateOrCreate(['user_id' => $investor->id], ['plan' => 'member', 'onboarded_at' => now()->subMonths(3), 'investor_type' => $type,
                'sectors' => $sectors, 'stages' => $stages, 'provinces' => $provinces, 'deal_types' => ['equity'], 'ticket_min' => $min, 'ticket_max' => $max]);
            PitchLinkAnswer::firstOrCreate(['user_id' => $investor->id, 'venture_id' => $venture->id], ['linked' => false, 'answered_at' => now()->subDays(4)]);
        }
        $ubuntu = User::where('email', 'investor3@demo.grassroots.test')->firstOrFail();
        PitchIntroduction::create(['venture_id' => $venture->id, 'investor_id' => $ubuntu->id, 'sent_by' => $nomsa->id, 'sent_at' => now()->subDays(4), 'viewed_at' => now()->subDays(3),
            'message' => 'We are raising R250 000 to buy a second press. You back pilot-stage manufacturing, so we thought of you.']);
        InvestorDecision::create(['venture_id' => $venture->id, 'user_id' => $ubuntu->id, 'decision' => 'interested', 'comment' => 'Strong pilot. We want to see the unit costs.']);
        InvestorQuestion::create(['venture_id' => $venture->id, 'user_id' => $ubuntu->id, 'body' => 'What does one paver cost you to make, and what do you sell it for?', 'shared' => false]);
        $kabelo = User::where('email', 'investor4@demo.grassroots.test')->firstOrFail();
        PitchIntroduction::create(['venture_id' => $venture->id, 'investor_id' => $kabelo->id, 'sent_by' => $nomsa->id, 'sent_at' => now()->subDays(6), 'viewed_at' => now()->subDays(5)]);
        InvestorDecision::create(['venture_id' => $venture->id, 'user_id' => $kabelo->id, 'decision' => 'pass', 'reason' => 'fit', 'comment' => 'I only back idea and prototype stage.']);

        // Nomsa's idea, visible to idea buyers because she holds the certificate, with an open licence offer from Bongani.
        $idea = Idea::create(['owner_id' => $nomsa->id, 'slug' => 'demo-plastic-paver-press', 'title' => 'Hand-operated plastic paver press',
            'teaser' => 'A press any community can build to turn plastic waste and sand into paving bricks.',
            'body' => str_repeat('Melted plastic is mixed with sand in a heated drum and pressed into a steel mould; one press makes 300 pavers a day. ', 3),
            'sector' => 'manufacturing', 'deal' => 'either', 'asking_price' => 80000, 'readiness' => 'validated', 'interviews' => 30, 'status' => 'draft']);
        $idea->forceFill(['fingerprint' => $idea->computeFingerprint(), 'registered_at' => now()->subWeeks(2), 'status' => 'listed'])->save();
        $buyer = $people->get('idea_buyer');
        if ($buyer !== null) {
            IdeaOffer::create(['idea_id' => $idea->id, 'buyer_id' => $buyer->id, 'deal' => 'licence', 'amount' => 60000, 'status' => 'open', 'waiting_on' => $nomsa->id,
                'terms' => 'Licence to build and sell the press in Gauteng for 3 years.']);
        }
    }

    /**
     * S55 Idea marketplace demo: ideas and prototypes across categories from several sellers, two featured, one prototype
     * checked by HQ and one waiting, and Bongani's buying preferences so "For you" has matches.
     *
     * @param  Collection<string, User>  $people
     */
    /**
     * S60 After registration: an incubator with an open intake (Lerato, incubator@), a few months of sales and a referral
     * asked for Lima Water, so the Grow tab, the incubator's page and HQ's referral desk all have something to show.
     *
     * @param  Collection<string, User>  $people
     */
    private function growthDemo(Collection $people): void
    {
        $lerato = User::where('email', 'incubator@demo.grassroots.test')->first() ?? User::forceCreate([
            'name' => 'Lerato Incubator', 'email' => 'incubator@demo.grassroots.test', 'mobile' => '+27820000130', 'password' => Hash::make(DemoSeeder::PASSWORD),
            'email_verified_at' => now(), 'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(38)->toDateString(), 'status' => 'active',
            'preferred_channel' => 'sms', 'terms_accepted_at' => now(), 'verified_at' => now()->subMonths(2),
        ]);
        $lerato->syncRoles(['organisation_admin']);
        $hub = Organisation::firstOrCreate(['slug' => 'demo-ubuntu-incubator'], ['name' => 'Ubuntu Incubation Hub', 'type' => 'incubator', 'verified_at' => now(), 'province' => 'gauteng',
            'tagline' => 'Six-month incubation for township ventures']);
        $hub->members()->syncWithoutDetaching([$lerato->id => ['role' => 'admin']]);
        IncubationIntake::firstOrCreate(['organisation_id' => $hub->id, 'title' => 'Township ventures, March intake'], [
            'description' => 'Six months of weekly coaching, a shared workshop in Soweto, bookkeeping help and a demo day with buyers. For approved ventures with a working product.',
            'sectors' => null, 'seats' => 12, 'closes_on' => now()->addWeeks(6)->toDateString(), 'status' => 'open', 'created_by' => $lerato->id,
        ]);
        $lima = Venture::where('slug', 'demo-lima-water')->first();
        if ($lima !== null) {
            foreach ([[3, 14, 18500, 3], [2, 19, 24200, 4], [1, 26, 31800, 5]] as [$ago, $customers, $revenue, $jobs]) {
                $month = now()->subMonthsNoOverflow($ago)->startOfMonth();
                (VentureTraction::where('venture_id', $lima->id)->whereDate('month', $month->toDateString())->first() ?? new VentureTraction(['venture_id' => $lima->id, 'month' => $month]))
                    ->fill(['customers' => $customers, 'revenue' => $revenue, 'jobs' => $jobs, 'reported_by' => $people['founder']->id])->save();
            }
            VentureReferral::firstOrCreate(['venture_id' => $lima->id, 'kind' => 'banking'], [
                'need' => 'A business account that takes card payments at farmers markets, and a small asset loan for two more pumps.',
                'status' => 'requested', 'requested_by' => $people['founder']->id,
            ]);
        }
    }

    /**
     * S61 The Township Jobs Challenge story: Demo City runs it, the Department of Economic Development sponsors the prize,
     * Kamo (campus ambassador) brought in the three teams that entered, and Big Bank's mentor community can take the
     * finalists. The challenge is open with entries in, so the story can close it, judge, announce and match mentors live.
     *
     * @param  Collection<string, User>  $people
     */
    private function townshipJobs(Collection $people): void
    {
        $city = Organisation::where('slug', 'demo-city-enterprise')->first();
        $department = Organisation::where('slug', 'demo-ded')->first();
        $chapter = Organisation::where('slug', 'demo-uj-chapter')->first();
        $ambassador = User::where('email', 'ambassador@demo.grassroots.test')->first();
        $judge = User::where('email', 'mentor2@demo.grassroots.test')->first();
        if ($city === null || $department === null || $chapter === null || $ambassador === null) {
            return;
        }
        $corporate = User::where('email', 'corporate@demo.grassroots.test')->first();
        $challenge = Challenge::firstOrCreate(['slug' => 'demo-township-jobs'], [
            'organisation_id' => $city->id, 'sponsor_organisation_id' => $department->id, 'created_by' => $corporate?->id,
            'title' => 'Township jobs challenge', 'summary' => 'Ideas that can create 1 000 jobs in Soweto within a year.',
            'brief' => "Soweto has more young people looking for work than jobs nearby. We want ideas that put people to work close to home within twelve months: services the township needs, ways for small businesses to hire, or skills that lead straight to paid work.\n\nTell us who would be employed, how many in the first year, what it costs per job and what you need from the city to start.",
            'sector' => null, 'prize_description' => 'R100 000 shared by three winners, plus a paid pilot with the city', 'prize_value' => 100000,
            'criteria' => [['name' => 'Jobs in the first year', 'weight' => 40], ['name' => 'Can start within 3 months', 'weight' => 30], ['name' => 'Cost per job', 'weight' => 30]],
            'pathways' => ['mentoring', 'pilot'], 'opens_at' => now()->subWeeks(3), 'closes_at' => now()->addDays(10), 'published_at' => now()->subWeeks(3),
        ]);
        if ($judge !== null) {
            $challenge->judges()->syncWithoutDetaching([$judge->id]);
        }
        $entries = [
            ['Palesa Mokoena', 'palesa@demo.grassroots.test', '+27820000151', 'Kasi Jobs Board', 'A WhatsApp jobs board for Soweto streets',
                'Shops, salons and builders post day jobs on WhatsApp; vetted local people take them and get paid by phone. 300 people working in year one.'],
            ['Thabang Nkosi', 'thabang@demo.grassroots.test', '+27820000152', 'Spaza Delivery Crew', 'Bicycle delivery for spaza shops',
                'Young people deliver stock and orders from spaza shops on cargo bikes. Each crew of 10 riders serves 40 shops. 120 jobs in year one.'],
            ['Nandi Dlamini', 'nandi@demo.grassroots.test', '+27820000153', 'Township Tutors', 'Paid after-school tutors from the same street',
                'Matriculants tutor primary school children after school, paid by parents and a school fund. 200 tutors in year one.'],
        ];
        foreach ($entries as $i => [$name, $email, $mobile, $teamName, $title, $summary]) {
            $u = User::where('email', $email)->first() ?? User::forceCreate([
                'name' => $name, 'email' => $email, 'mobile' => $mobile, 'password' => Hash::make(DemoSeeder::PASSWORD), 'email_verified_at' => now(),
                'mobile_verified_at' => now()->subDays(12 - $i), 'date_of_birth' => now()->subYears(21 + $i)->toDateString(), 'status' => 'active',
                'preferred_channel' => 'sms', 'terms_accepted_at' => now(), 'verified_at' => now()->subWeek(),
                'referred_by' => $ambassador->id, 'referred_organisation_id' => $chapter->id,
            ]);
            $u->syncRoles(['student']);
            $team = Team::firstOrCreate(['slug' => 'demo-'.Str::slug($teamName)], ['name' => $teamName, 'created_by' => $u->id, 'invite_code' => 'DTJ00'.$i,
                'province' => 'gauteng', 'stage' => 'idea']);
            $team->members()->syncWithoutDetaching([$u->id => ['role' => 'lead', 'joined_at' => now()->subWeeks(2)]]);
            ChallengeSubmission::firstOrCreate(['challenge_id' => $challenge->id, 'user_id' => $u->id], [
                'team_id' => $team->id, 'title' => $title, 'summary' => $summary,
                'details' => $summary.' We have tested it with a few people on our street and want to grow it with the city.',
                'fingerprint' => hash('sha256', $title), 'submitted_at' => now()->startOfMonth()->addDays($i)->min(now()), 'status' => 'submitted',
                'pathway' => $i === 0 ? 'pilot' : 'mentoring',
            ]);
        }
        // Big Bank's mentor community has two more mentors with room for finalists.
        $bank = Organisation::where('slug', 'demo-big-bank')->first();
        foreach (['mentor2@demo.grassroots.test', 'mentor3@demo.grassroots.test'] as $mail) {
            $m = User::where('email', $mail)->first();
            if ($bank !== null && $m !== null) {
                OrganisationMentor::firstOrCreate(['organisation_id' => $bank->id, 'mentor_id' => $m->id], ['status' => 'active', 'joined_at' => now()->subMonths(2)]);
            }
        }
    }

    /** @param  Collection<string, User>  $people */
    private function ideaMarket(Collection $people): void
    {
        if (Idea::where('slug', 'demo-spaza-group-buying')->exists()) {
            return;
        }
        $seller = fn (string $email): ?User => User::where('email', $email)->first();
        $thabo = User::where('email', 'seller@demo.grassroots.test')->first() ?? User::forceCreate([
            'name' => 'Thabo Mokoena', 'email' => 'seller@demo.grassroots.test', 'mobile' => '+27820000120', 'password' => Hash::make(DemoSeeder::PASSWORD),
            'email_verified_at' => now(), 'mobile_verified_at' => now(), 'date_of_birth' => now()->subYears(41)->toDateString(), 'status' => 'active',
            'preferred_channel' => 'sms', 'terms_accepted_at' => now(), 'verified_at' => now()->subMonths(3),
        ]);
        $thabo->syncRoles(['founder']);
        Profile::updateOrCreate(['user_id' => $thabo->id], ['joined_as' => 'innovator', 'innovator_type' => 'community', 'province' => 'gauteng', 'completed_at' => now()->subMonths(3)]);

        $ideas = [
            ['demo-spaza-group-buying', 'zanele@demo.grassroots.test', 'retail', 'idea', 'either', 35000, 'Spaza shops order stock together on WhatsApp and get wholesale prices.',
                'Small shops pay up to 25% more than supermarkets because they buy in small amounts.', false],
            ['demo-school-shoe-swap', $thabo->email, 'education', 'idea', 'sale', 15000, 'A school-shoe swap and repair network run by parents through schools.',
                'Families spend R600 a year per child on school shoes that are outgrown in months.', false],
            ['demo-greywater-garden-kit', $thabo->email, 'water_sanitation', 'prototype', 'licence', 120000, 'A R900 kit that sends bath and washing water to a food garden, built from parts sold at any hardware store.',
                'Townships face water restrictions while food gardens die in dry months.', true],
            ['demo-taxi-rank-solar-lockers', $thabo->email, 'energy', 'prototype', 'either', 180000, 'Solar phone-charging lockers at taxi ranks, paid with a cell-phone voucher.',
                'Commuters lose hours finding a place to charge during load shedding.', false],
            ['demo-maize-moisture-meter', 'learner@demo.grassroots.test', 'agriculture', 'idea', 'royalty', null, 'A R150 moisture meter that tells small farmers when maize is dry enough to store.',
                'Up to a third of stored maize rots on small farms because it was stored too wet.', false],
            ['demo-clinic-queue-sms', $thabo->email, 'health', 'idea', 'sale', 25000, 'Patients get an SMS when their turn at the clinic is close, so they wait at home.',
                'People queue for five hours at public clinics, many of them sick or elderly.', false],
            ['demo-braai-briquettes', 'innovator@demo.grassroots.test', 'environment', 'prototype', 'sale', 60000, 'Braai briquettes pressed from sawdust and waste paper, sold in 5 kg bags.',
                'Charcoal is expensive and comes from cut trees; sawmills throw sawdust away.', false],
            ['demo-hair-salon-booking', 'zanele@demo.grassroots.test', 'beauty', 'idea', 'either', 20000, 'Township hair salons take bookings and deposits through a USSD menu.',
                'Salons lose a day of income a week to no-shows.', false],
            ['demo-tourism-homestay-guide', $thabo->email, 'tourism', 'idea', 'licence', 40000, 'Village homestays with local guides, bookable by foreign tourists in one place.',
                'Tourist money skips rural villages that have the stories and the hospitality.', false],
            ['demo-borehole-sensor-app', 'learner@demo.grassroots.test', 'water_sanitation', 'idea', 'either', 30000, 'A phone alert when a community borehole pump stops or the tank runs low.',
                'Broken pumps go unreported for weeks and villages go without water.', false],
        ];
        foreach ($ideas as [$slug, $email, $sector, $readiness, $deal, $price, $teaser, $problem, $checked]) {
            $owner = $seller($email);
            if ($owner === null) {
                continue;
            }
            $title = match ($slug) {
                'demo-spaza-group-buying' => 'Spaza group buying', 'demo-school-shoe-swap' => 'School shoe swap', 'demo-greywater-garden-kit' => 'Greywater garden kit',
                'demo-taxi-rank-solar-lockers' => 'Taxi-rank solar charging lockers', 'demo-maize-moisture-meter' => 'Maize moisture meter', 'demo-clinic-queue-sms' => 'Clinic queue SMS',
                'demo-braai-briquettes' => 'Sawdust braai briquettes', 'demo-hair-salon-booking' => 'Salon bookings by USSD', 'demo-tourism-homestay-guide' => 'Village homestays',
                default => 'Borehole sensor alert',
            };
            $idea = Idea::create(['owner_id' => $owner->id, 'slug' => $slug, 'title' => $title, 'teaser' => $teaser, 'problem' => $problem,
                'body' => $teaser.' '.str_repeat('Here is exactly how it works, what it costs to make, who buys it and how to start in the first month. ', 3),
                'sector' => $sector, 'deal' => $deal, 'asking_price' => $price, 'readiness' => $readiness, 'interviews' => $readiness === 'idea' ? 6 : 25, 'status' => 'draft']);
            $idea->forceFill(['fingerprint' => $idea->computeFingerprint(), 'registered_at' => now()->subDays(random_int(3, 40)), 'status' => 'listed', 'ownership' => 'own',
                'declaration' => ['text' => IdeaController::DECLARATION, 'hash' => hash('sha256', IdeaController::DECLARATION), 'at' => now()->subDays(3)->toIso8601String(), 'ip' => '127.0.0.1'],
                'listing_fee' => 'covered', 'fee_note' => 'Covered by Grassroots Enterprise during the pilot', 'views' => random_int(4, 60),
                'proof_verified_at' => $checked ? now()->subDays(2) : null, 'proof_verified_by' => $checked ? $people['admin']->id : null,
                'featured_until' => in_array($slug, ['demo-greywater-garden-kit', 'demo-spaza-group-buying'], true) ? now()->addDays(20) : null])->save();
        }
        // The taxi-rank lockers prototype has proof uploaded and is waiting for HQ's check.
        $lockers = Idea::where('slug', 'demo-taxi-rank-solar-lockers')->first();
        if ($lockers !== null) {
            $doc = Document::create(['documentable_type' => $lockers->getMorphClass(), 'documentable_id' => $lockers->id, 'disk' => DocumentStorage::disk(), 'path' => 'demo/locker-test-report.pdf', 'original_name' => 'Locker test report.pdf',
                'mime_type' => 'application/pdf', 'size' => 1200, 'checksum' => hash('sha256', 'demo-locker'), 'uploaded_by' => $lockers->owner_id]);
            Storage::disk(DocumentStorage::disk())->put('demo/locker-test-report.pdf', "%PDF-1.4\n% demo test report\n");
            $lockers->forceFill(['proof_document_id' => $doc->id])->save();
        }
        // Bongani buys water, agriculture and energy ideas and prototypes, to licence, up to R150 000.
        $buyer = $people->get('idea_buyer');
        if ($buyer !== null) {
            IdeaBuyerProfile::updateOrCreate(['user_id' => $buyer->id], ['organisation' => 'Bongani Development Partners', 'interests' => ['water_sanitation', 'agriculture', 'energy'],
                'kinds' => ['prototype', 'idea'], 'deals' => ['licence'], 'budget_max' => 150000, 'about' => 'Ideas we can licence and roll out in rural municipalities.']);
        }
    }
}
