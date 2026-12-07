# Sprint 5 specification: Goals, approval and pitches

**Weeks 11–12 · 8 sub-sprints · 4 PRs (one per team).** Review approved 7 Dec 2026 with the recommendations (★) and these decisions:

1. **Payment methods, all configured by administrators in the back office:** PayFast, Peach Payments, Paystack, Ozow (instant EFT) and manual EFT (bank transfer). Each can be switched on or off, set to sandbox or live, and given its credentials, without a developer. Credentials are encrypted and never shown again in full.
2. **VAT:** set in the back office: VAT registered (yes/no), VAT number, rate (15%), and whether prices include VAT. Invoices are titled "Tax invoice" only when VAT registered.
3. **Signing NDAs:** accepted in the app and confirmed with a one-time code sent by WhatsApp or SMS; name, time, IP address and NDA version are recorded.

---

## Team A · Billing (S5-A1 + S5-A2)

### S5-A1 · Billing and subscriptions
- **Plans** managed by administrators: investor membership (monthly, yearly), organisation licences (Starter, Growth), corporate challenge licence, idea buyer, service provider and venture listing package. Name, audience, price, billing interval (month, year or once), features, active.
- **Checkout:** choose a payment method from those switched on; an invoice is created first, then the gateway page opens. Gateway notifications are verified (signature, amount and, for PayFast, a server check) before anything is marked paid. Notifications are idempotent.
- **Recurring subscriptions:** our own billing schedule. PayFast and Paystack save a card token and renew automatically; Peach Payments, Ozow and manual EFT get a renewal invoice with a payment link 7 days before the end of the period.
- **Invoices:** sequential numbers, seller details and VAT from the back office, discount lines, printable page.
- **Coupons:** percentage or fixed amount, plan limits, expiry, maximum uses.
- **Manual EFT:** bank details from the back office, invoice number as reference, optional proof of payment upload; an administrator confirms.
- **Done when:** every paid plan can be bought, renewed and cancelled.
- ★ Only platform fees go through gateways, never investment money.
- ★ Cancel in two clicks; access continues to the end of the paid period.
- ★ Students and mentors are always free.

### S5-A2 · Checkout wiring
- Paying activates the right thing: investor membership, organisation licence (level from the plan), corporate challenge licence; idea buyer, provider and listing plans record the entitlement for later sprints.
- ★ Failed renewals retry 3 times (days 1, 3 and 5) with a WhatsApp reminder each time, then the subscription expires and access stops.
- **Failed payments raise an admin alert.**
- Back office: payment methods, plans, coupons, invoices (confirm EFT, void), failed payments, business and VAT details.

## Team B · Goals, readiness and mentor approval (S5-B1 + S5-B2)

### S5-B1 · Goals and progress tracking
- Traffic-light status for every goal (green on track, amber at risk, red overdue, done).
- **No more than three active goals per team per quarter.**
- Roll-up from team to mentor (all their teams), cohort (S3) and platform (staff).
- ★ Early warning: a projection from the current pace shows whether a goal will be met by its due date; mentors can ask for an AI suggestion of next steps, which they edit before sharing.

### S5-B2 · Readiness, approval and mentor portfolio
- Readiness score with its breakdown and ★ an AI explanation of the gaps, for the founders only.
- **Mentor approval gate:** the team's mentor approves the pitch for due diligence after confirming they have no conflict of interest (or declaring one, which blocks approval). **Without approval a team cannot submit for due diligence.** Approval lapses if the pitch is returned.
- ★ Investors see the mentor's approval note.
- Public mentor portfolio: verified results (teams mentored, pitches approved, ventures listed) shown separately from results the mentor reports themselves.

## Team C · Pitch feed and data room (S5-C1 + S5-C2)

### S5-C1 · Pitch feed and pitch detail
- Investor dashboard, feed of listed ventures, filters (sector, stage, province, deal type, raise size), watchlist.
- Pitch detail: thesis, risk grade, mentor history and approval note, conflict flags.
- **Only approved and checked projects appear** (listed after due diligence).
- ★ Investors declare conflicts before viewing a pitch they are linked to.

### S5-C2 · NDA, data room and AI summary
- NDA accepted with a one-time code (decision 3), stored with its version.
- **Downloads carry the investor's name:** PDFs and images are watermarked on every page with name, email and time; other files are named for the investor. Every download is logged.
- ★ AI data-room summary with questions to ask, generated for the investor who asks, labelled as AI.

## Team D · Pilots and supplier readiness (S5-D1 + S5-D2)

### S5-D1 · Pilots
- Organisations publish pilot briefs (problem, budget, duration, what success looks like, deadline); ventures apply; the organisation selects.
- Milestones with evidence and sign-off; results (outcome, measures, organisation's rating and comment).
- **Pilot results appear on the venture profile** and in the investor pitch detail.
- ★ Challenge winners on the pilot pathway are invited straight into a pilot.

### S5-D2 · Supplier readiness
- Compliance checklist for each venture: CIPC registration, SARS tax compliance PIN, B-BBEE certificate or affidavit (with level), Central Supplier Database (CSD) number, bank confirmation letter, COIDA letter of good standing; documents with expiry dates.
- Reminders 30 and 7 days before a document expires.
- **Supplier-ready badge; it disappears when a required document expires.**
- Supplier search for organisations: sector, province, B-BBEE level, ready only.
