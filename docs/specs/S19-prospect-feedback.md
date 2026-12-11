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

- [ ] Sign-up shows one "Student / Innovator" option (gives the student and founder roles) with a sub-type: university student (institution, year of study) or community innovator; stored on the profile
- [ ] Founders record prototype evidence on the pitch: readiness level (1 sketch, 2 mock-up, 3 working prototype, 4 tested with users, 5 used by paying customers), people tested with, description, photo or video link
- [ ] Staff verify prototype evidence (Admin → Prototypes); unverified evidence is labelled self-reported
- [ ] Venture passport on the investor pitch page: a dated timeline (team formed, courses completed, mentor started, sessions and hours, prototype levels, pilots, listed, rounds closed) and who backed it (support organisation, mentors)
- [ ] Each deal card in the investor feed carries a one-line passport summary

## S19.2 Mentor Offer card and investment ledger

- [ ] Mentors publish an offer: type (adviser, or builder who invests), what they put in (hours a month, cash range, services: design, R&D, prototype build, legal, marketing), what they ask (nothing, equity on going to market within the cap, or capped revenue share), vesting months, verticals
- [ ] Equity above the cap or vesting below the minimum is refused (admin settings: cap, minimum vesting, revenue-share cap)
- [ ] Track record calculated by the platform: teams supported, reached market (live or pilot completed), funded, total declared investment
- [ ] Investment ledger per team: the mentor logs spending by category with an optional receipt; the team sees it; staff can mark entries receipts-verified; investors see the total on the passport with the team's consent
- [ ] The offer card is shown on the mentor's profile, in the directory and on the request form, and students can compare up to three offers side by side
- [ ] Accepting an equity offer needs a guardian's consent when the student is under 18
- [ ] When the venture goes to market, the agreed equity is recorded as an advisor agreement on the cap table

## S19.3 Organisation mentor community

- [ ] Support organisations invite mentors by email or code; a mentor accepts and the organisation becomes their home organisation
- [ ] Organisation dashboard per mentor: teams against capacity, sessions in the last 30 days, average response time to requests, mentee rating, outcomes (prototypes at level 3 or more, pilots, funded)
- [ ] Alerts for mentors over capacity or with no session in 21 days
- [ ] The ESD report includes mentoring hours and outcomes from the organisation's mentors

## S19.4 Idea Bank 2.0

- [ ] New deal options: royalty (percentage and term) and "find me a team" (co-founder or builder-mentor instead of a buyer)
- [ ] Idea readiness levels (idea, validated with interviews, prototype) with guidance price ranges set in admin settings
- [ ] Success-only commission shown to sellers and recorded on every completed sale or licence; no listing fee
- [ ] Payment for an accepted offer goes through escrow (manual partner) before the idea is transferred
- [ ] A plain protection notice: the registration and NDA prove who had the idea first; they are not a patent
- [ ] Idea Bank opens with live Challenges from organisations
- [ ] Demo data for all of the above in the showcase seeder
