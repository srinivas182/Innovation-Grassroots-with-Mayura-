# Sprint 2 specification: Trust and supply

**Weeks 5–6 · 8 sub-sprints · 4 PRs (one per team).** Market-leader improvements are marked ★. Also in this sprint, as requested on 7 Dec 2026: default prices that staff can change, and full recommended lesson text in place of the drafts.

---

## Team A · Trust (S2-A1 + S2-A2)

### S2-A1 · Identity verification and staff review (SH-05, PT-02)
- ★ Progressive checks: only mentors, investors, organisation and corporate admins are asked to verify. Learners and founders are never blocked.
- Person: ID document (front) and a selfie. Company (optional): CIPC certificate. Files go to the private documents disk.
- The KYC provider adapter (S0.4) runs first; its result (passed, failed, needs more) is shown to staff, who make the final decision.
- Staff queue: oldest first, **waiting time** on each row, approve / reject / request more information, with a note to the person. Every decision is audited.
- Approval sets `verified_at`; a **Verified** badge shows on the dashboard, profile and staff screens.

### S2-A2 · Consent, privacy and guardian flow (SH-06, PG-01–04)
- ★ Granular POPIA consents, each recorded with version, time, grant and withdrawal: terms, privacy notice, marketing messages, sharing profile with investors, research use of anonymised data.
- ★ Per-field privacy for profile fields: public, members only, or private.
- Code of conduct: accepted per role (version recorded). Mentors must accept before applying (S2-B1).
- Guardian flow for under-18s:
  - PG-01 The learner enters a parent or guardian's name, mobile and relationship; an invitation goes by WhatsApp or SMS with a private link.
  - PG-02 The guardian opens the link, confirms with a one-time code sent to their mobile, reads what the platform does, and consents.
  - PG-03 Guardian view: the child's learning progress and account status (no messages or private content).
  - PG-04 Manage consent: the guardian can withdraw at any time.
- **Done when:** the under-18 account stays inactive until a guardian consents; withdrawing consent pauses it again.

## Team B · Mentors (S2-B1 + S2-B2)

### S2-B1 · Mentor application and vetting (ME-01, ME-02, PT-03)
- Application: motivation, experience, expertise, sectors, two references, background-check consent, code of conduct.
- ★ Vetting steps, each visible to the applicant: identity verified, references checked (2), background check passed, onboarding course completed, code of conduct accepted.
- Staff queue with waiting time; staff tick references and background check, then approve or reject. Approval is only possible when every step has passed.
- **Done when:** a mentor never appears in the directory until every step passes.

### S2-B2 · Mentor onboarding course and profile (ME-03, ME-04)
- Seeded "Mentor onboarding" course with a quiz (mentor track, shown only to mentors).
- ★ Profile: public bio, capacity (how many teams at once), weekly availability, languages, sectors, expertise.
- Directory (`/mentors`) lists only vetted mentors who finished the course, with filters by sector, province and language.
- Learning: Foundation and Bookkeeping lessons get full recommended text (client can edit in the course builder).

## Team C · Pitches and data rooms (S2-C1 + S2-C2)

### S2-C1 · Pitch builder (FO-04)
- Story, problem, solution, market, business model, team, traction.
- Deck upload (PDF) and up to three short videos (links).
- ★ Deal type and terms: equity (amount, % offered, pre-money valuation), crowdfunding round (target, minimum ticket), convertible note (discount, cap, interest, maturity), revenue share (% of revenue, repayment cap). Use of funds must add up to the amount raised. ★ Platform fees are shown before submission.
- **Done when:** mentorship history and the readiness score attach automatically. The readiness score (0–100) is calculated from pitch completeness, company checks and documents; mentorship history attaches from S3 sessions (shown as "no sessions yet" until then).

### S2-C2 · Data room manager (FO-06)
- Add, rename and remove folders (default folders cannot be removed).
- ★ Required-document checklist (CIPC certificate, MOI, SARS tax PIN, financial statements, cap table, shareholders' agreement, B-BBEE affidavit) with progress.
- NDA requirement: when on, anyone other than the founders must accept the NDA before downloading.
- **Done when:** the founder sees who viewed which document and when.

## Team D · Funding Hub, content and prices (S2-D1 + S2-D2)

### S2-D1 · Funding Hub (ST-18, PT-13)
- ★ Programme directory: type, amount range, eligibility (age, province, sector, stage, ownership), deadline or "always open", official link, last-checked date.
- ★ "Eligible for me" filter using the person's age and province.
- Application tracker with each programme's document checklist and status.
- Staff maintenance screen.
- **Done when:** a deadline alert goes by WhatsApp 7 days before closing (daily scheduled job, sent once).
- Seeded with national programmes (NYDA Grant Programme, sefa, NEF, IDC, TIA, SETA discretionary grants), linking to official sites.

### S2-D2 · Content management basics
- Pages with SEO title and description, written in simple formatting (headings, lists, links, images), published or draft.
- Media library for public images.
- Default legal pages: Privacy notice (POPIA), Terms of use, Code of conduct.
- Site settings: default prices (Investors R450/month, Organisations R24 000/year), editable by admins and shown on the landing page.
- **Done when:** staff can publish a page without a developer.

## Out of scope for Sprint 2
Mentor matching and sessions (S3), investor access to pitches and data rooms (S3–S4), live KYC provider (needs client account), payments (S5).
