# Sprint 13 specification: Live investing, fees and statements

**Weeks 27–28 · 3 PRs.** Review approved 8 Dec 2026 ("continue") with the recommendations (★) and these decisions:

1. **Success fee:** 5% of money released to a venture, paid by the venture, VAT included when the platform is VAT-registered. Administrators can change it.
2. **Escrow partner's fee:** paid by the venture, deducted from the money released, never added to the investor's payment.
3. **Statements:** a yearly statement at the end of the South African tax year (1 March to the end of February), and any time on request.
4. **Tax certificates:** not issued. The section 12J venture capital incentive closed to new investments on 30 June 2021; statements carry each investor's base cost for capital gains tax instead.

Paying commitments into escrow was delivered in Sprint 12.

---

### S13.1 · Success fee
- [ ] ★ Success fee rate in Admin → Deals (default 5%), shown to founders on their investor page and in the escrow wording before any money moves
- [ ] Worked out on each payment when it is released; TradeSafe deducts it as the platform's agent fee; for manual partners the venture is invoiced through billing (VAT, sequential numbers)
- [ ] Founders and staff see the amount released, the partner's fee, the success fee and the net to the venture
- **Done when:** every released payment carries its success fee, deducted or invoiced

### S13.2 · Investor statements
- [ ] ★ Statement per tax year, as a PDF: commitments, escrow payments, refunds, holdings from verified rounds with shares, price and base cost
- [ ] On demand at `/investor/statements`; every investor with activity is told when the yearly statement is ready (1 March)
- [ ] Amounts in rand, with the investor's own currency beside them for investors abroad
- **Done when:** an investor can download a statement for any tax year they invested in

### S13.3 · Venture statements and reconciliation
- [ ] ★ Venture statement (PDF) for founders: money raised per round, partner fees, success fees, net received
- [ ] Daily reconciliation with API partners (`escrow:reconcile`): every open TradeSafe payment is checked, and payments where the partner and the platform disagree are flagged for staff
- [ ] Admin → Escrow shows the flagged payments first; the Excel export includes fees
- **Done when:** staff can see at a glance that every escrow payment matches the partner
