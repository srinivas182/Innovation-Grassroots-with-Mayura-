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
        // S8-C Idea Bank.
        'idea_nda' => ['Idea Bank non-disclosure agreement', 'Signed by a buyer before they see the full idea.'],
        'idea_agreement' => ['Idea sale or licence agreement', 'Concludes an Idea Bank deal between the innovator and the buyer.'],
        // S14 Syndicates.
        'syndicate_agreement' => ['Syndicate participation agreement', 'A backer\'s agreement to invest through a lead\'s syndicate, held by the nominee partner.'],
        // S22.2 Pilots.
        'pilot_agreement' => ['Pilot agreement', 'Agreed by an organisation and a venture before a pilot\'s milestones are signed off.'],
    ];

    // QA E2E-39 Shown on documents made from a template a lawyer has not yet marked reviewed (Staff › Legal templates).
    public const REVIEW_NOTICE = 'Note: this is the platform\'s standard template; it has not yet been reviewed by the platform\'s lawyer.';

    /** The placeholders each template can use, for the editor. */
    public const PLACEHOLDERS = [
        '{{date}}' => 'Today\'s date', '{{venture.name}}' => 'Venture name', '{{venture.legal_name}}' => 'Registered company name',
        '{{venture.cipc_number}}' => 'CIPC number', '{{founders}}' => 'Founders\' names', '{{investor.name}}' => 'Investor\'s name',
        '{{investor.email}}' => 'Investor\'s email', '{{syndicate.name}}' => 'Syndicate name', '{{lead.name}}' => 'Lead investor', '{{carry}}' => 'Lead\'s carry',
        '{{escrow.partner}}' => 'Escrow partner', '{{nominee.partner}}' => 'Nominee partner', '{{amount}}' => 'Amount in rand', '{{mentor.name}}' => 'Mentor\'s name',
        '{{deal.type}}' => 'Deal type', '{{price_per_share}}' => 'Price per share', '{{shares}}' => 'Number of shares',
        '{{idea.title}}' => 'Idea title', '{{idea.fingerprint}}' => 'Idea fingerprint (SHA-256)', '{{idea.registered}}' => 'When the idea was registered',
        '{{innovator.name}}' => 'Innovator\'s name', '{{buyer.name}}' => 'Buyer\'s name', '{{buyer.organisation}}' => 'Buyer\'s organisation',
        '{{price}}' => 'Agreed price in rand', '{{commission}}' => 'Platform commission in rand', '{{idea.deal}}' => 'Sale or licence',
        '{{organisation.name}}' => 'Organisation running the pilot', '{{pilot.title}}' => 'Pilot title', '{{pilot.problem}}' => 'The problem the pilot tests',
        '{{pilot.success}}' => 'What success looks like', '{{pilot.weeks}}' => 'Duration in weeks', '{{pilot.budget}}' => 'Total budget in rand',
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
            'syndicate_agreement' => <<<'TXT'
SYNDICATE PARTICIPATION AGREEMENT

Syndicate: {{syndicate.name}}, led by {{lead.name}}
Investment: {{venture.legal_name}}, trading as {{venture.name}}
Backer: {{investor.name}} ({{investor.email}})
Date: {{date}}

1. I commit {{amount}} to this syndicate's investment in the company.
2. I pay into escrow with {{escrow.partner}}. The money is released to the company only after Grassroots Enterprise verifies the round, or refunded if the syndicate is cancelled or I withdraw before the round closes.
3. The shares are held for the backers by {{nominee.partner}} as nominee, in one account for this syndicate. My share of the holding is in proportion to what I paid.
4. The lead receives a carry of {{carry}} of the profit on this investment, paid only from gains when the investment is sold. There is no yearly management fee.
5. The lead makes decisions for the syndicate as a shareholder and reports to backers. I can see my share of the holding on Grassroots Enterprise.
6. Early-stage investments can lose all their value and are hard to sell. This is not an offer to the public. South African law applies.
TXT,
            'idea_nda' => <<<'TXT'
IDEA BANK NON-DISCLOSURE AGREEMENT

Between {{innovator.name}} ("the innovator") and {{buyer.name}} of {{buyer.organisation}} ("the buyer"), on {{date}}.

The idea: "{{idea.title}}", registered on Grassroots Enterprise on {{idea.registered}} with fingerprint {{idea.fingerprint}}.

1. What is confidential. The full description of the idea and anything the innovator shares about it that is not already public.
2. What the buyer may do. Use it only to decide whether to buy or license the idea, and share it only with advisers who must also keep it confidential.
3. What the buyer may not do. Use, develop, file for or disclose the idea, or anything based on it, without a signed agreement with the innovator.
4. Proof. The fingerprint and registration time show what the innovator registered and when.
5. How long. Five years from today, or until the idea becomes public through no fault of the buyer.
6. Law. South African law applies.
TXT,
            'pilot_agreement' => <<<'TXT'
PILOT AGREEMENT

Between {{organisation.name}} ("the organisation") and {{venture.name}} ({{venture.legal_name}}, represented by {{innovator.name}}) ("the venture"), on {{date}}.

The pilot: "{{pilot.title}}".

1. Purpose. The venture tests its product or service with the organisation to see whether it solves this problem: {{pilot.problem}}
2. Success. The pilot succeeds if: {{pilot.success}}
3. Duration. About {{pilot.weeks}} weeks from today, following the milestones listed below. The parties can agree new dates in writing.
4. Payment. The organisation pays the venture the amounts listed per milestone (total budget R{{pilot.budget}}), within 30 days of signing off each milestone, directly to the venture. Grassroots Enterprise does not hold or pass on this money.
5. What each party provides. The organisation gives reasonable access to the people, sites and data the pilot needs; the venture provides the product or service, support and the evidence for each milestone.
6. Intellectual property. The venture keeps ownership of its product, ideas and any improvements it makes. The organisation may use the pilot results and reports for its own purposes. Anything else needs a separate written agreement.
7. Confidentiality. Each party keeps the other's confidential information private, during the pilot and for three years after it.
8. Personal information. Each party processes personal information only for the pilot, keeps it safe and follows POPIA.
9. Results. The organisation records the outcome and a rating on Grassroots Enterprise; the result appears on the venture's listing.
10. Liability. Neither party is liable for indirect or consequential loss. Each party's total liability is limited to the total budget, except for breach of confidentiality or wilful misconduct.
11. Ending early. Either party may end the pilot with 14 days' written notice. Milestones already signed off are paid.
12. Law. South African law applies. The parties first try to settle any dispute through discussion, then mediation.

Milestones:
TXT,
            'idea_agreement' => <<<'TXT'
IDEA {{idea.deal}} AGREEMENT

Between {{innovator.name}} ("the innovator") and {{buyer.name}} of {{buyer.organisation}} ("the buyer"), on {{date}}.

The idea: "{{idea.title}}", registered on {{idea.registered}} with fingerprint {{idea.fingerprint}}.

1. The deal. The innovator agrees to the {{idea.deal}} of the idea to the buyer for R{{price}}, on the terms set out below.
2. Payment. The buyer pays the price as set out in the payment terms below. Where no payment terms are set out below, the buyer pays the price to the innovator within 30 days of both signatures.
3. Commission. The buyer pays Grassroots Enterprise a commission of R{{commission}} (10% of the price), together with the price as set out in the payment terms below, or on a separate invoice where none are set out.
4. Warranties. The innovator confirms the idea is their own work and has not been sold or exclusively licensed to anyone else.
5. Confidentiality. The Idea Bank non-disclosure agreement continues to apply until the price is paid.
6. Law. South African law applies.
TXT,
            default => '',
        };
    }
}
