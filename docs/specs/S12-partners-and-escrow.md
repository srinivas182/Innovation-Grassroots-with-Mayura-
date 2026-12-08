# Sprint 12 specification: Licensed partners and escrow

**Weeks 25–26 · 3 PRs (#54, #55, #56) · complete.** Phase 2 starts. Review approved 8 Dec 2026 ("yes") with these decisions:

1. **Partners live in admin settings.** We suggest five; the client adopts whichever it signs with, and can switch later without code changes.
2. **Securities lawyer:** one end-to-end review of v1.0 and Phase 2 together, before launch. Commitments stay behind the existing legal sign-off switch until then.
3. **Hosting:** a South African VPS first (data stays in the country).
4. **Money is never held by the platform.** Investors pay the escrow partner directly; the platform records what the partner reports.

Suggested partners (seeded, all switched off):

| Partner | Roles | Connection |
|---|---|---|
| TradeSafe (escrow, PASA third-party payment provider, Standard Bank backed) | Escrow | API (GraphQL, OAuth client credentials) |
| Uprise.Africa (FSCA-regulated equity crowdfunding) | Licensed intermediary | Manual |
| GoGetta, administered by Grovest (FSCA-regulated) | Licensed intermediary, nominee or SPV | Manual |
| EasyEquities (First World Trader, FSP) | Custody, investor FICA | Manual |
| Escrow.com (international escrow) | Escrow for investors abroad | Manual |

"Manual" means staff record each step from the partner's own portal, with an audit trail, until an API connection is built.


## Market leaders (added in Sprint 15)

| Leader | What they do | Where they fall short |
|---|---|---|
| Crowdcube, Seedrs (UK, FCA) | Appropriateness questionnaire before anyone invests; regulated platform | Fees and UK-only; FCA-style checks are not South African practice |
| EU crowdfunding rules (ECSP) | Assess non-sophisticated investors; simulate loss of 10% of net worth; warn above the higher of €1 000 or 5% of net worth | Heavy for a small platform; still cannot block investors |
| Uprise.Africa, GoGetta | South African, FSCA-regulated equity crowdfunding | No mentoring, idea or venture-building journey before the raise |
| AngelList | Escrow and e-signatures for every deal, identity checks for backers | US investors and dollars only |

*Gap found and added in S15.4:* an appropriateness check and a loss-capacity warning before investing.

---

### S12.1 · Partner settings
- [x] ★ Admin → Investment partners: each partner's roles, on/off, sandbox or live, encrypted credentials (masked), fees, licence number and regulator, contact, payment instructions for manual partners
- [x] One active partner per role (escrow, intermediary, nominee or SPV, custody, investor FICA), chosen from enabled partners that offer the role; every change audit-logged
- [x] The five suggested partners seeded, switched off; staff can add another partner as manual
- [x] TradeSafe connection test from the settings page (OAuth token in sandbox or live)
- **Done when:** an administrator can switch on a partner, assign it a role and test its connection

### S12.2 · Escrow
- [x] ★ When escrow has an active partner, a countersigned commitment becomes an escrow payment; the investor pays the partner (TradeSafe hosted checkout, or the manual partner's instructions with our reference)
- [x] Payment status from the partner: TradeSafe callbacks are confirmed by asking the API for the transaction, never trusted on their own; manual partners are confirmed by staff
- [x] Only commitments whose money is in escrow count when the founders close the round (while escrow is active)
- [x] ★ Funds are released to the venture only after staff verify the round; refunds when a commitment is withdrawn after payment or a round is queried and abandoned, recorded by staff from the partner's portal
- [x] Admin → Escrow: every payment by status, with actions for manual partners and an Excel export; investors and founders see the status on their pages
- **Done when:** a commitment can go from countersigned to paid, released or refunded through the active escrow partner

### S12.3 · Investor FICA
- [x] ★ Investors complete FICA once before paying into escrow: source of funds, proof of address, confirmation of identity check
- [x] The active FICA partner's result is recorded (verified, more information needed, failed) with its reference; re-check every 12 months
- [x] Commitments need a current FICA verification while escrow is active; staff queue with target time of 2 working days
- **Done when:** an investor without current FICA cannot pay into escrow, and staff can verify one

## Verification (8 Dec 2026)

Every item above was checked against the merged code:

- S12.1: `investment_partners` with the five partners seeded off; Admin → Investment partners (administrators only) with encrypted, masked credentials, fees, licence details and payment instructions; one active partner per role in site settings (`Partners::active`), audit-logged; TradeSafe connection test (`PartnerSettingsTest`).
- S12.2: `escrow_payments`, `Escrow` service, `TradeSafeEscrow` and `ManualEscrow` drivers; callbacks read back from TradeSafe's API; round close counts only money in escrow; release after staff verification; refunds recorded from the partner's portal; Admin → Escrow with Excel export; status on the workspace and the founders' investor page (`EscrowTest`).
- S12.3: `investor_fica_checks`, `/investor/fica`, Admin → FICA checks with the partner's reference, 12-month validity and `fica:reminders` (daily 08:20), gate on commit and payment while escrow is active (`FicaTest`).

**Before go-live (TradeSafe sandbox):** token creation enabled for our account, and the industry, fee-allocation and workflow values for our agreement. Everything else is covered by the end-to-end legal review.
