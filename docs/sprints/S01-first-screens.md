# Sprint 1: First screens

**Weeks 3–4** · Every team ships its first working screens on the shared foundation.

Each sub-sprint is one pull request with one full CI run (see the delivery plan). Before a sub-sprint starts, its detailed specification and the market-leader recommendations below are approved.

## Team A · Core Platform & Trust

### S1-A1 · Sign-up, OTP and roles

**Screens:** SH-02 Sign up & choose role, SH-03 Verify & log in

**Tasks**

- [ ] Role selection for all nine roles; multi-role accounts
- [ ] Email and mobile OTP; WhatsApp OTP via adapter
- [ ] Two-factor login, required for investors, mentors, organisations and staff

**Done when**

- [ ] A user can hold two roles and switch between them
- [ ] Under-18 date of birth triggers the guardian flow flag

**Market leaders: Sign-up, identity & trust**

| Leader | What they do | Where they fall short |
|---|---|---|
| OurCrowd | Free account, but investing is limited to accredited investors; investor onboarding is straightforward. | Accredited-only gate excludes most South Africans; no learner, mentor or organisation roles. |
| Wefunder / Republic | Simple sign-up; anyone can invest small amounts under US crowdfunding rules. | US-only rules and payment rails; no youth or guardian flows; desktop-first. |
| MicroMentor | Free sign-up for volunteer mentors and business owners. | Trust rests on self-written profiles; there are no verified results to show who delivers. |

*Parity (we match):* One account with role selection; Email/mobile sign-up with OTP and two-factor login; Identity verification before trusted actions.

*Our improvements (fixing their weaknesses):*

- Progressive KYC: verify only when a role needs it, so learners start in minutes
- WhatsApp and SMS one-time codes for low-data users
- Guardian consent for under-18s, built in
- Granular POPIA consent and per-field privacy
- One login, many roles, with a role switcher

---

### S1-A2 · Profile wizard and account settings

**Screens:** SH-04 Profile set-up wizard, SH-09 Account, roles & settings

**Tasks**

- [ ] Role-specific profile steps
- [ ] Role switcher, security, devices, billing placeholder, data download

**Done when**

- [ ] Wizard can be paused and resumed
- [ ] Settings changes are written to the audit log

**Market leaders: Sign-up, identity & trust**

| Leader | What they do | Where they fall short |
|---|---|---|
| OurCrowd | Free account, but investing is limited to accredited investors; investor onboarding is straightforward. | Accredited-only gate excludes most South Africans; no learner, mentor or organisation roles. |
| Wefunder / Republic | Simple sign-up; anyone can invest small amounts under US crowdfunding rules. | US-only rules and payment rails; no youth or guardian flows; desktop-first. |
| MicroMentor | Free sign-up for volunteer mentors and business owners. | Trust rests on self-written profiles; there are no verified results to show who delivers. |

*Parity (we match):* One account with role selection; Email/mobile sign-up with OTP and two-factor login; Identity verification before trusted actions.

*Our improvements (fixing their weaknesses):*

- Progressive KYC: verify only when a role needs it, so learners start in minutes
- WhatsApp and SMS one-time codes for low-data users
- Guardian consent for under-18s, built in
- Granular POPIA consent and per-field privacy
- One login, many roles, with a role switcher

---

## Team B · Learning & Mentorship

### S1-B1 · Learning Academy catalogue and player

**Screens:** ST-01 Learner home, ST-02 Learning Academy catalogue, ST-03 Lesson & quiz player

**Tasks**

- [ ] Course, lesson, quiz models; course builder for staff
- [ ] Lesson player with video, text, quiz feedback; low-data mode
- [ ] Learner home with next-step card

**Done when**

- [ ] Lesson plays on a 3G-simulated connection
- [ ] Quiz results stored per learner

**Market leaders: Learning**

| Leader | What they do | Where they fall short |
|---|---|---|
| Y Combinator Startup School | Free online course (about 7 weeks at 1–2 hours a week) plus a weekly update tool and co-founder matching. | US-centric content; nothing on South African funding, compliance or B-BBEE; no link to a local mentor. |
| Coursera / generic LMS | Large catalogues and certificates. | Not tied to building a real venture; heavy data use; no progression into mentoring or funding. |

*Parity (we match):* Short video lessons, quizzes, certificates; Self-paced tracks.

*Our improvements (fixing their weaknesses):*

- South African tracks: CIPC, SARS, CSD, B-BBEE, grants, pitching
- Lessons and quizzes over WhatsApp, with a low-data mode
- Certificate gates mentor applications, so mentors get prepared applicants
- Partners and mentors can publish courses for their cohorts

---

### S1-B2 · Certificates and SA starter tracks

**Screens:** ST-04 Certificate

**Tasks**

- [ ] Certificate with verification code
- [ ] Foundation track structure with SA topics (content supplied by client)

**Done when**

- [ ] Certificate verifiable by code
- [ ] Foundation track marked as required for mentor applications

**Market leaders: Learning**

