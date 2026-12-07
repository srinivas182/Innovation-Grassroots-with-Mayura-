# Sprint 2: Trust and supply

**Weeks 5–6** · Identity checks, mentor vetting and the first content for founders.

Each sub-sprint is one pull request with one full CI run (see the delivery plan). Before a sub-sprint starts, its detailed specification and the market-leader recommendations below are approved.

## Team A · Core Platform & Trust

### S2-A1 · Identity verification and staff review

**Screens:** SH-05 Identity verification (KYC), PT-02 KYC review queue

**Tasks**

- [ ] KYC provider integration: ID, selfie, company documents
- [ ] Staff review queue with approve, reject, request more

**Done when**

- [ ] Verified badge appears after approval
- [ ] Queue shows waiting time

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

### S2-A2 · Consent, privacy and guardian flow

**Screens:** SH-06 Privacy, consent & code of conduct, PG-01 Consent request, PG-02 Verify & consent, PG-03 Guardian view, PG-04 Manage consent

**Tasks**

- [ ] POPIA consent records and per-field privacy
- [ ] Code of conduct acceptance per role
- [ ] Guardian invitation by SMS/WhatsApp, verification, consent, guardian view, withdrawal

**Done when**

- [ ] Under-18 account stays inactive until a guardian consents
- [ ] Withdrawing consent pauses the account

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

### S2-B1 · Mentor application and vetting

**Screens:** ME-01 Mentor application, ME-02 Vetting status, PT-03 Mentor vetting queue

**Tasks**

- [ ] Application with references and background-check consent
- [ ] Vetting steps and staff queue

**Done when**

- [ ] Mentor cannot appear in the directory until every vetting step passes

**Market leaders: Mentor marketplace & reputation**

| Leader | What they do | Where they fall short |
|---|---|---|
| MentorCruise | Vetted mentors, mentors set their own monthly rates, unlimited messaging and calls; platform takes a commission. | Paid, so out of reach for most learners; reputation is star ratings, not real outcomes such as funding raised. |
| MicroMentor | Free volunteer mentors with self, admin-led or automatic matching. | Reviews mention inconsistent engagement; no structured path to investment. |
| ADPList | Free community mentoring sessions. | One-off sessions; no long-term workspace or accountability. |

*Parity (we match):* Searchable mentor directory with filters; Mentor profiles and ratings; Matching (self and suggested).

*Our improvements (fixing their weaknesses):*

- Mentor vetting: references, background checks, onboarding course
- Mentors choose teams within a capacity they set
- Verified outcome portfolio: projects mentored, pitched, funded, investment received, exits
- Engagement tracked on both sides, so drop-off is visible early
- AI match score by sector, stage, province and language

---

### S2-B2 · Mentor onboarding course and profile

**Screens:** ME-03 Mentor onboarding course, ME-04 Profile & capacity

**Tasks**

- [ ] Onboarding course with quiz
- [ ] Public bio, capacity, availability calendar, languages

**Done when**

- [ ] Directory listing goes live only after course completion

**Market leaders: Mentor marketplace & reputation**

| Leader | What they do | Where they fall short |
|---|---|---|
| MentorCruise | Vetted mentors, mentors set their own monthly rates, unlimited messaging and calls; platform takes a commission. | Paid, so out of reach for most learners; reputation is star ratings, not real outcomes such as funding raised. |
| MicroMentor | Free volunteer mentors with self, admin-led or automatic matching. | Reviews mention inconsistent engagement; no structured path to investment. |
| ADPList | Free community mentoring sessions. | One-off sessions; no long-term workspace or accountability. |

*Parity (we match):* Searchable mentor directory with filters; Mentor profiles and ratings; Matching (self and suggested).

*Our improvements (fixing their weaknesses):*

- Mentor vetting: references, background checks, onboarding course
- Mentors choose teams within a capacity they set
- Verified outcome portfolio: projects mentored, pitched, funded, investment received, exits
- Engagement tracked on both sides, so drop-off is visible early
- AI match score by sector, stage, province and language

---

## Team C · Ventures & Investment

### S2-C1 · Pitch builder

**Screens:** FO-04 Pitch builder

**Tasks**

- [ ] Story, problem, solution, market, team, traction
- [ ] Pitch deck upload and short videos
- [ ] Deal type and terms: equity, crowdfunding round, convertible note, revenue share; use of funds

**Done when**

- [ ] Mentorship history and readiness score attach automatically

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

### S2-C2 · Data room manager

**Screens:** FO-06 Data room manager

**Tasks**

- [ ] Folders, required-document checklist, NDA requirement
- [ ] View tracking

**Done when**

- [ ] Founder sees who viewed which document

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

## Team D · Ecosystem & Growth

### S2-D1 · Funding Hub

**Screens:** ST-18 Funding Hub, PT-13 Funding Hub directory

**Tasks**

- [ ] Programme directory with eligibility filters and deadlines
- [ ] Application tracker and checklist
- [ ] Staff maintenance screen

**Done when**

- [ ] Deadline alert sent 7 days before closing

**Market leaders: Funding Hub**

| Leader | What they do | Where they fall short |
|---|---|---|
| Funding directories and newsletters | Lists of grants and programmes. | Go out of date; no eligibility check or application tracking. |

*Parity (we match):* Directory of programmes.

*Our improvements (fixing their weaknesses):*

- Eligibility filters, deadline alerts and application tracker
- Mentor review of applications
- Maintained by the platform team

---

### S2-D2 · Content management basics

**Tasks**

- [ ] Pages, media library and SEO fields for the public site

**Done when**

- [ ] Staff can publish a page without a developer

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
