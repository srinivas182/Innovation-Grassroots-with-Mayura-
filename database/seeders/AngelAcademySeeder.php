<?php

namespace Database\Seeders;

use App\Modules\Learning\Enums\CourseTrack;

/**
 * S8-B1 Angel Investor Academy. A draft for review by a qualified financial adviser and the
 * securities lawyer before launch (decision 4); staff can edit every lesson in the course builder.
 * Lessons point to official sources for anything that changes.
 */
class AngelAcademySeeder extends FoundationTrackSeeder
{
    public const SLUG = 'angel-investor-academy';

    public function run(): void
    {
        $this->course(
            ['slug' => self::SLUG, 'title' => 'Angel Investor Academy', 'summary' => 'Six short lessons on investing in early-stage South African ventures: the risks, deal terms, due diligence, the rules and how to help founders. Optional; the certificate shows on your investor profile.', 'track' => CourseTrack::Investor, 'position' => 1],
            $this->lessons(),
            $this->quiz(),
        );
    }

    /** @return list<array{0: string, 1: string, 2: int}> */
    private function lessons(): array
    {
        return [
            ['What angel investing is, and the risks', <<<'TXT'
An angel investor puts their own money into an early-stage company, usually in exchange for shares, long before the company is profitable or well known.

Be clear about the risks before you invest a rand:

- **Most early-stage ventures fail.** Expect some of your investments to be worth nothing. Only invest money you can afford to lose completely.
- **Your money is locked in.** Shares in a private company cannot be sold easily. It can take seven to ten years, or longer, before there is a sale or listing that returns money, and there may never be one.
- **You will be diluted.** When the company raises more money later, new shares are issued and your percentage falls. That is normal if the company's value grows faster.
- **Information is limited.** Young companies have short track records and simple accounts.

Grassroots Enterprise does not give investment advice and does not hold investors' money. Each decision is yours. If you are unsure, speak to an authorised financial adviser.
TXT, 6],
            ['Build a portfolio, not a bet', <<<'TXT'
Because most investments in young companies fail and a few do very well, angels spread their money over many ventures rather than putting it all into one.

A sensible approach:

1. **Decide your total budget** for early-stage investing for the next few years, as a small part of what you can afford to lose.
2. **Spread it** over ten or more ventures over time, in different sectors and stages, rather than all at once.
3. **Keep some back** for follow-on investments in the ventures that do well.
4. **Set goals** on your portfolio page (number of investments, amount, focus sectors) and review them each quarter.

Never borrow to invest in early-stage ventures, and never invest money you will need for living costs, debt or emergencies.
TXT, 5],
            ['Deal types and terms', <<<'TXT'
The pitch page tells you the deal type. The common ones:

- **Equity:** you buy ordinary shares at a price per share. Your percentage is your shares divided by all shares after the round (the "post-money" share count).
- **Convertible note or SAFE-style agreement:** you invest now and receive shares later, usually at the next priced round, often with a discount or a valuation cap. Read when and how it converts, and what happens if no round follows.
- **Revenue share or loan:** you are repaid from revenue or with interest. Ask what happens if the venture cannot pay.

Terms to look for in the shareholders' agreement and the company's Memorandum of Incorporation (MOI) under the Companies Act:

- **Pre-emptive (pro rata) rights:** the right to invest in later rounds to keep your percentage.
- **Information rights:** what reports you receive and how often. On this platform funded ventures send a monthly update by the 10th.
- **Liquidation preference:** who is paid first if the company is sold or closed.
- **Tag-along and drag-along:** whether minority shareholders can join, or be required to join, a sale.
- **Transfer restrictions:** private company shares usually cannot be sold without the other shareholders' agreement.
TXT, 7],
            ['Due diligence', <<<'TXT'
Every venture listed for investors on this platform has passed a mentor's approval and our team's due-diligence checklist. That reduces risk; it does not remove it. Do your own checks too:

- **Team:** do the founders have the skills and commitment? Are they working on it full time? How do they handle setbacks?
- **Problem and market:** who pays, how many of them are there and what do they use today?
- **Traction:** customers, revenue, pilots and repeat orders. Ask for evidence, not projections.
- **Money:** how much they are raising, what it pays for, and how many months it lasts.
- **Legal and compliance:** company registration with CIPC, tax compliance with SARS, who owns the intellectual property, and any disputes.
- **Conflicts:** declare any relationship with the founders. A mentor who invests in a venture declares a conflict and cannot approve its pitch.

Use the data room, ask questions in the investor workspace, and book a meeting before you commit.
TXT, 6],
            ['The rules in South Africa', <<<'TXT'
Some points every South African angel should know (check the official sources, because rules change):

- **The platform does not hold your money.** Until escrow with a licensed partner is in place, no money is paid through Grassroots Enterprise. You sign a commitment in the app; payment happens directly with the company under the signed documents.
- **Tax:** when you sell shares, gains are normally subject to capital gains tax. Losses may be usable against gains. Keep your share certificates, agreements and proof of payment. See SARS (sars.gov.za) or a tax practitioner.
- **Section 12J ended:** the Section 12J venture capital tax incentive closed to new investments on 30 June 2021. Be wary of anyone offering it today.
- **Foreign investors:** non-residents investing in South African companies should follow the exchange control rules of the South African Reserve Bank, usually through their bank.
- **Know your customer:** we verify investors' identity and source of funds, as the Financial Intelligence Centre Act expects of financial institutions.
- **Scams:** no genuine venture guarantees returns. Report anything suspicious to our team and to the FSCA.
TXT, 6],
            ['Being a good angel', <<<'TXT'
The best angels bring more than money:

- **Open doors:** introductions to customers, suppliers, partners and later investors.
- **Answer the asks:** each monthly update ends with the founders' asks. A quick, useful reply is worth a lot.
- **Be patient and consistent:** founders need investors who stay calm when plans slip. If a metric falls more than 25% behind plan you will be alerted; ask how you can help before you ask why.
- **Respect boundaries:** the founders run the company. Agree how and how often you will be in touch.
- **Give back:** experienced angels can become mentors on the platform, and founders who exit are invited to mentor and invest in the next generation.
TXT, 5],
        ];
    }

