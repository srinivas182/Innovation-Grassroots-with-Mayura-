# Sprint 14 specification: Syndicates and pooled club investing

**Weeks 29–30 · 3 PRs (#62, #63, #64) · complete.** Review approved 8 Dec 2026 ("yes") with the recommendations (★) and these decisions:

1. **Lead's carry:** up to 20% of the profit, set per deal by the lead and shown to backers before they commit. No yearly management fee.
2. **Who can lead:** verified investors with the Angel Investor Academy certificate and at least one verified investment.
3. **Minimum backing:** R5 000 (administrators can change it).
4. **Structure:** one nominee account per deal at the active nominee partner (not a new company per deal).

Money still never touches the platform: backers pay the escrow partner, the nominee partner holds the shares.


## Market leaders (added in Sprint 15)

| Leader | What they do | Where they fall short |
|---|---|---|
| AngelList syndicates | Leads raise deal by deal; carry commonly up to 20%; lead invests own money (at least $1 000); investors back a lead and see every deal | US only; set-up fees per deal; carry only after capital is returned is left to the documents |
| Sydecar, Carta SPVs | SPV administration for leads | Pay per SPV; no deal flow or investor community |
| Investment clubs and stokvels | Members pool money and decide together | Informal; money held by a member; no FICA or escrow |

*Gaps found and added in S15.5:* the lead invests their own money and declares conflicts; investors follow a lead; carry worked out at exit only on profit.

---

### S14.1 · Syndicates
- [x] ★ A lead who qualifies (decision 2) opens a syndicate for one listed venture: name, target, minimum backing, carry (0–20%), closing date, terms; only while commitments, escrow and a nominee partner are all active
- [x] Backers (verified, current FICA) sign a syndicate agreement with a one-time code; their money goes to escrow exactly like a direct commitment, with the same success-fee rules
- [x] When the founders close the round, the syndicate is one line in the cap table, held by the nominee partner; staff record the nominee partner's reference
- [x] The lead closes the syndicate to new backers or cancels it (paid backings become refunds due); Admin → Syndicates lists every syndicate with its progress
- **Done when:** a syndicate can be opened, backed through escrow and invested as one holding

### S14.2 · Pooled clubs
- [x] ★ When a club proposal passes its vote, the proposer (if they qualify to lead) turns it into a syndicate in one step
- [x] Members who voted yes are invited with their pledge as the suggested amount; nobody is committed automatically, and members who voted no are not asked
- [x] The club page shows the syndicate's progress
- **Done when:** a passed proposal becomes a syndicate that members back through escrow

### S14.3 · Lead terms and reporting
- [x] ★ The carry, the nominee partner and the lead's track record are shown on the syndicate page before anyone commits
- [x] Leads post updates to backers; backers are notified
- [x] Backers see their share of the syndicate's holding (look-through) on their portfolio and in their tax-year statement, with the nominee partner's reference
- **Done when:** a backer can see what they own through each syndicate

## Verification (8 Dec 2026)

Every item above was checked against the merged code:

- S14.1: `Syndicates::available` (commitments, escrow and nominee partner active; the old switch is removed), `cannotLead` (decision 2), limits in deal settings (decisions 1 and 3), `syndicate_agreement` template, backings as commitments with `syndicate_id` through escrow, one nominee-held cap-table line at round close (decision 4), close and cancel, Admin → Syndicates with the nominee reference (`SyndicateTest`).
- S14.2: "Turn into a syndicate" for the proposer of a passed proposal, `Syndicates::inviteClub` (yes-voters only, pledge as the suggestion, nobody committed), progress on the club page (`ClubSyndicateTest`).
- S14.3: carry, partners and lead record on the syndicate page; lead updates to backers; `Syndicates::lookThrough` on the portfolio and in statements (`SyndicateReportingTest`).
