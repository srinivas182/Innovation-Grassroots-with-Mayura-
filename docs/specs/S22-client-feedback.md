# Sprint 22 specification: Client feedback on the roles summary

**6 parts, one PR each.** Feedback from the client on the 12-role executive summary (18 Dec 2026), reviewed and approved the same day ("Proceed", "Agreed"), with two decisions:

1. **Population group:** collected, with gender and disability, as optional special personal information. Separate explicit consent, "Prefer not to say" on every question, individual answers seen only by staff, organisations and reports see totals only (groups under 5 shown as "under 5"). Categories follow the Employment Equity Act: African, Coloured, Indian, White, plus Other and Prefer not to say. Added to the legal pack for the lawyer.
2. **Ambassador payouts:** funded by the chapter's institution or a sponsor, never by the platform and never held by it. Each chapter sets a rand value per point and a monthly cap per ambassador; staff approve each monthly run; ambassadors are paid in airtime or data by default, EFT on request, through a payout provider (fake driver until one is chosen). Chapters without a sponsor keep points and badges only.

## Market leaders

| Leader | What they do | Where they fall short | What we do (★) |
|---|---|---|---|
| GALI (Global Accelerator Learning Initiative) | Standard entrepreneur survey with gender and founder demographics for accelerator impact research | A survey, not part of the programme's daily system | ★ Demographics asked once, with consent, and reported live by cohort and organisation |
| AcceleratorApp, F6S | Custom application forms that can ask anything, including demographics | No consent model for special information; organisations see individual answers | ★ POPIA special-information consent, totals only, small groups suppressed |
| Startup in Residence (STIR), Citymart | Government innovation programmes with a standard pilot agreement template | Agreement handled outside the platform as a PDF | ★ Pilot agreement filled from the brief, signed in the app by both sides, tied to milestones and the completion certificate |
| Escrow.com partner programme, Stripe Connect onboarding | Partners onboard through an application, checks and a dashboard of their transactions | One provider's own process; no regulator check for South Africa | ★ Partner application with licence on the regulator's register, two-person approval, sandbox test, then a read-only partner portal |
| Student ambassador programmes (brands, universities) | Points or commission for sign-ups, paid as vouchers or cash | Easy to game; paid by the brand without verification | ★ Only verified actions earn, sponsor-funded pools with caps, staff-approved monthly runs, airtime first |
| Credly (open badges) | Verifiable digital certificates with a public link | A separate platform with its own fees | ★ Every process output that proves an achievement gets a certificate with a public verification code |

## S22.1 Organisation types and demographics

- [x] New support organisation types: maker space, living lab, accelerator, science or technology park, tech-transfer office (incubator stays). Maker spaces and living labs can do assisted sign-ups like community hubs.
- [x] Settings → About you (optional): gender (woman, man, non-binary, another identity, prefer not to say), disability (no, yes, prefer not to say; types if yes: sight, hearing, physical or mobility, learning or cognitive, psychosocial, other), population group (decision 1).
- [x] Saving needs a separate consent tick that says why it is asked; withdrawing consent deletes the answers. Audit entries record that the answers changed, never the answers.
- [x] A prompt on the profile wizard's last step and on the mentor application links to the page.
- [x] Admin → Reports → Demographics: innovators (student and founder roles) and mentors by age band (under 18, 18–24, 25–35, 36–49, 50+), gender, disability, population group and province; filters by role group, organisation and cohort, and the date people joined; counts under 5 shown as "under 5"; Excel export.
- [x] Organisation administrators see the same totals for their own participants and mentors only.

## S22.2 Pilot agreement

- [x] A "Pilot agreement" legal template (plain English, marked for lawyer review) with scope, duration, budget and payment per milestone, success measures, IP ownership (default: the venture keeps its IP; the organisation gets a licence to use the pilot results), confidentiality, data protection, liability and termination.
- [x] When an organisation selects a venture for a pilot, the agreement is generated from the brief and the milestones; the organisation and a founder each sign with a one-time code.
- [x] Milestones can be signed off only once the agreement is signed by both; the signed PDF opens from the pilot page for both parties and is listed under Signed agreements in the venture's data room.

## S22.3 Escrow and licensed partner onboarding

- [x] Public page "Become a partner" with an application: company, registration number, regulator and licence number, partner roles offered (escrow, intermediary, nominee or SPV, custody, investor FICA), fees, integration type (API or manual), contacts.
- [x] Staff onboarding checklist per application: licence checked on the regulator's register, FICA/KYC on the company, contract signed (upload, expiry date), sandbox or test transaction, data-protection terms; each item recorded with who and when.
- [x] Go-live needs a second staff member's approval after every item passes; approval creates the partner in Admin → Investment partners, so the existing production checks are met.
- [x] Partner portal for the partner's named users (two-step login): read-only lists of the payments they hold, releases and refunds due, and reconciliation flags; manual partners confirm received payments, releases and refunds there instead of by email, and staff still verify.
- [x] Contract expiry reminders 30 and 7 days before; an expired contract stops new payments to that partner.

## S22.4 Ambassador rewards and payouts

- [x] Chapter rewards settings (chapter admin or staff): sponsor name, rand per point, monthly cap per ambassador, payout method default (airtime, data, EFT), on or off.
- [x] Monthly payout run (1st of the month for the month before): points from verified actions only, times the rate, capped; staff approve or hold each line; flagged referrals never count.
- [x] Payout driver contract with a fake driver; airtime and data to the verified mobile number; EFT lines need bank details the ambassador entered, paid by the sponsor outside the platform and marked paid by staff.
- [x] Ambassadors see points, rand earned this month, the cap and a payout statement per month; sponsors get a monthly statement.

## S22.5 New certificates and the Reports centre

- [ ] Certificates with public verification codes, like course certificates: mentor accreditation (vetting passed), pilot completion (all milestones signed off), challenge winner and shortlist, programme or cohort completion (marked by the organisation).
- [ ] Admin → Reports: one page listing every management report with its owner, filters (period, province, organisation, cohort) and Excel or PDF export, linking to the existing reports (analytics, impact, ESD, funding report, escrow, pilot cohort, UAT) and the new demographics report.

## S22.6 Outputs and reports catalogue

- [ ] `docs/outputs-and-reports.md`: every process with its outputs, certificates and documents, who gets them, and where they are found; plus the management reports list.
- [ ] The same as a PDF for the client; BRD, SRS and the role guides updated.

## Out of scope

Choosing the payout provider and the KYC check on partners' directors (client decisions); a partner API beyond TradeSafe.