    /** @return array{0: string, 1: string, 2: list<array{0: string, 1: list<string>, 2: int, 3: string}>} */
    private function quiz(): array
    {
        return ['Angel Investor Academy quiz', 'Score 70% or more (five of the six questions) to receive your certificate.', [
            ['How much should you invest in early-stage ventures?', ['As much as possible, because returns are high', 'Only money you can afford to lose completely', 'Money borrowed at a low interest rate', 'Your emergency savings'], 1,
                'Most early-stage ventures fail, so only invest money you can afford to lose.'],
            ['Why do angels spread their money over many ventures?', ['To get a discount on fees', 'Because a few winners usually make up for the many that fail', 'Because the law requires ten investments', 'To avoid paying tax'], 1,
                'Returns usually come from a few ventures, so a portfolio of ten or more gives a better chance of finding them.'],
            ['What happens to your percentage when a company issues new shares in a later round?', ['It goes up', 'It stays the same', 'It falls (dilution), unless you invest to keep it', 'The shares are cancelled'], 2,
                'New shares dilute existing holders. Pre-emptive rights let you invest to keep your percentage.'],
            ['A convertible note or SAFE-style agreement usually…', ['Pays a fixed salary', 'Turns into shares at a later priced round, often with a discount or cap', 'Is the same as a bank deposit', 'Gives you control of the company'], 1,
                'It converts into shares later; read the conversion terms carefully.'],
            ['Is the Section 12J tax incentive available for new investments today?', ['Yes, for all investors', 'Only for amounts under R1 million', 'No, it closed to new investments on 30 June 2021', 'Only through this platform'], 2,
                'Section 12J closed to new investments on 30 June 2021.'],
            ['A mentor who invests in a venture they mentor must…', ['Keep it private', 'Declare the conflict; they cannot approve that venture\'s pitch', 'Take a board seat', 'Invest at least R100 000'], 1,
                'Conflicts are declared, and a conflicted mentor cannot approve that pitch.'],
        ]];
    }
}
