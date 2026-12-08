# Legal and compliance pack

Sprint 10 (S10.3, decision 4). One pack for the lawyer: what the platform does with personal information and money, every consent and safeguarding flow, every draft that needs sign-off, and the retention schedule. **Status: waiting for the lawyer and dates to be confirmed.** Run `php artisan content:status` for the live list of templates still unreviewed.

## 1. Sign-off requested

| # | Item | Where | Reviewer | Status |
|---|---|---|---|---|
| 1 | Consent at sign-up: terms, privacy notice, code of conduct per role | Registration, `Consents` | Lawyer | Waiting |
| 2 | Optional consents, each withdrawable: marketing; investors seeing a founder's profile while pitching; anonymised data in impact and funding reports | Settings → Privacy | Lawyer | Waiting |
| 3 | Under-18s: guardian consent before the account works; protected messaging (no contact details, adults cannot start private chats with minors); safeguarding queue first in every staff list | S2, S3, S7 | Lawyer | Waiting |
| 4 | POPIA requests (access, correction, deletion) within 30 days, alerts 3 days before; deletion anonymises; exports exclude passwords and security data | S4, S7-A2 | Lawyer | Waiting |
| 5 | Hub-assisted sign-up: consent ticked by the person at the hub; they set their own password from a 72-hour link | S7-B2 | Lawyer | Waiting |
| 6 | Public pages: mentor portfolios, investor portfolios (opt-in, amounts and stakes opt-in), founder stories (people featured only with written consent), live venture pages (no pitch or amounts) | S5–S7 | Lawyer | Waiting |
| 7 | Legal templates (9): NDA, mentorship agreement, term sheet, shareholder agreement, IP assignment, commitment letter, Idea Bank NDA, idea sale or licence agreement, syndicate participation agreement; advisor terms appendix | Admin → Deals → Templates | Lawyer | Waiting (each shows "Have a lawyer review this") |
| 8 | Commitments: off until the securities lawyer's sign-off is recorded in Admin → Deals; no money paid through the platform | S6-C | Securities lawyer | Waiting |
| 9 | Idea Bank: 10% buyer commission shown before signing; payment directly between the parties | S8-C | Lawyer | Waiting |
| 10 | Investment clubs and syndicates: a lead's syndicate (carry up to 20%, no management fee) with backers paying the escrow partner and the nominee partner holding the shares; passed club proposals become syndicates, nobody committed automatically | S9-C1, S14 | Securities lawyer | Waiting (end-to-end review) |
| 11 | Exchange-control guidance for non-residents | `/diaspora/exchange-control` | Authorised dealer | Waiting |
| 12 | Angel Investor Academy text | Learning → Angel Investor Academy | Qualified financial adviser | Waiting |
| 14 | Escrow (Phase 2): investors pay the licensed escrow partner directly; release only after staff verify the round; refunds through the partner | Admin → Investment partners, Admin → Escrow | Securities lawyer | Waiting (end-to-end review) |
| 15 | Investor FICA: source of funds, proof of address and the FICA partner's result, renewed every 12 months | `/investor/fica`, Admin → FICA checks | Lawyer (FICA) | Waiting (end-to-end review) |
| 13 | Privacy notice, terms and code of conduct pages | `/privacy`, `/terms`, `/code-of-conduct` | Lawyer | Waiting |

## 2. Regulatory steps for the operator (outside the code)

- Register the **Information Officer** (and any deputies) with the Information Regulator; publish the **PAIA manual**.
- **Operator agreements** (POPIA section 21) with every processor: hosting, WhatsApp (Meta), SMS provider, payment gateways (PayFast, Peach Payments, Paystack, Ozow), identity checks, and the AI provider.
- **Cross-border transfers** (POPIA section 72): the AI provider and possibly WhatsApp process data outside South Africa; confirm the legal basis and record it. AI drafts receive only the figures on the page that asked for them.
- **Financial regulation:** confirm with the securities lawyer how listings, commitments, clubs and the Idea Bank sit under the Financial Markets Act, FAIS and FSCA guidance before commitments are switched on; FICA duties for investor verification.
- **Direct marketing** (POPIA section 69): marketing only to people who opted in; every message carries an opt-out (STOP on WhatsApp and SMS, unsubscribe links by email).

## 3. Retention schedule

Removed automatically by `php artisan data:prune` (daily 03:15):

| Data | Kept for |
|---|---|
| WhatsApp and SMS delivery log (one-time codes are never stored in it) | 12 months |
| Messages received on the WhatsApp line | 12 months |
| Days each person used the platform (engagement counts only) | 13 months |
| AI drafts people discarded | 6 months |

FICA records (source of funds, proof of address, the partner's result) are kept for at least five years after the investor's last transaction, as the Financial Intelligence Centre Act requires; they are not removed by `data:prune` or by an account deletion within that period.

Kept for as long as the law or the record requires: the audit log (cannot be changed), consents with their versions, signed legal documents, invoices and payments (tax law), safeguarding cases, POPIA requests and their outcomes. An account deletion anonymises the person in these records.

## 4. Safeguarding summary

- Under-18 accounts need a guardian's consent before they work; guardians can see and withdraw consent.
- Messages to and from minors are checked for contact details and grooming patterns; flagged messages go to the safeguarding queue, which is always first in the staff lists and escalates when overdue.
- Anyone can report a person or a message; staff act within target times; every action is in the audit log.
- Mentors pass identity, reference and background checks and the onboarding course before they appear in the directory.
