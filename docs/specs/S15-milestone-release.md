# Sprint 15 specification: Milestone release, and catch-ups from Sprints 12–14

**Weeks 31–32 · 5 PRs.** Review approved 8 Dec 2026 ("agreed to all above recommendations") with these decisions:

1. **When milestones are required:** raises of R500 000 or more through escrow; optional below.
2. **Limits:** at most 4 milestones; the first release (when the round is verified) at most 50%.
3. **Approval:** the mentor recommends and staff decide within 5 working days; money is never released because nobody replied; a rejected founder can appeal once to a second reviewer.
4. **Missed milestone:** 30 days' grace, then an investor vote weighted by money still in escrow: extend by 60 days or refund the rest.

The client also asked to add anything Sprints 12–14 missed against market leaders. Those reviews had skipped the leader comparison; it is now in each of those specs, and the gaps are S15.4 and S15.5.

## Market leaders

| Leader | What they do | Where they fall short |
|---|---|---|
| Wefunder | Rolling closes: investors get 5 business days to opt out of each tranche; once the founder withdraws, no refunds | Tranches follow the closing timetable, not progress; no say after payout |
| Kickstarter, Indiegogo | Pledges go straight to the creator; Indiegogo asks for an update every 30 days | Platform passive after funding; backers chase refunds themselves |
| Upwork | Client funds escrow per milestone and approves it; silence releases it after 14 days | One client and one freelancer; silence is the wrong default for investors' money |
| Tranche clauses in angel deals | Later tranches promised in the term sheet | Money stays with the investor; enforcing a tranche is rarely practical |
| Spring (Streamflow) | On-chain escrow releasing a monthly allowance and investor-approved releases | Blockchain only; no South African partner, FICA or rand payouts |

---

### S15.1 · Milestone plans
- [x] ★ Founders set up to 4 milestones: what will be achieved, the evidence, the share of the money and the target date; milestone 1 is "Round verified" (at most 50%); shares add up to 100%
- [x] Required for raises of R500 000 or more while escrow is active; investors cannot commit until the plan is published; locked once anyone has committed
- [x] Investors see the plan in the workspace and on the venture's investor page before committing
- [x] With TradeSafe, each milestone is its own allocation in the escrow transaction
- **Done when:** a venture can publish a plan and investors see it before committing

### S15.2 · Evidence, approval and staged release
- [x] ★ Founders submit evidence: a description, a file, and a summary the platform builds from goals, monthly updates, pilot results and confirmed jobs
- [x] The venture's mentor recommends; staff decide within 5 working days (overdue alerts); no release by silence; one appeal to a different staff member
- [x] Verification releases milestone 1; approval releases that milestone's share of every payment (TradeSafe allocation, or recorded by staff); success fee per release
- [x] Milestone tracker for investors and founders; a late monthly update marks the next milestone at risk
- **Done when:** a milestone can go from evidence to release through escrow

### S15.3 · Missed milestones
- [x] ★ 30 days after the target date, an investor vote opens for 14 days, weighted by money still in escrow: extend by 60 days or refund the rest
- [x] No votes or a tie: extend the first time, refund the second
- [x] Refund: every unreleased share becomes a refund due through the escrow partner; the plan ends; everything audit-logged
- **Done when:** a missed milestone ends in an extension or refunds, decided by investors

### S15.4 · Catch-up: investor protection (from S12)
- [x] ★ Before the first commitment: investor category (sophisticated or not, self-declared with reasons) and a short knowledge check about unlisted shares, escrow and loss
- [x] Net worth (optional to share, needed for the warning): a warning, not a block, when a commitment is more than 5% of it
- **Done when:** no first commitment without the check, and large commitments are warned

### S15.5 · Catch-up: portfolio and syndicates (from S13 and S14)
- [x] ★ Holdings valued at the latest verified round's share price (within three years), on the portfolio and statements, marked as an estimate
- [x] Leads invest at least the smallest backing themselves and declare any conflicts; both shown to backers
- [x] Investors follow a lead and are told about every new syndicate they open
- [x] At a checked exit with a value: each backer's proceeds, with carry only on profit above what they put in
- **Done when:** backers can see value, the lead's stake and conflicts, follow leads, and see carry worked out at exit

## Verification (8 Dec 2026)

Every item above was checked against the merged code (#66 to #70):

- S15.1: `Milestones::save` (2 to 4 milestones, milestone 1 "Round verified" at most 50%, shares total 100%, later dates increasing), `required` (R500 000 or more with escrow active), `blocksCommitments` in the workspace and for syndicate backings, `locked` once anyone has committed, the plan in the workspace and on the founders' investor page, and one TradeSafe allocation per milestone in its milestone workflow, stored per payment (`MilestonePlanTest`).
- S15.2: `MilestoneReviews` (evidence with a file and the automatic summary of goals, monthly updates, completed pilots and hires confirmed by both sides; mentor recommendation; staff decision with a reason for a rejection; one appeal decided by a different team member), `milestones:watch` overdue alerts after 5 working days with nothing released by silence, `Escrow::releaseMilestone` and `escrow_releases` (milestone 1 at verification, each approved share per payment, TradeSafe allocation or recorded by staff, success fee per part), the tracker on the investor's escrow page and the founders' milestones page, and the at-risk flag from a late monthly update (`MilestoneReleaseTest`).
- S15.3: `MilestoneVotes` (vote 30 days after the target date for 14 days, weighted by money still in escrow; no votes or a tie extends once then refunds; refunds due per payment through the escrow partner, later milestones refunded, plan ended, staff alerted, all audit-logged), milestones under review skipped (`MissedMilestoneTest`).
- S15.4: `InvestorProtection` and "Before you invest" (category with reasons, four questions that must all be right, optional net worth), required before any commitment or backing, and the 5% warning confirmed by a tick, never a block (`InvestorProtectionTest`).
- S15.5: `Valuation::estimate` on the portfolio and statements with the estimate footnote; `lead_amount` and `conflicts` required and shown; the lead must back before closing; lead follows with notifications; `Syndicates::exitProceeds` with carry only on profit (`PortfolioAndLeadsTest`).

