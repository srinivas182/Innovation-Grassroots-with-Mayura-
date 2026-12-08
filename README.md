# Grassroots Enterprise

South Africa's innovation and investment ecosystem: learners are mentored into founders, ideas find partners, and mentor-approved projects meet investors, with verified results for everyone.

Built by Mayura Consultancy Services.

## Stack

Laravel (latest stable) with React (Inertia, TypeScript), MySQL or PostgreSQL, Redis queues and cache, S3-compatible storage. Modular monolith with one domain module per area.

## Plan

- [Delivery plan](docs/delivery-plan.md): 12 sprints, 4 teams, 78 sub-sprints
- [Market leaders](docs/market-leaders.md): what leaders do, their weaknesses, our improvements
- [Sprints](docs/sprints/): tasks, done-when checks and leader analysis for every sub-sprint

## Getting started

Requires PHP 8.3+, Composer 2 and Node 22.

```bash
composer install
composer setup     # .env, app key, SQLite database, migrations, front-end build
composer dev       # app server, queue worker, logs and Vite together
```

Checks: `composer check` (style, static analysis, tests), `npm run lint:check`, `npm run types`.

See [CONTRIBUTING.md](CONTRIBUTING.md) for the sub-sprint workflow.

## Status

- **Sprint 0 (foundation) complete:** skeleton and CI, seven domain modules, roles, feature flags, audit log, design system, integration adapters. Spec: [docs/specs/S00-foundation.md](docs/specs/S00-foundation.md). Integrations: [docs/integrations.md](docs/integrations.md).
- **Sprint 1 (first screens) complete:** sign-up with WhatsApp/SMS codes and two-step login, profile wizard and account settings; Learning Academy with South African Foundation track, quizzes, low-data mode and verifiable certificates; venture registration with private document storage; public website with SEO/answer-engine metadata and the public impact dashboard. Spec: [docs/specs/S01-first-screens.md](docs/specs/S01-first-screens.md).

- **Sprint 2 (trust and supply) complete:** identity checks with a staff review queue and Verified badge; POPIA consents, per-field privacy, code of conduct and the guardian consent flow for under-18s; mentor application, vetting, onboarding course, profiles and directory; pitch builder with deal terms, readiness score and fees; data room manager with checklist, NDA and view tracking; Funding Hub with eligibility filters, tracker and 7-day WhatsApp deadline alerts; pages, media library, legal pages and admin-editable prices. Spec: [docs/specs/S02-trust-and-supply.md](docs/specs/S02-trust-and-supply.md).
- **Sprint 3 (matching and onboarding) complete:** notifications centre with per-category channels, quiet hours and daily digest; safe messaging with under-18 protections, contact-sharing warnings and a safeguarding queue; teams with invite codes, mentor match scores, applications with 7-day replies, waitlists and mentor decisions; investor onboarding with risk quiz, suggested limit, live match count and membership plans; partner organisations with staff verification, branded pages, licence levels, programmes, cohorts, CSV and WhatsApp invitations, mentor assignment, team and cohort goals and impact CSV export. Spec: [docs/specs/S03-matching-and-onboarding.md](docs/specs/S03-matching-and-onboarding.md).

