<?php

namespace Database\Seeders;

use App\Modules\Learning\Enums\CourseTrack;

/**
 * S10.3 Starter electives (decision 5: drafted by us for the client's review). Lessons point to
 * official sites for anything that changes, such as thresholds and fees. Staff can edit every
 * lesson in the course builder.
 */
class StarterCoursesSeeder extends FoundationTrackSeeder
{
    public function run(): void
    {
        $this->course(
            ['slug' => 'register-and-run-legally', 'title' => 'Register and run your business legally', 'summary' => 'Company or sole proprietor, CIPC, SARS, a business bank account, records, and what changes when you employ people.', 'track' => CourseTrack::Elective, 'position' => 11],
            [
                ['Sole proprietor or company?', <<<'TXT'
You can trade in your own name as a **sole proprietor**. It is quick and cheap, but you and the business are the same person in law: business debts are your debts, and investors cannot buy shares in it.

A **private company** ("(Pty) Ltd") is a separate legal person. It can own things, sign contracts and issue shares, and your personal assets are usually protected from its debts. It costs a little more to run because it must file an annual return and keep company records.

If you plan to raise investment, take on partners or sell to big companies, register a private company.
TXT, 5],
                ['Registering with CIPC and SARS', <<<'TXT'
The **Companies and Intellectual Property Commission (CIPC)** registers companies. You can register online through the CIPC eServices or the BizPortal website: reserve a name (or register with your registration number as the name), list the directors, and pay the fee shown on the site. You receive a registration number such as 2021/123456/07.

A new company is registered with **SARS** for income tax as part of the CIPC registration. Register on SARS eFiling so you can submit returns and get a tax compliance status PIN, which customers and funders ask for.

**VAT:** registering becomes compulsory once your taxable sales in 12 months pass the threshold SARS sets; you may register voluntarily before that. Check the current figure on sars.gov.za.

Every year, file the company's **annual return** with CIPC in the month the company was registered, even if it had no income.
TXT, 7],
                ['Money and records', <<<'TXT'
- Open a **business bank account** in the company's name and keep personal money out of it.
- Keep every invoice, receipt, bank statement and contract. SARS generally expects records to be kept for five years.
- Send numbered invoices with your company name, registration number and (if registered) VAT number.
- Pay yourself in a planned way (salary or dividends), not by taking cash from the till.
TXT, 4],
                ['When you employ people', <<<'TXT'
When you take on staff:

- Register with SARS as an **employer** for PAYE (employees' tax) and the Skills Development Levy where it applies.
- Register for **UIF** (Unemployment Insurance Fund) with the Department of Employment and Labour, and with the **Compensation Fund** for injuries at work.
- Give each person a written contract and pay at least the national minimum wage.
- Keep time and pay records.

On Grassroots Enterprise, hires confirmed by both you and the person count as jobs created in your impact figures.
TXT, 5],
            ],
            ['Quiz: running legally', 'Score 70% or more to receive your certificate.', [
                ['Why do investors usually need you to register a private company?', ['It is free', 'A company can issue shares; a sole proprietor cannot', 'Companies pay no tax', 'CIPC requires it for everyone'], 1, 'Investors buy shares, and only a company can issue them.'],
                ['When must a company file its annual return with CIPC?', ['Only when it makes a profit', 'Every year, in the month it was registered', 'Every five years', 'Only when directors change'], 1, 'The annual return is due every year, even with no income.'],
                ['How long does SARS generally expect business records to be kept?', ['One year', 'Five years', 'Until the business closes', 'Records are not needed'], 1, 'Keep records for five years.'],
                ['What do you register for when you employ people?', ['Nothing until you have ten staff', 'PAYE with SARS, UIF and the Compensation Fund', 'Only VAT', 'A new company'], 1, 'Employers register for PAYE, UIF and the Compensation Fund.'],
            ]],
        );

        $this->course(
            ['slug' => 'selling-to-big-companies-and-government', 'title' => 'Selling to big companies and government', 'summary' => 'The Central Supplier Database, tax compliance, B-BBEE status, and a supplier pack buyers trust.', 'track' => CourseTrack::Elective, 'position' => 12],
            [
                ['What buyers check', <<<'TXT'
Before a corporate or a government department buys from you, they check that you are real, registered and compliant. Expect to show:

- Company registration (CIPC documents)
- Tax compliance status (a PIN from SARS eFiling)
- Your B-BBEE status
- A business bank account confirmation letter
- For government: registration on the Central Supplier Database

Keep these in your **supplier pack** on Grassroots Enterprise; we remind you before anything expires, and complete packs earn the supplier-ready badge.
TXT, 5],
                ['The Central Supplier Database (CSD)', <<<'TXT'
National Treasury's **Central Supplier Database** (csd.gov.za) is where government buyers find and check suppliers. Registration is free. You need your company details, directors' ID numbers, tax details and bank account. Once registered you receive a supplier number (MAAA…) to put on quotations to government.

Keep your CSD profile up to date: buyers check it, including your tax status, at the time of the order.
TXT, 4],
                ['B-BBEE status', <<<'TXT'
Large buyers score their suppliers' **B-BBEE** status. Small businesses usually do not need a full verification: an Exempted Micro Enterprise (EME), and many Qualifying Small Enterprises (QSE), can confirm their status with a **sworn affidavit** using the dtic's template, signed in front of a commissioner of oaths. The turnover thresholds are set by the dtic; check the current figures before you sign.

Big companies can also support you through **Enterprise and Supplier Development (ESD)**: grants, loans, mentoring or faster payment terms. That support counts towards their own B-BBEE score, so ask.
TXT, 5],
                ['Quotes, payment and getting paid', <<<'TXT'
- Answer the buyer's specification exactly; price every line.
- State your payment terms. Many big buyers pay 30 days after invoice; ask whether they offer faster terms to small suppliers.
- Get a purchase order before you deliver.
- Invoice promptly and follow up politely on the due date.
TXT, 4],
            ],
            ['Quiz: selling to big buyers', 'Score 70% or more to receive your certificate.', [
                ['Where do government buyers check suppliers?', ['LinkedIn', 'The Central Supplier Database', 'The impact dashboard', 'The CIPC name search'], 1, 'Government buyers use National Treasury\'s Central Supplier Database.'],
                ['How can a small business usually confirm its B-BBEE status?', ['It cannot', 'With a sworn affidavit using the dtic template', 'With a letter from its bank', 'By paying a fee to CIPC'], 1, 'EMEs and many QSEs can use a sworn affidavit.'],
                ['What does ESD support from a big company count towards?', ['Your tax return', 'The company\'s own B-BBEE score', 'Your CIPC annual return', 'Nothing'], 1, 'ESD spend counts towards the buyer\'s B-BBEE scorecard.'],
                ['What should you get before you deliver?', ['A purchase order', 'A tax refund', 'A new bank account', 'Nothing'], 0, 'Get a purchase order first.'],
            ]],
        );

        $this->course(
            ['slug' => 'pitching-to-investors', 'title' => 'Pitching to investors', 'summary' => 'What investors look for, how to tell your story, how much to ask for, and how to prepare your data room.', 'track' => CourseTrack::Elective, 'position' => 13],
            [
                ['What investors look for', <<<'TXT'
Investors back **people** solving a **real problem** in a **big enough market**, with **evidence** that customers want it. They ask: can this team build it, will people pay, how big can it get, and how will I get my money back one day?

Evidence beats promises: paying customers, pilots, repeat orders, letters of intent.
TXT, 4],
                ['Telling your story', <<<'TXT'
A strong pitch fits on about ten slides:

1. The problem, in one real customer's words
2. Your solution, and why now
3. The market: who pays, how many of them
4. Traction: customers, revenue, pilots
5. Business model: how you make money
6. Competition and why you win
7. The team, and why you
8. The money: how much, what it pays for, how long it lasts

Practise until you can tell it in three minutes without slides. Your mentor approves your pitch before investors see it.
TXT, 6],
                ['How much to ask for', <<<'TXT'
Raise enough to reach the next milestone that makes the business clearly more valuable (for example, 100 paying customers or break-even), plus a buffer, usually 12 to 18 months of costs.

Show the **use of funds**: what each rand pays for. Be ready to explain your valuation and what percentage of the company new investors will own after the round.
TXT, 5],
                ['Your data room', <<<'TXT'
Serious investors check before they commit. Prepare a data room with: company documents, the cap table, financial statements or management accounts, key contracts, customer evidence and your forecast. Investors sign an NDA before they open it, and every download is stamped with their name.
TXT, 4],
            ],
            ['Quiz: pitching', 'Score 70% or more to receive your certificate.', [
                ['What convinces investors most?', ['A long business plan', 'Evidence that customers want and pay for it', 'A famous logo', 'A low valuation'], 1, 'Traction and evidence beat promises.'],
                ['How much should you usually raise?', ['As much as possible', 'Enough to reach the next valuable milestone plus a buffer', 'Exactly one month of costs', 'Whatever the investor suggests'], 1, 'Raise for the next milestone, usually 12 to 18 months.'],
                ['What does "use of funds" show?', ['Your personal spending', 'What each rand of the investment pays for', 'Your tax number', 'Your competitors'], 1, 'It shows what the money pays for.'],
                ['What do investors sign before opening the data room?', ['A loan agreement', 'A non-disclosure agreement', 'Nothing', 'A share certificate'], 1, 'Investors sign an NDA first.'],
            ]],
        );
    }
}
