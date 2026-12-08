# Sprint 11 specification: Launch

**Weeks 23–24 · 3 PRs.** User acceptance testing, the pilot cohort, go-live and handover. Review approved 8 Dec 2026 ("proceed") with the recommendations (★). The five decisions were taken as recommended and are **working answers until the client confirms them**:

1. **Hosting:** AWS af-south-1 (Cape Town), or Azure South Africa North, managed by us. Provider still to be confirmed by the client.
2. **Testers:** one named person per role, 5 working days. Names still to be confirmed.
3. **Pilot partner:** one partner organisation, 20–30 founders and at least 5 mentors. Partner still to be confirmed.
4. **Monitoring:** Sentry for errors, plus uptime checks and a public status page.
5. **Launch blockers:** the lawyer's sign-off on the legal pack and Meta's approval of the WhatsApp templates must be done before go-live; the external penetration test follows within 30 days of launch.

---

### S11.1 · User acceptance testing
- [ ] ★ One test script per role, built from the end-to-end journeys, ticked step by step in the app (pass, fail, note)
- [ ] ★ A "Report a problem" button on staging that records the page, role, browser and an optional screenshot; a failed step opens a report automatically
- [ ] Staff triage: severity (blocker, major, minor), status (open, fixing, fixed, won't fix), filters by role, Excel export
- [ ] ★ Sign-off sheet: a role can be signed off only when every step has passed and no blocker or major report is open for it
- **Done when:** the client signs off every role

### S11.2 · Pilot cohort
- [ ] Cohorts can be marked as the pilot
- [ ] ★ In-app check-in survey at day 7 and day 30 (how likely to recommend, 0–10; what is hard; what to add), shown on the dashboard and sent as a notification
- [ ] ★ Weekly pilot health report per pilot cohort: invited, joined, active in the last 7 days, goals set, sessions held, survey score, open problems; on screen, in Excel and sent to staff every Monday
- **Done when:** the pilot cohort completes onboarding

### S11.3 · Go-live and handover
- [ ] ★ Error tracking (Sentry, off until a DSN is set; personal data scrubbed)
- [ ] ★ Health check for uptime monitors (database, cache, storage, queue, scheduler heartbeat, last backup) and a public status page with incidents staff post
- [ ] ★ Nightly backups of the database and uploads, kept 14 days, with an automatic restore test
- [ ] ★ `launch:check`: one command that runs every go-live check and lists what is still open
- [ ] ★ Launch checklist with rollback steps, administrator guide, and a training plan for the Platform Team (two recorded sessions)
- **Done when:** the launch checklist is complete
