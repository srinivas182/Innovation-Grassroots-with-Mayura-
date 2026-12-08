# Sprint 12 specification: Licensed partners and escrow

**Weeks 25–26 · 3 PRs.** Phase 2 starts. Review approved 8 Dec 2026 ("yes") with these decisions:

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

---

### S12.1 · Partner settings
- [ ] ★ Admin → Investment partners: each partner's roles, on/off, sandbox or live, encrypted credentials (masked), fees, licence number and regulator, contact, payment instructions for manual partners
- [ ] One active partner per role (escrow, intermediary, nominee or SPV, custody, investor FICA), chosen from enabled partners that offer the role; every change audit-logged
- [ ] The five suggested partners seeded, switched off; staff can add another partner as manual
- [ ] TradeSafe connection test from the settings page (OAuth token in sandbox or live)
- **Done when:** an administrator can switch on a partner, assign it a role and test its connection

### S12.2 · Escrow
- [ ] ★ When escrow has an active partner, a countersigned commitment becomes an escrow payment; the investor pays the partner (TradeSafe hosted checkout, or the manual partner's instructions with our reference)
- [ ] Payment status from the partner: TradeSafe callbacks are confirmed by asking the API for the transaction, never trusted on their own; manual partners are confirmed by staff
- [ ] Only commitments whose money is in escrow count when the founders close the round (while escrow is active)
- [ ] ★ Funds are released to the venture only after staff verify the round; refunds when a commitment is withdrawn after payment or a round is queried and abandoned, recorded by staff from the partner's portal
- [ ] Admin → Escrow: every payment by status, with actions for manual partners and an Excel export; investors and founders see the status on their pages
- **Done when:** a commitment can go from countersigned to paid, released or refunded through the active escrow partner

### S12.3 · Investor FICA
- [ ] ★ Investors complete FICA once before paying into escrow: source of funds, proof of address, confirmation of identity check
- [ ] The active FICA partner's result is recorded (verified, more information needed, failed) with its reference; re-check every 12 months
- [ ] Commitments need a current FICA verification while escrow is active; staff queue with target time of 2 working days
- **Done when:** an investor without current FICA cannot pay into escrow, and staff can verify one
