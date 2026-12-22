# S30 Mentor money requests

Agreed on 22 Dec 2026: the team asks, the mentor pays directly, and either the supplier or the student can be paid. The platform never holds money.

1. **The team asks** on Mentor money (`/teams/{team}/mentor-investment`):
   - the amount, what it is for, and the invoice or quote (required);
   - who is paid: the supplier on the invoice, or the team lead. If the team lead is paid, they give their bank, holder, account number and branch code. These are encrypted, and only the paying mentor sees the full account number, while the request is approved or disputed. Everyone else sees •••• 1234.
   - The mentor is emailed.
2. **The mentor approves or declines.** A decline needs a note. The team is emailed either way.
3. **The mentor pays from their own bank**, then records the date, the payment reference and the proof of payment (required). The team is emailed.
4. **The team confirms**:
   - "Yes, it arrived": the payment becomes an entry in the mentor investment ledger, with the proof as its receipt, and HQ checks it as before;
   - "No, not yet", with a note: the mentor is emailed, and HQ sees it under Money › Mentor investment › "Payments a team says it did not receive". The mentor can upload new proof.
5. The team can cancel a request until the mentor decides.
6. Invoices and proofs can be opened by the team, its mentor and staff only. Every step is audited.
