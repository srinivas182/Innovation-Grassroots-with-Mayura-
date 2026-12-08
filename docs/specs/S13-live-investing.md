# Sprint 13 specification: Live investing, fees and statements

**Weeks 27–28 · 3 PRs (#58, #59, #60) · complete.** Review approved 8 Dec 2026 ("continue") with the recommendations (★) and these decisions:

1. **Success fee:** 5% of money released to a venture, paid by the venture, VAT included when the platform is VAT-registered. Administrators can change it.
2. **Escrow partner's fee:** paid by the venture, deducted from the money released, never added to the investor's payment.
3. **Statements:** a yearly statement at the end of the South African tax year (1 March to the end of February), and any time on request.
4. **Tax certificates:** not issued. The section 12J venture capital incentive closed to new investments on 30 June 2021; statements carry each investor's base cost for capital gains tax instead.

Paying commitments into escrow was delivered in Sprint 12.


## Market leaders (added in Sprint 15)

| Leader | What they do | Where they fall short |
|---|---|---|
| Seedrs (Republic Europe) | Portfolio valued at the share price of the latest round within three years; secondary market | Valuations can lag reality; secondary market is UK only |
| Wefunder | Platform fee on money raised; rolling closes | Fees taken before any milestone; no statements for South African tax |
| AngelList | Platform carry on profits; tax documents for US investors | US tax forms only |

*Gap found and added in S15.5:* holdings valued at the latest verified round. A secondary market is left for Phase 3 (needs a licensed exchange or the lawyer's view).

---

### S13.1 · Success fee
- [x] ★ Success fee rate in Admin → Deals (default 5%), shown to founders on their investor page and in the escrow wording before any money moves
- [x] Worked out on each payment when it is released; TradeSafe deducts it as the platform's agent fee; for manual partners the venture is invoiced through billing (VAT, sequential numbers)
- [x] Founders and staff see the amount released, the partner's fee, the success fee and the net to the venture
- **Done when:** every released payment carries its success fee, deducted or invoiced

### S13.2 · Investor statements
- [x] ★ Statement per tax year, as a PDF: commitments, escrow payments, refunds, holdings from verified rounds with shares, price and base cost
- [x] On demand at `/investor/statements`; every investor with activity is told when the yearly statement is ready (1 March)
- [x] Amounts in rand, with the investor's own currency beside them for investors abroad
- **Done when:** an investor can download a statement for any tax year they invested in

### S13.3 · Venture statements and reconciliation
- [x] ★ Venture statement (PDF) for founders: money raised per round, partner fees, success fees, net received
- [x] Daily reconciliation with API partners (`escrow:reconcile`): every open TradeSafe payment is checked, and payments where the partner and the platform disagree are flagged for staff
- [x] Admin → Escrow shows the flagged payments first; the Excel export includes fees
- **Done when:** staff can see at a glance that every escrow payment matches the partner

## Verification (8 Dec 2026)

Every item above was checked against the merged code:

- S13.1: `success_fee_percent` in Admin → Deals (`DealSettings`, default 5%); `escrow_payments.success_fee_percent` and `success_fee` fixed at set-up; TradeSafe AGENT party with the fee; `Billing::oneOff` invoice for manual partners; fees on the founders' investor page and Admin → Escrow (`SuccessFeeTest`).
- S13.2: `TaxYear`, `InvestorStatement` (FPDF), `/investor/statements`, `statements:annual` on 1 March 09:30, investor's currency beside the rand, no tax certificate with the reason given (`InvestorStatementTest`).
- S13.3: `VentureStatement` at `/ventures/{venture}/statement`, `Reconciliation` and `escrow:reconcile` daily 06:50, flagged payments first in Admin → Escrow and in the export (`ReconciliationTest`).

Also in this sprint: CI now prints Larastan findings as GitHub annotations with non-ASCII characters removed, because Larastan's emoji were crashing the runner and hiding the findings; and a flaky data-room test now uses a fixed investor name.
