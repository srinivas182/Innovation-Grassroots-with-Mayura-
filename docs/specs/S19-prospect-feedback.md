# Sprint 19: Prospect feedback (Tshepang)

Inputs from the prospect after the walkthrough: students and innovators as one group, one place for investors to see the prototype and who mentored it, a stronger Idea Bank, support organisations running their own mentor communities, and mentors who invest time and money (as in Y Combinator) publishing what they put in and what they ask in return.

## Leaders, their weaknesses and our improvements (★)

| Area | Leaders | Weakness | ★ Ours |
| --- | --- | --- | --- |
| Investor view | OurCrowd, AngelList, Republic, Gust | Show the pitch, not how the venture was built | Venture passport: idea → learning → team → mentor → prototype → pilot → raise on one page, with verified evidence |
| Idea selling | Quirky (failed), invention-promotion firms, Wazoku / InnoCentive | Raw ideas rarely sell; upfront fees to inventors | Challenges first, ideas can attract a team, success-only commission, escrow, readiness levels, honest protection notice |
| Mentor networks | MentorcliQ, Chronus, Techstars | HR tools: sessions, not venture outcomes; no ESD link | Organisation mentor community with load, activity, ratings, outcomes, alerts and an ESD report |
| Mentor investment | Y Combinator (one published deal), Antler, venture studios | Studio terms opaque, students sign without comparing | Mentor Offer card: published terms, platform-calculated track record, investment ledger, fair-terms menu, guardian consent |

## Decisions (approved 11 Dec 2026)

1. One "Student / Innovator" choice at sign-up, then university student (institution, year) or community innovator. Internal roles unchanged (student and founder).
2. Idea Bank: success-only commission on completed sales and licences; no fee for innovators to list. Commission rate in admin settings.
3. Mentor equity: a standard menu with a cap; working cap 10%, only when the venture goes to market, vesting over 24 months; final numbers from the securities lawyer (admin settings).
4. Mentor spending: self-declared, with a "receipts verified" badge when staff have checked them.
5. A mentor has one home organisation and can still be listed publicly as independent.

## S19.1 Student / Innovator and the venture passport

- [x] Sign-up shows one "Student / Innovator" option (gives the student and founder roles) with a sub-type: university student (institution, year of study) or community innovator; stored on the profile
- [x] Founders record prototype evidence on the pitch: readiness level (1 sketch, 2 mock-up, 3 working prototype, 4 tested with users, 5 used by paying customers), people tested with, description, photo or video link
- [x] Staff verify prototype evidence (Admin → Prototypes); unverified evidence is labelled self-reported
- [x] Venture passport on the investor pitch page: a dated timeline (team formed, courses completed, mentor started, sessions and hours, prototype levels, pilots, listed, rounds closed) and who backed it (support organisation, mentors)
- [x] Each deal card in the investor feed carries a one-line passport summary

## S19.2 Mentor Offer card and investment ledger

- [x] Mentors publish an offer: type (adviser, or builder who invests), what they put in (hours a month, cash range, services: design, R&D, prototype build, legal, marketing), what they ask (nothing, equity on going to market within the cap, or capped revenue share), vesting months, verticals
- [x] Equity above the cap or vesting below the minimum is refused (admin settings: cap, minimum vesting, revenue-share cap)
- [x] Track record calculated by the platform: teams supported, reached market (live or pilot completed), funded, total declared investment
- [x] Investment ledger per team: the mentor logs spending by category with an optional receipt; the team sees it; staff can mark entries receipts-verified; investors see the total on the passport with the team's consent
- [x] The offer card is shown on the mentor's profile, in the directory and on the request form, and students can compare up to three offers side by side
- [x] Accepting an equity offer needs a guardian's consent when the student is under 18
- [x] When the venture goes to market, the agreed equity is recorded as an advisor agreement on the cap table

## S19.3 Organisation mentor community

- [x] Support organisations invite mentors by email or code; a mentor accepts and the organisation becomes their home organisation
- [x] Organisation dashboard per mentor: teams against capacity, sessions in the last 30 days, average response time to requests, mentee rating, outcomes (prototypes at level 3 or more, pilots, funded)
- [x] Alerts for mentors over capacity or with no session in 21 days
- [x] The ESD report includes mentoring hours and outcomes from the organisation's mentors

## S19.4 Idea Bank 2.0

- [x] New deal options: royalty (percentage and term) and "find me a team" (co-founder or builder-mentor instead of a buyer)
- [x] Idea readiness levels (idea, validated with interviews, prototype) with guidance price ranges set in admin settings
- [x] Success-only commission shown to sellers and recorded on every completed sale or licence; no listing fee
- [x] Payment for an accepted offer goes through escrow (manual partner) before the idea is transferred
- [x] A plain protection notice: the registration and NDA prove who had the idea first; they are not a patent
- [x] Idea Bank opens with live Challenges from organisations
- [x] Demo data for all of the above in the showcase seeder

## Verification (11 Dec 2026)

Each item was checked against the merged code (#90 to #93, after the Laravel 12.77 security upgrade #94):

- S19.1: the "Student / Innovator" sign-up choice with university or community details (`RegistrationController`, `RegistrationTest`); `PrototypeEvidence` with five levels, founder steps on the pitch builder and Admin → Prototypes verification with an audited note; `VenturePassport` on the investor pitch page and the one-line summary on deal cards (`VenturePassportTest`).
- S19.2: `MentorOffer` with the fair-terms rules from Admin → Mentor investment, the platform-calculated track record, the offer on the profile, directory, comparison and application form, guardian approval for under-18s, the `MentorInvestment` ledger with receipt checks and the team's consent for the passport, and `mentor-offers:convert` proposing advisor agreements on going to market, shown on the cap table page (`MentorOfferTest`).
- S19.3: `OrganisationMentor` invitations and codes, the home organisation, the per-mentor dashboard with alerts, `organisations:mentor-alerts` on Mondays, monthly team ratings and the mentoring rows in the ESD report (`OrganisationMentorsTest`).
- S19.4: royalty and "find me a team" deals, readiness with guidance prices, the success-only commission fixed at signing, escrow with transfer on funds received and the payout recorded, the protection notice and open challenges first (`IdeaBankTest`, `IdeaBankTwoTest`); Sprint 19 demo data in `DemoShowcaseSeeder` (`DemoShowcaseTest`).

For the securities lawyer: the mentor equity cap (working 10%), minimum vesting (24 months) and revenue-share cap (5%); "shares only if the venture goes to market" before the company may exist needs an option-style agreement; idea royalty and escrow wording in the idea agreement.
