# Sprint 11 specification: Launch

**Weeks 23–24 · 3 PRs (#49, #50, #51) · built; the "done when" items wait on the client.** **Client decision 8 Dec 2026: the live launch moves to the end, after Phase 2.** Acceptance testing, the pilot and go-live run once, over v1.0 and Phase 2 together, in the final sprint. User acceptance testing, the pilot cohort, go-live and handover. Review approved 8 Dec 2026 ("proceed") with the recommendations (★). The five decisions were taken as recommended and are **working answers until the client confirms them**:

1. **Hosting (client, 8 Dec 2026):** a VPS or DigitalOcean. DigitalOcean has no South African region, so the nearest is London, Frankfurt or Amsterdam; final choice and region still to be confirmed.
2. **Testers:** one named person per role, 5 working days. Names still to be confirmed.
3. **Pilot partner:** one partner organisation, 20–30 founders and at least 5 mentors. Partner still to be confirmed.
4. **Monitoring:** Sentry for errors, plus uptime checks and a public status page.
5. **Launch blockers:** the lawyer's sign-off on the legal pack and Meta's approval of the WhatsApp templates must be done before go-live; the external penetration test follows within 30 days of launch.

---

### S11.1 · User acceptance testing
- [x] ★ One test script per role, built from the end-to-end journeys, ticked step by step in the app (pass, fail, note)
- [x] ★ A "Report a problem" button on staging that records the page, role, browser and an optional screenshot; a failed step opens a report automatically
- [x] Staff triage: severity (blocker, major, minor), status (open, fixing, fixed, won't fix), filters by role, Excel export
- [x] ★ Sign-off sheet: a role can be signed off only when every step has passed and no blocker or major report is open for it
- **Done when:** the client signs off every role

### S11.2 · Pilot cohort
- [x] Cohorts can be marked as the pilot
- [x] ★ In-app check-in survey at day 7 and day 30 (how likely to recommend, 0–10; what is hard; what to add), shown on the dashboard and sent as a notification
- [x] ★ Weekly pilot health report per pilot cohort: invited, joined, active in the last 7 days, goals set, sessions held, survey score, open problems; on screen, in Excel and sent to staff every Monday
- **Done when:** the pilot cohort completes onboarding

### S11.3 · Go-live and handover
- [x] ★ Error tracking (Sentry, off until a DSN is set; personal data scrubbed)
- [x] ★ Health check for uptime monitors (database, cache, storage, queue, scheduler heartbeat, last backup) and a public status page with incidents staff post
- [x] ★ Nightly backups of the database and uploads, kept 14 days, with an automatic restore test
- [x] ★ `launch:check`: one command that runs every go-live check and lists what is still open
- [x] ★ Launch checklist with rollback steps, administrator guide, and a training plan for the Platform Team (two recorded sessions)
- **Done when:** the launch checklist is complete

## Verification (8 Dec 2026)

Every task above was checked against the merged code:

- S11.1: `config/uat.php` (10 role scripts, each step tested to point to a real page), `/uat`, the "Report a problem" button (only with `UAT_ENABLED=true`), Admin → Acceptance testing with triage, Excel export and the sign-off rule (`AcceptanceTestingTest`).
- S11.2: `cohorts.is_pilot`, `checkins:send` (daily 09:15), `/check-in` and the dashboard card, `PilotHealth`, Admin → Pilot cohort, Excel export and `pilot:weekly-report` (Mondays 08:45) (`PilotCohortTest`).
- S11.3: `sentry/sentry-laravel` with `SentryScrubber` (test runs in CI), `/health`, `/status` and Admin → System status, `backup:run` (01:30) and `--verify` (02:30) with AES-256 archives and 14-day retention, `launch:check`, `docs/launch/checklist.md`, `docs/admin-guide.md`, `docs/launch/training.md` (`GoLiveTest`).

**Done when (waiting on the client):** every role signed off on staging; the pilot cohort 90% onboarded; the launch checklist complete, which needs the hosting decision, the lawyer's sign-off, Meta's template approvals and the live gateway credentials. `php artisan launch:check` on production shows what is still open.