- **Sprint 4 (workspaces and checks) complete:** one staff case queue for safeguarding, disputes and POPIA requests (safeguarding first, target times, escalation); conflict-of-interest declarations; user and role administration with two-administrator approval for admins; the team workspace with booking from mentor availability, Jitsi or the mentor's own link, WhatsApp reminders, session logs with AI summaries, carried-forward actions, questions, files, feedback and weekly updates; due diligence with a 17-item checklist, risk grade, AI thesis drafts and a conflict gate, so investors only see checked ventures; the founders' AI copilot and review status; corporate and municipal challenges with fingerprinted entries, NDA, blind weighted judging and winner pathways. Spec: [docs/specs/S04-workspaces-and-checks.md](docs/specs/S04-workspaces-and-checks.md).
- **Sprint 5 (goals, approval and pitches) complete:** billing for every paid plan with PayFast, Peach Payments, Paystack, Ozow and manual EFT, all configured in the back office (encrypted credentials, VAT, coupons, sequential invoices, renewals with three retries); goal traffic lights, a three-per-quarter limit, early warnings and roll-ups for mentors, cohorts and staff; the mentor approval gate before due diligence and a public mentor portfolio; the investor dashboard and pitch feed with filters, watchlist and link declarations; NDAs signed with a WhatsApp or SMS code; data-room downloads stamped with the investor's name, email and time; AI data-room summaries for investors; pilots from brief to signed-off results on the venture listing; the supplier pack with expiry reminders, the supplier-ready badge and supplier search. Spec: [docs/specs/S05-goals-approval-and-pitches.md](docs/specs/S05-goals-approval-and-pitches.md).
- **Sprint 6 (deals and talent) complete:** a WhatsApp learning bot on Meta's Cloud API (lessons and quizzes on WhatsApp, Monday check-ins, opportunity alerts) behind one guard for every WhatsApp and SMS message (opt-outs by STOP, email unsubscribe links, approved templates with SMS fallback, a delivery log); co-founder matching with consented introductions; paid jobs, internships and learnerships where hires confirmed by both sides count as jobs created; the investor workspace with questions, meetings, notes and a decision log; commitments behind a legal sign-off switch with letters signed by code; a versioned legal template library; the listing package; round close with a new cap table and staff verification feeding portfolios and impact figures; a service-provider marketplace with checked credentials, two-tap quotes and verified reviews; events and demo days with waiting lists, reminders and recordings on pitch pages. Spec: [docs/specs/S06-deals-and-talent.md](docs/specs/S06-deals-and-talent.md).
- **Sprint 7 (portfolios and operations) complete:** the staff operations dashboard with one "needs attention" list across every queue (safeguarding first), content reports and moderation, module switches, a searchable audit log that cannot be changed, and POPIA access, correction and deletion requests with 30-day deadlines and the on-time rate; campus chapters with ambassador links, a points-and-badges leaderboard and an aggregate participation report; hub-assisted sign-up where the person sets their own password from a 72-hour link; optional advisor agreements whose advisory shares become declared conflicts; monthly updates due by the 10th with streaks and late alerts, plan against actual with alerts at 25% behind, the investor page per investment, cap tables, investor goals, stake privacy and staff-checked exits with alumni invitations; founder stories, podcasts and articles linked to public pages for live ventures; and the quarterly SA Startup Funding Report with no group under five ventures, a free summary and a premium edition sold after 30 checked rounds. Spec: [docs/specs/S07-portfolios-and-operations.md](docs/specs/S07-portfolios-and-operations.md).
- **Sprint 8 (ideas and growth) complete:** platform goals by year, quarter, province and sector with live progress and a choice of which appear on the public dashboard, which now updates the moment a result is checked; funnel, weekly engagement and revenue analytics exported to Excel; the optional Angel Investor Academy with its certificate on investor profiles; accessibility checks on every mentoring screen in CI; the Idea Bank with time-stamped fingerprints, NDA-gated unlocks (five a month), offers, negotiation and signed sale or licence agreements with the 10% buyer commission shown before anyone signs; referral links for everyone with fraud checks, points, badges and a free-month reward after five verified referrals; alumni badges; and corporate ESD and B-BBEE reports exported to Excel. Spec: [docs/specs/S08-ideas-and-growth.md](docs/specs/S08-ideas-and-growth.md).
- **Sprint 9 (investor growth and integration) complete:** end-to-end journeys for every role on a desktop and a phone screen, run in CI against seeded demo data; an AI briefing on the mentor, investor, organisation and staff dashboards; every AI instruction in one register that staff review and version, with every AI output labelled and editable before it is used; investment clubs with pledges, proposals and majority votes (no pooled money, syndicates kept off until Phase 2); and the diaspora track with non-resident onboarding, exchange-control guidance, a staff-chosen showcase and amounts in the investor's currency beside the rand. Spec: [docs/specs/S09-investor-growth-and-integration.md](docs/specs/S09-investor-growth-and-integration.md).
- **Sprint 10 (hardening) complete:** dependency audits, code style and static analysis on every PR; a nonce-based Content Security Policy, no framing, HSTS, per-route rate limits and uploads typed by their content; accessibility checks (WCAG 2.1 AA) on every page of the journeys on desktop and phone; a simulated 4G check (under 2 seconds, under 500 KB) and a load script for staging; one-time codes masked in delivery logs; automatic removal of personal data after its retention period; three starter electives; and one legal and compliance pack for the lawyer. Spec: [docs/specs/S10-hardening.md](docs/specs/S10-hardening.md). Security register: [docs/security/README.md](docs/security/README.md). Legal pack: [docs/compliance/legal-pack.md](docs/compliance/legal-pack.md). Performance: [docs/performance.md](docs/performance.md).

Scheduled jobs: run `php artisan schedule:work` locally (or a cron calling `schedule:run` every minute in production). Times are South African:
- Exchange rates (06:40), POPIA deadline alerts (07:45), Funding Hub deadline alerts (08:00), late due-diligence alerts (08:15), monthly update reminders and late alerts (08:15), supplier document expiry reminders (08:30), goal "at risk" nudges (09:00), WhatsApp opportunity alerts (10:00) and Monday check-ins (10:00)
- Personal-data retention clean-up (03:15), held notifications (06:00), the daily digest (07:00), subscription renewals and retries (07:30), lapsing unanswered mentor applications (05:30)
- Session reminders (every five minutes), event reminders (every ten minutes), case escalation and club vote closing (hourly)

End-to-end journeys: `npm run build && npm run e2e` (Playwright; it seeds a throwaway SQLite database with `DemoSeeder` and starts its own server). Set `PLAYWRIGHT_CHROME_PATH` to use an installed Chrome instead of `npx playwright install chromium`.

AI drafts use the fake driver until `INTEGRATION_AI_DRIVER=anthropic` and `ANTHROPIC_API_KEY` are set; video rooms use Jitsi unless a mentor saves their own link.

WhatsApp: set `INTEGRATION_WHATSAPP_DRIVER=meta` and the `WHATSAPP_*` settings, point Meta's webhook at `/webhooks/whatsapp`, then create each template in Admin → Messaging in Meta's WhatsApp Manager and record its approval. Commitments stay off until an administrator records the securities lawyer's sign-off in Admin → Deals. Syndicates stay off (`SYNDICATES_ENABLED=false`) until Phase 2; clubs never move money.

Payments: switch each method on and enter its credentials in Admin → Billing → Payment methods, starting in sandbox mode. Test every gateway once with real sandbox credentials before going live. Install `qpdf` on the server so data-room PDFs saved in the newer PDF 1.5 format can be watermarked too (`WATERMARK_QPDF` sets its path).

After each deploy: run `php artisan security:check` (fails on unsafe production settings) and `php artisan content:status` (fails if starter content is missing and lists every draft still awaiting a lawyer, Meta or staff review).

Seeded demo content: `php artisan db:seed` adds roles, the Foundation, Bookkeeping, Mentor onboarding and Angel Investor Academy courses, three starter electives (running legally, selling to big buyers, pitching) (recommended text, editable in the course builder), default legal pages (have them reviewed before launch) and the starting Funding Hub programmes.
