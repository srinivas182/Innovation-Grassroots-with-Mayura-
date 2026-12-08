# Sprint 18 specification: Launch (v1.0 and Phase 2 together)

**Weeks 37–38 · 4 PRs.** Review approved 8 Dec 2026 ("Continue") with the recommended decisions:

1. **Staged launch:** learning, mentoring and ventures open on day one; investing is switched on only after the securities lawyer signs off in Admin → Deals and the partner contracts are live.
2. **Investment intermediary:** Uprise.Africa was reported in 2026 to have stopped crowdfunding. The client confirms with Uprise.Africa and chooses a replacement licensed provider if needed; TradeSafe (escrow) and GoGetta (nominee) are unaffected.
3. **Hosting:** a South African VPS (Johannesburg data centre), 4 vCPU and 8 GB RAM to start, encrypted backups stored off the server. The client names the provider; the scripts work on any Ubuntu 24.04 server.
4. **Hypercare:** two weeks after go-live, with a daily report to the client and staff.

## Market leaders

| Leader | What they did at launch | Where they fell short |
|---|---|---|
| Uprise.Africa | Launched in 2017 once the regulator said it did not fall foul of the Collective Investment Schemes Act; partnered with ZAR X so investors could sell | Reported in 2026 to have stopped crowdfunding: one route to liquidity and a regulator's comfort letter were not enough |
| The South African market | No regulations specific to equity crowdfunding (2021 review); the FSCA is preparing for the COFI Bill | Platforms launch into grey areas, so a lawyer's end-to-end review is essential |

What we do better (★): a staged launch with investing behind the lawyer's sign-off; every partner checked (licence on the register, signed contract, a test transaction) before it handles real money; one launch check covering the app, push, partners and backups; the apps listed publicly on launch day after the pilot cohort; and two weeks of hypercare with a daily report and a rehearsed rollback.

---

### S18.1 · Partner checks and the intermediary
- [x] ★ In production a partner takes a role only after three recorded checks: its licence number checked on the regulator's register, the contract signed, a test transaction (TradeSafe: the connection test)
- [x] An API partner switches to live mode only after the same checks
- [x] Uprise.Africa carries a note to confirm it still operates before anyone chooses it
- **Done when:** no partner handles real money or investors without its checks

### S18.2 · Staged launch and the launch check
- [x] ★ `launch:check --stage=open` for day one and `--stage=investing` before investing is switched on, adding: push and the app's versions, partners checked for every active role, HTTPS address, debug off
- [x] Admin → Launch: the go-live date, each stage's checks with their state, and who gets the daily report
- [x] Investing cannot be switched on in Admin → Deals until the investing checks pass in production
- **Done when:** each stage goes live only when its checks pass

### S18.3 · Hypercare
- [x] ★ A daily launch report for the first 14 days (sign-ups by role, health, errors in the queue, open problems from testers, escrow payments that do not match the partner, app versions, notifications held or failed) to the client and staff
- [x] Rollback runbook rehearsed (in CI on every change to the scripts; the staging rehearsal is recorded in `docs/launch/rollback.md` once staging exists)
- **Done when:** the client gets a clear daily picture and the team can roll back in minutes

### S18.4 · The South African VPS
- [x] ★ Provisioning script for Ubuntu 24.04 (nginx, PHP 8.3, MySQL 8, Redis, Supervisor, firewall, automatic security updates, TLS)
- [x] Zero-downtime deploys with releases, a health check after each deploy and one-command rollback
- [x] Server settings (nginx, PHP-FPM, queue workers, scheduler) and the go-live runbook
- **Done when:** a fresh VPS can be set up, deployed to and rolled back by following the scripts

## Verification (8 Dec 2026)

Every item above was checked against the merged code (#84 to #87):

- S18.1: `licence_checked_on`, `contract_signed_on` and `test_passed_at` on each partner, `InvestmentPartner::readyForLive`, assigning a role and switching an API partner to live both refused until all three are recorded when `PARTNER_CHECKS_REQUIRED` is on (default in production), a passing connection test records the test, and the Uprise.Africa note in Admin → Partners (`PartnerLiveChecksTest`).
- S18.2: `launch:check --stage=open|investing` from `LaunchStages` (push, store links, app versions, partner checks, lawyer sign-off), Admin → Launch with each stage's checks, the go-live date and the report list, and commitments refused in Admin → Deals until the partner checks pass (`LaunchStagesTest`, e2e staff journey).
- S18.3: `launch:daily-report` at 07:30 SAST, sending only in the 14 days after go-live, with sign-ups by role, health, failed and waiting jobs, open tester problems, escrow mismatches, app versions below the minimum, and held or failed notifications, emailed to the report list with staff notified (`LaunchReportTest`); `docs/launch/rollback.md`.
- S18.4: `scripts/deploy/provision.sh`, `deploy.sh deploy|rollback|status` with automatic rollback on a failed health check and a failed build leaving the live site untouched (`tests/deploy/deploy.test.sh` and shellcheck in the `deploy-scripts` CI job), server configs, the production `.env` template, the restore-test database, off-server backups accepted by the launch check, and `docs/launch/vps.md` with the go-live runbook.

Still with the client: confirm Uprise.Africa or choose another FSP intermediary (decision 2), sign partner contracts, rent the Johannesburg VPS and the off-server backup storage, and the securities lawyer's end-to-end review before investing is switched on.