| Leader | What they do | Where they fall short |
|---|---|---|
| Y Combinator Startup School | Free online course (about 7 weeks at 1–2 hours a week) plus a weekly update tool and co-founder matching. | US-centric content; nothing on South African funding, compliance or B-BBEE; no link to a local mentor. |
| Coursera / generic LMS | Large catalogues and certificates. | Not tied to building a real venture; heavy data use; no progression into mentoring or funding. |

*Parity (we match):* Short video lessons, quizzes, certificates; Self-paced tracks.

*Our improvements (fixing their weaknesses):*

- South African tracks: CIPC, SARS, CSD, B-BBEE, grants, pitching
- Lessons and quizzes over WhatsApp, with a low-data mode
- Certificate gates mentor applications, so mentors get prepared applicants
- Partners and mentors can publish courses for their cohorts

---

## Team C · Ventures & Investment

### S1-C1 · Venture model and founder registration

**Screens:** FO-01 Founder home, FO-02 Venture registration

**Tasks**

- [ ] Venture, company, directors and shareholders models
- [ ] Founder home with listing status
- [ ] Company document upload

**Done when**

- [ ] Venture can be created by an approved team or a market-ready founder

**Market leaders: Investment marketplace**

| Leader | What they do | Where they fall short |
|---|---|---|
| OurCrowd | Accredited investors choose deals; due-diligence pack includes presentation, deal summary, valuation and its own rationale for investing. | Accredited only; investors carry illiquidity and fees; no pipeline that grows founders before they raise. |
| Wefunder | Invest from $100; funds wait in escrow until the round meets its goal; a lead investor can represent the round. | Founder fees around 7.5–7.9%; very few US crowdfunding issuers have produced exits; US-only. |
| Republic | Accepts a small share of applicants (under 5% by its own count); investor admin fee of 2.5%, capped. | Moving towards accredited-only products; crowdfunding volume well behind Wefunder. |
| Uprise.Africa | South Africa's first equity crowdfunding platform (2017); listing fee refundable on a successful raise. | Now listed by CB Insights as no longer operating, leaving a gap in the South African market. |

*Parity (we match):* Pitch pages with video, terms and progress; Data rooms behind NDA; Interest, commitments, escrow (Phase 2).

*Our improvements (fixing their weaknesses):*

- Pipeline of mentor-approved projects with session history and readiness evidence
- Investment thesis and risk grade written by the platform team on every listing
- Transparent fees shown before commitment
- Conflict-of-interest flags on every pitch
- Customer pilots and supplier-ready badges visible to investors

---

### S1-C2 · Secure document storage

**Tasks**

- [ ] Encrypted file storage service with per-file permissions and watermarking hooks
- [ ] Data room folder model

**Done when**

- [ ] Files only reachable by permitted users

**Market leaders: Due diligence & AI copilot**

| Leader | What they do | Where they fall short |
|---|---|---|
| OurCrowd | In-house team diligences deals and publishes its rationale. | Process is opaque to founders; no feedback loop if rejected. |
| Republic | Screens applicants and publishes offering documents. | Founders get little guidance on how to become eligible. |

*Parity (we match):* Checklist-based review; Approve or reject.

*Our improvements (fixing their weaknesses):*

- Return-to-mentor with specific feedback, so rejected teams know what to fix
- AI first drafts of theses and checklists, edited by people
- Target times per queue with alerts when late
- AI copilot helps founders draft decks, plans and forecasts

---

## Team D · Ecosystem & Growth

### S1-D1 · Public website

**Screens:** SH-01 Public home page

**Tasks**

- [ ] Landing page built from the approved design
- [ ] SEO and answer-engine optimised pages, structured data
- [ ] Low-data version

**Done when**

- [ ] Lighthouse performance and accessibility 90+
- [ ] Page works at 360px width

**Market leaders: Content, insights & growth**

| Leader | What they do | Where they fall short |
|---|---|---|
| Startup funding reports | Annual or quarterly funding reports from research firms. | Lag the market; little data on grassroots ventures. |
| Wefunder | VIP membership with perks and fee discounts. | Rewards spending, not contribution to the ecosystem. |

*Parity (we match):* Stories, reports, referrals.

*Our improvements (fixing their weaknesses):*

- Quarterly SA Startup Funding Report from anonymised platform data
- Founder stories linked to live profiles
- Referral rewards plus an alumni network that turns founders into mentors and angels

---

### S1-D2 · Public impact dashboard (first version)

**Screens:** SH-10 Public impact dashboard

**Tasks**

- [ ] Live totals from platform data (zeros at launch)
- [ ] Filters by province and sector

**Done when**

- [ ] Shows totals only, never personal data

**Market leaders: Content, insights & growth**

| Leader | What they do | Where they fall short |
|---|---|---|
| Startup funding reports | Annual or quarterly funding reports from research firms. | Lag the market; little data on grassroots ventures. |
| Wefunder | VIP membership with perks and fee discounts. | Rewards spending, not contribution to the ecosystem. |

*Parity (we match):* Stories, reports, referrals.

*Our improvements (fixing their weaknesses):*

- Quarterly SA Startup Funding Report from anonymised platform data
- Founder stories linked to live profiles
- Referral rewards plus an alumni network that turns founders into mentors and angels

---
