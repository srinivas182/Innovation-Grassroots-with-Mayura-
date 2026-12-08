# Grassroots Enterprise: delivery plan

**12 two-week sprints (S0–S11), about 24 weeks, 4 delivery teams, 78 sub-sprints, all 32 modules and 143 screens.**

## Teams

| Team | Owns | People |
|---|---|---|
| A · Core Platform & Trust | Identity, KYC, consent and safeguarding, notifications and WhatsApp, billing, governance, admin, impact and analytics. | Tech lead, 2 backend, 1 frontend, shared QA |
| B · Learning & Mentorship | Learning Academy, mentor vetting and marketplace, team workspace, goals, readiness and approval, mentor portfolios, talent, campus chapters and hubs. | 2 backend, 2 frontend, shared QA |
| C · Ventures & Investment | Founder listings, pitch builder, AI copilot, data rooms, due diligence, investor portal and workspace, deal documents, portfolio, Idea Bank, clubs and diaspora. | Tech lead, 2 backend, 2 frontend, shared QA |
| D · Ecosystem & Growth | Public website, partner organisations and cohorts, corporate challenges and pilots, supplier readiness, Funding Hub, service providers, events, content, funding report, referrals and alumni. | 2 backend, 2 frontend, shared QA |

Shared across all teams: product owner/scrum master, solution architect, 2 UI/UX designers, 2 QA engineers, 1 DevOps engineer.

## Timeline

| Sprint | Weeks | Focus | Milestone |
|---|---|---|---|
| [S0](sprints/S00-foundation.md) | Weeks 1–2 | Foundation: Set up everything the build needs so four teams can work in parallel from Sprint 1. |  |
| [S1](sprints/S01-first-screens.md) | Weeks 3–4 | First screens: Every team ships its first working screens on the shared foundation. |  |
| [S2](sprints/S02-trust-and-supply.md) | Weeks 5–6 | Trust and supply: Identity checks, mentor vetting and the first content for founders. |  |
| [S3](sprints/S03-matching-and-onboarding.md) | Weeks 7–8 | Matching and onboarding: Teams apply to mentors; investors and organisations come on board. |  |
| [S4](sprints/S04-workspaces-and-checks.md) | Weeks 9–10 | Workspaces and checks: The mentorship workspace goes live; projects can be checked. |  |
| [S5](sprints/S05-goals-approval-and-pitches.md) | Weeks 11–12 | Goals, approval and pitches: Goals at every level and mentor approval complete the mentoring loop; investors see pitches. | M1: core mentoring loop works end to end |
| [S6](sprints/S06-deals-and-talent.md) | Weeks 13–14 | Deals and talent: Investors engage and commit; teams find co-founders and jobs; services and events open. |  |
| [S7](sprints/S07-portfolios-and-operations.md) | Weeks 15–16 | Portfolios and operations: Post-investment tracking and the operator's back office. | M2: full investment flow works end to end |
| [S8](sprints/S08-ideas-and-growth.md) | Weeks 17–18 | Ideas and growth: The Idea Bank, referrals and full impact reporting. |  |
| [S9](sprints/S09-investor-growth-and-integration.md) | Weeks 19–20 | Investor growth and integration: Investment clubs, diaspora investors and end-to-end checks across modules. | M3: all 32 modules complete |
| [S10](sprints/S10-hardening.md) | Weeks 21–22 | Hardening: Make the platform secure, fast and reliable. |  |
| [S11](sprints/S11-launch.md) | Weeks 23–24 | Launch: Test with real users and go live. | M4: v1.0 live |

## How every sub-sprint runs

1. Detailed specification for the sub-sprint, including anything the high-level plan missed.
2. Market-leader check: what each leader does, where it falls short, parity plus improvements. Approved before building.
3. Build on a branch; check style, static analysis and affected tests locally before pushing.
4. Draft PR runs only the quick lint and static check; the full test suite runs once when the PR is marked ready.
5. Merge when CI is green; post the merge, status and the next sub-sprint with recommendations.
6. Before a sprint is called complete, every specification item and agreed improvement is checked against code and tests.

CI rules: superseded runs cancelled automatically; docs-only and unaffected parts skipped; each parallel test part limited to 12 minutes; a typical run about 7 minutes.

## Making the ecosystem easy for everyone

- **Phone first:** Design every screen for a 360px phone first; desktop is the larger layout, not the other way round.
- **Three taps to the next step:** Every dashboard opens with one clear next-step card; the main action is never more than three taps away.
- **WhatsApp where users already are:** Reminders, check-ins, lessons and alerts on WhatsApp, with the web app for deeper work.
- **Low data, low friction:** Compressed media, autosave on every form, resume where you left off, short forms split into steps.
- **Plain language:** No jargon on screens; terms like due diligence or cap table have a one-line explanation on tap.
- **Progress always visible:** Readiness score, goal status and checklists show people how far they are and what is next.
- **Trust signals everywhere:** Verified badges, verified results, conflict flags and clear fees build trust between strangers.
- **AI that assists, people who decide:** AI drafts and summarises; a person always reviews before anything is shared or decided.
- **Calm notifications:** A daily digest by default; only urgent items interrupt; users choose channels.
- **Accessible to all:** 4.5:1 contrast, 44px touch targets, keyboard and screen-reader support; more languages after launch.

## Phase 2 (after v1.0)

Live investment transactions through a licensed financial-services partner and escrow, success fees, syndicates, pooled club investing, staged release of funds by milestone, native mobile apps.

**Client decision 8 Dec 2026:** the live launch happens once, after Phase 2. Proposed plan (to be approved sprint by sprint):

| Sprint | Weeks | Scope |
|---|---|---|
| S12 | 25–26 | Licensed partner and escrow integration; FICA investor checks through the partner |
| S13 | 27–28 | Live investing: commitments paid into escrow, success fees, investor statements and tax certificates |
| S14 | 29–30 | Syndicates and pooled club investing through the partner's nominee or SPV structure |
| S15 | 31–32 | Staged release of funds by milestone, with mentor and staff approval |
| S16 | 33–34 | Native mobile apps (iOS and Android), first release |
| S17 | 35–36 | Mobile apps complete, push notifications, store submission |
| S18 | 37–38 | Launch: acceptance testing, pilot cohort and go-live of v1.0 and Phase 2 together (uses the Sprint 11 tools) |

Hosting: VPS or DigitalOcean (client). DigitalOcean has no South African region; see the Sprint 11 spec.
