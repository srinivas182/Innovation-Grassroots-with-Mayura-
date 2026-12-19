# Sprint 23 specification: Sponsors, escrow payouts and B-BBEE

**5 parts, one PR each.** These come from the client's answers on 19 Dec 2026, approved the same day ("Rest looks ok, continue to finish"):

1. **Demographics and B-BBEE are for system reporting only.** We already collect population group, gender, disability and age (S22.1). This sprint adds the B-BBEE categories that come from those answers (black people, black women, black youth, black people with disabilities), with the same rules: totals only and groups under 5 hidden. It also adds optional B-BBEE fields on ventures: level, and black, black-women and youth ownership.
2. **Ambassador payouts:**
   - The sponsor organisation (for example a government department) funds them.
   - A licensed escrow partner carries them out. **TradeSafe** is the recommended partner: it is backed by Standard Bank, is a PASA third-party payment provider and can pay many beneficiaries.
   - The platform never holds the money.
3. **Sponsors sign in.** They see whom they support, with ambassadors' names (ambassadors agree to this when they switch rewards on). They approve each monthly run (a second key, after staff), or switch on auto-approval in their sponsor profile. They pay each run into escrow.
4. **TradeSafe sits under Admin → Integrations,** where an administrator connects it and tests it.

## Market leaders

| Leader | What they do | Where they fall short | What we do (★) |
|---|---|---|---|
| Benevity, Bonterra (corporate giving) | Funders see the programmes they fund, approve grants and get impact reports | Grants to organisations, not micro-payouts to individuals; no escrow | ★ Sponsor sees every ambassador it funds, approves each monthly run and pays into a regulated escrow |
| Tremendous, Tango (reward payouts) | Bulk rewards and gift cards paid from a prefunded balance | The platform holds the float; no sponsor approval step | ★ The money goes from the sponsor to escrow and on to the ambassadors; the platform never holds it |
| Submittable, Fluxx (grant management) | Approval workflows with several reviewers and audit trails | No payment rails in South Africa | ★ Two keys (staff and sponsor), audit log, then a TradeSafe payout |
| TradeSafe, Escrow.com dashboards | Each party sees its own transactions | Outside the programme: the funder can't see the impact | ★ Impact and payment status on one page, plus statements |

## S23.1 TradeSafe in Admin → Integrations

- [x] A new "Escrow and payouts" group on Admin → Integrations. It has a TradeSafe card that edits the TradeSafe investment partner itself, so there is one record and one set of keys:
  - client ID, client secret (masked), the platform's own TradeSafe token, sandbox or live, and an on/off switch.
- [x] When no TradeSafe partner exists yet, "Add TradeSafe" creates one, switched off and in sandbox, with the escrow and payouts roles.
- [x] "Send test" gets an OAuth token and lists tokens through the API. A pass counts towards going live, as it does in Admin → Investment partners. The result is stored in the integration test history.
- [x] The same rules as Investment partners apply:
  - every credential is needed before switching on;
  - live mode needs the partner's checks to be complete;
  - the audit log records which settings changed, never their values.
- [x] New partner role: "Payouts: holds a sponsor's funds and pays ambassadors".

## S23.2 Sponsor organisations and the sponsor portal

- [ ] New organisation types:
  - Government department or agency
  - Foundation or trust (beside Corporate, Municipality, SETA and NGO)
- [ ] Any verified organisation can sponsor. Staff link a sponsor organisation to a chapter's rewards in Admin → Ambassador payouts. The sponsor's administrators see it in their portal and set the rand per point, the monthly cap and whether funding is on.
- [ ] Sponsor profile (organisation settings): auto-approve monthly runs (off by default), a finance contact email for statements, and an optional monthly budget across all chapters, shown against what has been spent.
- [ ] Ambassadors switching rewards on agree that their name and results are shared with the sponsor. Without this they cannot be paid by a linked sponsor. It is withdrawn by switching rewards off.
- [ ] Sponsor portal at `/sponsor` for the administrators and members of sponsor organisations, with two-step sign-in:
  - chapters funded;
  - ambassadors by name, with this month's points, estimate and amounts paid to date;
  - impact (verified sign-ups, courses finished, events attended, and B-BBEE and demographic totals of the people the ambassadors brought in, under 5 hidden);
  - monthly runs and statements (Excel).
- [ ] Never shown to sponsors: ambassadors' contact details, bank details or any individual's demographic answers.

## S23.3 Two-key approval and escrow payouts

- [ ] Each chapter's rewards are paid either **through escrow** (a linked sponsor and an enabled partner with the payouts role) or **direct** (as in S22.4).
- [ ] The run follows this order:
  1. Draft.
  2. Staff check: lines held or kept.
  3. Waiting for sponsor approval, unless auto-approve is on.
  4. Sponsor approves (named person, time; the sponsor can also decline with a reason).
  5. Waiting for the sponsor's payment into escrow: one deposit for the whole run, with a TradeSafe payment link.
  6. Funds received.
  7. Released to ambassadors.
  8. Completed.
- [ ] Escrow runs pay by bank transfer only. Every paid line needs bank details, and lines without them are held before the run goes to the sponsor.
  - Each ambassador gets a TradeSafe token with their bank details, made only when it is needed. Tokens can't change bank details, so a new token is made when the details change.
- [ ] `PayoutEscrow` contract with a fake driver (tests and demo) and a TradeSafe driver:
  - one transaction per run, with the sponsor organisation as buyer and each ambassador as a beneficiary with a fixed amount;
  - release when staff confirm.
  - The party roles and fee settings are editable, to be confirmed in TradeSafe's sandbox.
- [ ] `ambassadors:payout-status` runs every 15 minutes and moves runs that are waiting for funds. The sponsor can also press "Check payment".
- [ ] Notifications go to:
  - sponsor administrators when a run waits for them;
  - staff when the sponsor approves, declines or pays;
  - ambassadors when they are paid.
- [ ] Audit entries are kept for every step.

## S23.4 B-BBEE for reporting

- [ ] The demographics report (staff and organisations) and the sponsor impact report show B-BBEE categories derived from the consented answers:
  - black people (African, Coloured and Indian, as in the B-BBEE Codes);
  - black women;
  - black youth (18–35);
  - black people with disabilities.
  - Totals only, under 5 hidden.
- [ ] Optional B-BBEE fields on the venture profile: level (1–8 or non-compliant), and black, black-women and black-youth ownership in %. They are for reporting only and never shown publicly.
- [ ] Admin → Reports → B-BBEE profile of ventures shows counts by level and ownership band, filtered by organisation and cohort, with an Excel export.

## S23.5 Documents and report

- [ ] Update the outputs catalogue, the BRD and SRS (to v1.2) and the role guides:
  - Admin, Ambassador, Support organisation and Founder;
  - a new Sponsor guide.
- [ ] README line and report.

## Out of scope

- Airtime and data through escrow: TradeSafe pays into bank accounts only. Direct chapters keep airtime and data through the payout provider.
- Sponsor invoices and tax certificates: the escrow partner's statements serve this purpose.
