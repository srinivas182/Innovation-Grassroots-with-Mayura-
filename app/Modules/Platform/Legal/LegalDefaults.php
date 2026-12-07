<?php

namespace App\Modules\Platform\Legal;

/**
 * Plain-English starting versions of the platform's legal templates (decision 2).
 * They are a starting point only: each is marked for a lawyer's review until an
 * administrator records one. Placeholders in {{double braces}} are filled per deal.
 */
final class LegalDefaults
{
    /** @var array<string, array{0: string, 1: string}> */
    public const TEMPLATES = [
        'nda' => ['Non-disclosure agreement', 'Protects what founders share in a data room.'],
        'mentorship_agreement' => ['Mentorship agreement', 'Sets out how a mentor and a team work together.'],
        'term_sheet' => ['Term sheet', 'The main terms of an investment, before the full agreements.'],
        'shareholder_agreement' => ['Shareholder agreement', 'How shareholders make decisions and what happens when shares change hands.'],
        'ip_assignment' => ['Intellectual property assignment', 'Moves ideas, code and designs a founder created into the company.'],
        'commitment_letter' => ['Investment commitment letter', 'An investor\'s commitment to invest in a round, signed in the app.'],
    ];

    public const REVIEW_NOTICE = 'Have a lawyer review this before use.';

    /** The placeholders each template can use, for the editor. */
    public const PLACEHOLDERS = [
        '{{date}}' => 'Today\'s date', '{{venture.name}}' => 'Venture name', '{{venture.legal_name}}' => 'Registered company name',
        '{{venture.cipc_number}}' => 'CIPC number', '{{founders}}' => 'Founders\' names', '{{investor.name}}' => 'Investor\'s name',
        '{{investor.email}}' => 'Investor\'s email', '{{amount}}' => 'Amount in rand', '{{mentor.name}}' => 'Mentor\'s name',
        '{{deal.type}}' => 'Deal type', '{{price_per_share}}' => 'Price per share', '{{shares}}' => 'Number of shares',
    ];

    public static function body(string $key): string
    {
        return match ($key) {
            'nda' => <<<'TXT'
NON-DISCLOSURE AGREEMENT

Between {{venture.legal_name}} ("the company"), trading as {{venture.name}}, and {{investor.name}} ("the recipient"), on {{date}}.

1. What is confidential. Everything the company shares in its data room or in meetings that is not already public: plans, numbers, customers, designs and code.
2. What the recipient may do. Use the information only to decide whether to invest, and share it only with advisers who must also keep it confidential.
3. What the recipient may not do. Copy it for any other purpose, contact the company's customers or staff about it, or use it to compete.
4. How long. Three years from today, or until the information becomes public through no fault of the recipient.
5. Returning information. On request, the recipient deletes what they downloaded.
6. Law. South African law applies.
TXT,
            'mentorship_agreement' => <<<'TXT'
MENTORSHIP AGREEMENT

Between {{mentor.name}} ("the mentor") and the founders of {{venture.name}} ({{founders}}), on {{date}}.

1. The mentor gives guidance as a volunteer. The mentor is not an employee, director or shareholder because of this agreement.
2. The team decides. Advice is advice; the founders make their own decisions.
3. Confidentiality. The mentor keeps the team's information confidential and does not use it for their own benefit.
4. Conflicts. The mentor declares any conflict of interest on the platform as soon as it arises.
5. Conduct. Both sides follow the platform's code of conduct. Meetings with anyone under 18 take place on the platform.
6. Ending. Either side may end the mentorship at any time through the platform.
TXT,
            'term_sheet' => <<<'TXT'
TERM SHEET (NOT BINDING, EXCEPT CLAUSES 6 AND 7)

Company: {{venture.legal_name}} (CIPC {{venture.cipc_number}}), trading as {{venture.name}}
Investor: {{investor.name}}
Date: {{date}}

1. Investment: {{amount}} for {{shares}} ordinary shares at {{price_per_share}} per share ({{deal.type}}).
2. Use of funds: as set out in the company's pitch.
3. Information: the company sends investors a short update every month and its annual financial statements.
4. Pre-emptive rights: existing shareholders may take up new shares in proportion to their holding.
5. Founders' shares: founders' shares vest over four years, with one year before the first shares vest.
6. Confidentiality: these terms are confidential.
7. Costs: each side pays its own costs.
8. The investment happens only when the full agreements are signed. South African law applies.
TXT,
            'shareholder_agreement' => <<<'TXT'
SHAREHOLDER AGREEMENT (SUMMARY OF MAIN TERMS)

Company: {{venture.legal_name}} (CIPC {{venture.cipc_number}}), trading as {{venture.name}}. Date: {{date}}.

1. Board: the board runs the company day to day. Shareholders holding most of the shares appoint the directors.
2. Big decisions need shareholders holding at least 75% of the shares: selling the company, issuing new shares, taking on large debt, changing the business.
3. New shares are offered to existing shareholders first, in proportion to their holding.
4. Selling shares: a shareholder who wants to sell offers them to the other shareholders first.
5. Tag-along and drag-along: if shareholders holding most of the shares sell, the others may sell on the same terms, and may be required to.
6. Leaving founders: a founder who leaves within four years sells back unvested shares at the price they paid.
7. Disputes go to mediation first, then arbitration in South Africa.
8. This agreement works together with the company's Memorandum of Incorporation.
TXT,
            'ip_assignment' => <<<'TXT'
INTELLECTUAL PROPERTY ASSIGNMENT

By {{founders}} ("the founders") in favour of {{venture.legal_name}} ("the company"), trading as {{venture.name}}, on {{date}}.

1. The founders transfer to the company all rights in the ideas, designs, code, brands, content and inventions they created for the venture, before and after today.
2. The founders will sign anything further needed to register these rights in the company's name.
3. The founders confirm the work is their own and does not break anyone else's rights.
4. The company may use, change and sell this intellectual property.
5. South African law applies.
TXT,
            'commitment_letter' => <<<'TXT'
INVESTMENT COMMITMENT LETTER

Company: {{venture.legal_name}}, trading as {{venture.name}}
Investor: {{investor.name}} ({{investor.email}})
Date: {{date}}

1. I commit to invest {{amount}} in the company's current round ({{deal.type}}), on the terms in the company's listing and term sheet.
2. I may withdraw this commitment at any time before the round closes.
3. No money is paid through Grassroots Enterprise. I will pay the company directly, or through a licensed escrow partner when that service is available, only once the round closes and the full agreements are signed.
4. I have read the risks shown on the platform: early-stage investments can lose all their value and are hard to sell.
5. This letter is not an offer to the public. South African law applies.
TXT,
            default => '',
        };
    }
}
