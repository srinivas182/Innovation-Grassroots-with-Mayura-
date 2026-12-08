<?php

namespace Database\Seeders;

use App\Modules\Learning\Enums\CourseLevel;
use App\Modules\Learning\Enums\CourseTrack;
use App\Modules\Learning\Enums\LessonType;
use App\Modules\Learning\Models\Course;
use Illuminate\Database\Seeder;

/**
 * Recommended default courses. Staff can edit any lesson in the course builder.
 * Figures were checked against official sources in December 2026; lessons point
 * learners to the official site for anything that changes (fees, thresholds).
 */
class FoundationTrackSeeder extends Seeder
{
    public function run(): void
    {
        $this->course(
            ['slug' => 'foundation-building-a-business-in-south-africa', 'title' => 'Foundation: Building a business in South Africa', 'summary' => 'Six short lessons on starting, registering, funding and pitching a business in South Africa. Required before you apply to a mentor.', 'track' => CourseTrack::Foundation, 'position' => 1],
            $this->foundationLessons(),
            $this->foundationQuiz(),
        );

        $this->course(
            ['slug' => 'bookkeeping-basics', 'title' => 'Bookkeeping basics', 'summary' => 'Keep simple records of money in and money out, and understand your cash flow.', 'track' => CourseTrack::Elective, 'position' => 10],
            $this->bookkeepingLessons(),
            null,
        );

        $this->course(
            ['slug' => 'mentor-onboarding', 'title' => 'Mentor onboarding', 'summary' => 'How mentoring works on Grassroots Enterprise, how to run good sessions, and how we keep young people safe. Required before you appear in the mentor directory.', 'track' => CourseTrack::Mentor, 'position' => 1],
            $this->mentorLessons(),
            $this->mentorQuiz(),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{0: string, 1: string, 2: int}>  $lessons
     * @param  array{0: string, 1: string, 2: list<array{0: string, 1: list<string>, 2: int, 3: string}>}|null  $quiz
     */
    protected function course(array $attributes, array $lessons, ?array $quiz): void
    {
        $course = Course::updateOrCreate(['slug' => $attributes['slug']], $attributes + [
            'level' => CourseLevel::Beginner, 'language' => 'English', 'published_at' => now(),
        ]);

        $position = 1;
        foreach ($lessons as [$title, $body, $minutes]) {
            $course->lessons()->updateOrCreate(['title' => $title], [
                'position' => $position++, 'type' => LessonType::Text, 'body' => trim($body), 'minutes' => $minutes,
            ]);
        }

        if ($quiz !== null) {
            [$title, $intro, $questions] = $quiz;
            $lesson = $course->lessons()->updateOrCreate(['title' => $title], [
                'position' => $position, 'type' => LessonType::Quiz, 'body' => $intro, 'minutes' => 5,
            ]);
            foreach ($questions as $i => [$prompt, $options, $correct, $explanation]) {
                $lesson->questions()->updateOrCreate(['position' => $i + 1], [
                    'prompt' => $prompt, 'options' => $options, 'correct_option' => $correct, 'explanation' => $explanation,
                ]);
            }
        }

        $course->update(['minutes' => (int) $course->lessons()->sum('minutes')]);
    }

    /** @return list<array{0: string, 1: string, 2: int}> */
    private function foundationLessons(): array
    {
        return [
            ['Starting a business in South Africa', <<<'TXT'
Every good business starts with a problem that real people have and will pay to solve. Before you think about a logo or a company name, write one sentence: "I help [who] to [do what] because [why it matters now]." For example: "I help spaza shop owners in Soweto keep fresh produce longer because they lose stock every week in summer."

Next, test that sentence with at least ten real people who have the problem. Ask them how they deal with it today, what it costs them and what they have already tried. Do not pitch your idea yet; listen. If most of them describe the problem in their own words and some have already spent money trying to fix it, you are onto something.

Start small. A first version can be a service you deliver by hand, a WhatsApp group, or a simple stall. This lets you learn what customers value before you spend money on equipment or software.

Keep a short notebook of what you learn: who you spoke to, what surprised you, and what you would change. Your mentor will ask to see it.

> Activity: write your one-sentence problem statement and list the ten people you will speak to this week.
TXT, 10],
            ['Customers and pricing', <<<'TXT'
Your customer is the person who pays, which is not always the person who uses the product. A school might pay for a learner app; a municipality might pay for a waste service that households use. Write down who pays, who uses, and who decides.

Find out what customers pay today for the alternatives, including doing nothing. This is the ceiling for your price. Then work out your costs:
• Direct costs for each sale (stock, transport, data, packaging)
• Fixed monthly costs (rent, phone, subscriptions, your own salary)

A price must cover direct costs with enough left over to pay the fixed costs at a realistic number of sales. A simple check: (price − direct cost) × sales per month should be more than your fixed costs.

Value-based pricing asks a different question: how much money or time does your product save the customer? If you save a farmer R2 000 a month, charging R400 is easy to justify.

Never compete only on being the cheapest. Small businesses rarely win price wars. Compete on reliability, speed, being local and knowing your customer.

> Activity: calculate the lowest price you can sell at without losing money, then ask three customers what they would pay.
TXT, 10],
            ['Registering with CIPC and SARS', <<<'TXT'
You can trade as a sole proprietor under your own name, but most founders who want investors, contracts or grants register a private company, called a "(Pty) Ltd". A company is a separate legal person: it can own assets, sign contracts and raise investment.

Companies are registered with the Companies and Intellectual Property Commission (CIPC). The simplest route is BizPortal (bizportal.gov.za), the CIPC's online service. In December 2026 BizPortal listed registration at R125 without a reserved name and R175 including a name. Fees can change, so always check the official site before you pay, and be careful of agents who charge far more for the same service.

What you need: the ID numbers and contact details of every director, a business address, and, if you want one, a name to reserve. You receive a registration number in the format 2026/123456/07 and a registration certificate (CoR 14.3).

Tax: a company is registered for income tax with SARS when it is registered with CIPC. You may also need to register as an employer if you pay salaries. VAT registration became compulsory only once taxable sales are above R2.3 million in a 12-month period (from 1 April 2026; it was R1 million before). You may register voluntarily from R120 000 in sales.

After registering, remember the yearly duties: file the CIPC annual return, keep the beneficial ownership register up to date, and submit tax returns on time. Missing these leads to penalties or deregistration.

> Activity: check whether your preferred company name is available on BizPortal.
TXT, 12],
            ['CSD and B-BBEE basics', <<<'TXT'
Government departments, municipalities and state-owned companies may only buy from suppliers registered on the Central Supplier Database (CSD) at csd.gov.za. Registration is free. You will need your company registration number, tax details, bank details and director information. Your tax status must be in good standing, so keep SARS returns up to date.

Broad-Based Black Economic Empowerment (B-BBEE) measures how a business contributes to economic transformation. Large buyers earn points for buying from empowering suppliers, so your B-BBEE level can help you win contracts.

Small businesses have it easier:
• An Exempted Micro-Enterprise (EME) has annual revenue of R10 million or less. It does not need a verification certificate; a sworn affidavit is enough. A 100% black-owned EME is Level 1, at least 51% black-owned is Level 2, and others are Level 4.
• A Qualifying Small Enterprise (QSE) has revenue between R10 million and R50 million.

Some sector codes use different thresholds, so check the code for your industry. Affidavit templates are available free from the Department of Trade, Industry and Competition. Never sign an affidavit that is not true: it is a criminal offence.

> Activity: list the documents you need for CSD and check which ones you already have.
TXT, 10],
            ['Grants and funding', <<<'TXT'
Money for a business comes in four main forms:
• Grants do not need to be paid back, but they come with strict rules and reporting.
• Loans must be repaid with interest. Development finance institutions often lend to businesses banks turn away.
• Equity investment gives an investor part of your company in exchange for money.
• Revenue-based or blended funding mixes these.

South African public funders include the National Youth Development Agency (NYDA) for founders aged 18 to 35, the Small Enterprise Finance Agency (sefa), the National Empowerment Fund (NEF), the Industrial Development Corporation (IDC), the Technology Innovation Agency (TIA) and SETA discretionary grants. Each has its own eligibility, amounts and deadlines; the Funding Hub on this platform keeps them in one place.

What funders look for: a clear problem and customer, proof that people buy (even small sales), a realistic budget that shows exactly what the money is for, a committed team, and compliance (registered company, tax in order, CSD where needed).

Beware of anyone who asks for a fee to "guarantee" a grant. Official programmes never charge to apply.

> Activity: open the Funding Hub and save two programmes you might be eligible for.
TXT, 10],
            ['Pitching', <<<'TXT'
A pitch is a short story that makes someone want to learn more. For a three-minute pitch, use this order:

1. Problem: who has it and why it hurts (one real example beats statistics).
2. Solution: what you do, in plain words.
3. Customers: who pays and how you reach them.
4. Traction: sales, users, pilots or letters of intent. Numbers matter.
5. Team: why you are the people to do this.
6. The ask: how much you need, what it buys, and what it will achieve.

Prepare for the five questions investors ask most: How big can this get? Who are your competitors? How do you make money on each sale? What are the biggest risks? Why now?

Practise out loud, time yourself, and ask your mentor for blunt feedback. A pitch deck should support your words, not repeat them: one idea per slide, large text, real photos.

On Grassroots Enterprise you can pitch to investors only once your mentor marks your project ready. Use your mentor sessions to get there.

> Activity: record yourself giving a three-minute pitch on your phone and watch it back.
TXT, 10],
        ];
    }

    /** @return array{0: string, 1: string, 2: list<array{0: string, 1: list<string>, 2: int, 3: string}>} */
    private function foundationQuiz(): array
    {
        return ['Foundation check', 'Answer five questions. You need 70% to pass and earn your Foundation certificate.', [
            ['Where do you register a company in South Africa?', ['SARS', 'CIPC (for example through BizPortal)', 'CSD', 'NYDA'], 1, 'The Companies and Intellectual Property Commission (CIPC) registers companies; BizPortal is its online service.'],
            ['What must a supplier do before selling to government?', ['Register on the Central Supplier Database (CSD)', 'Open a bank account in Pretoria', 'Get a liquor licence', 'Nothing'], 0, 'Government buyers may only use suppliers registered on the CSD. Registration is free.'],
            ['What should you do before spending money on your idea?', ['Build the full product', 'Test it with real customers', 'Print business cards', 'Rent an office'], 1, 'Talking to real customers first shows whether people will pay.'],
            ['From 1 April 2026, VAT registration is compulsory once taxable sales in 12 months are above…', ['R50 000', 'R1 million', 'R2.3 million', 'R10 million'], 2, 'The compulsory threshold rose from R1 million to R2.3 million on 1 April 2026.'],
            ['What comes last in a short pitch?', ['The problem', 'The team', 'The ask', 'Your hobbies'], 2, 'End with a clear ask: what you need and what it will achieve.'],
        ]];
    }

    /** @return list<array{0: string, 1: string, 2: int}> */
    private function bookkeepingLessons(): array
    {
        return [
            ['Money in, money out', <<<'TXT'
Bookkeeping is simply writing down every amount of money that comes in and goes out, on the day it happens.

Keep business money separate from personal money. Open a separate bank account for the business, even a basic one, and pay yourself a fixed amount instead of taking cash when you need it.

For each transaction, record: the date, who paid or was paid, what it was for, the amount, and how it was paid (cash, card, EFT). Keep the slip or invoice: take a photo on your phone and file it in a folder for that month.

A notebook works, but a free spreadsheet or accounting app saves time and adds up totals for you. At the end of each week, check that your records match your bank statement.

Good records help you price correctly, apply for funding, pay the right tax and show investors that you are in control.
TXT, 8],
            ['Understanding cash flow', <<<'TXT'
Profit is what is left after costs over a period. Cash flow is when money actually arrives and leaves. A profitable business can still run out of cash, for example when customers pay after 60 days but suppliers want payment now.

Make a simple cash-flow forecast: list the next three months, write the cash you expect to receive in each month and the cash you must pay out. The difference shows whether you will have money in the bank at the end of each month.

Ways to improve cash flow: ask for deposits, invoice on the same day you deliver, follow up late payments politely but firmly, negotiate longer terms with suppliers, and avoid tying up cash in too much stock.

Review your forecast every week. If you see a gap coming, talk to your mentor early: there are more options a month before a problem than a day before it.
TXT, 8],
        ];
    }

    /** @return list<array{0: string, 1: string, 2: int}> */
    private function mentorLessons(): array
    {
        return [
            ['How mentoring works here', <<<'TXT'
On Grassroots Enterprise, students and teams apply to mentors, and you choose whom you guide, up to the capacity you set. You work with a team over months, not a single call.

Each team has a workspace with goals, meetings, questions and feedback. Sessions are planned and recorded there, so progress is visible to you, the team and, for under-18s, their guardians.

Your most important decision is when a project is ready to pitch. Teams can only pitch to investors after you mark them ready. Be honest: approving too early damages the team's chances and your reputation.

Your public portfolio shows real outcomes: projects you mentored, how many reached investors and the investment they received. It rewards steady, useful mentoring rather than star ratings.
TXT, 8],
            ['Running a good session', <<<'TXT'
Before the session, read the team's latest update and goals. Agree on one or two topics; a session that tries to cover everything achieves nothing.

During the session, ask more than you tell. Useful questions: What did you try since we last met? What did customers say? What is blocking you? What will you do before we meet again?

End every session with clear actions, an owner for each and a date. Record them in the workspace; the team will see them and get reminders.

Keep commitments. If you cannot make a session, reschedule at least a day ahead. Teams notice unreliable mentors, and engagement is tracked on both sides.

Give feedback that is specific, kind and honest. "Your pricing slide is unclear because it mixes monthly and yearly figures" helps; "the pitch is weak" does not.
TXT, 8],
            ['Keeping young people safe', <<<'TXT'
Many learners are under 18. Their parents or guardians have consented to them using the platform, and they trust us to keep them safe.

Rules for every mentor:
• Communicate only through the platform's workspace, sessions and messages. Do not move conversations to private WhatsApp, social media or phone calls.
• Meet only online through the platform, or in public places for approved events. Never meet a learner alone in private.
• Never ask for or share personal photos, home addresses or money.
• Do not offer gifts, jobs or investment to a learner outside the platform's processes.

If a learner tells you about abuse or that they are at risk, stay calm, listen, do not promise to keep it secret, and report it immediately using "Report a concern" or by contacting the safeguarding team. In an emergency, contact the South African Police Service on 10111.

Breaking these rules leads to removal from the platform and, where the law requires, a report to the authorities.
TXT, 10],
            ['Conflicts of interest and confidentiality', <<<'TXT'
You will see ideas, plans and documents that teams have not shared publicly. Keep them confidential. Do not use a team's idea for your own business or share it with others without permission.

Declare any conflict of interest: for example, if you plan to invest in a team you mentor, work for a competitor, or are related to a team member. Declared conflicts are shown to investors on the team's pitch, which protects both you and the team.

You may invest in a team you mentor only through the platform, after declaring it, and you should not be the one who marks that team ready to pitch. Ask staff to assign a second reviewer.

When in doubt, ask the platform team before acting.
TXT, 6],
        ];
    }

    /** @return array{0: string, 1: string, 2: list<array{0: string, 1: list<string>, 2: int, 3: string}>} */
    private function mentorQuiz(): array
    {
        return ['Mentor check', 'Answer five questions. You need 70% to pass and appear in the mentor directory.', [
            ['When can a team pitch to investors?', ['Whenever they want', 'After their mentor marks the project ready', 'After one session', 'When an investor asks'], 1, 'Only mentor-approved projects reach investors.'],
            ['A learner asks to continue on your personal WhatsApp. What do you do?', ['Agree, it is faster', 'Keep communication on the platform', 'Give your home number instead', 'Ignore them'], 1, 'All communication with learners stays on the platform so it is safe and logged.'],
            ['How should every session end?', ['With a motivational quote', 'With clear actions, owners and dates', 'With an invoice', 'With no plan'], 1, 'Agreed actions with owners and dates make progress visible.'],
            ['A learner tells you they are being harmed at home. What do you do?', ['Promise to keep it secret', 'Report it straight away through the platform or to the safeguarding team', 'Tell the other team members', 'Do nothing'], 1, 'Never promise secrecy. Report immediately; in an emergency call SAPS on 10111.'],
            ['You want to invest in a team you mentor. What must you do?', ['Invest privately', 'Declare the conflict and invest only through the platform', 'Keep it secret from investors', 'Mark them ready yourself'], 1, 'Declared conflicts are shown on the pitch, and another reviewer approves readiness.'],
        ]];
    }
}
