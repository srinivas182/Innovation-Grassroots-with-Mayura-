# Administrator guide

For the Platform Team running Grassroots Enterprise day to day. Everything here is under **Admin** in the sidebar; administrators see every item, moderators the moderation, safeguarding and review queues.

## Every morning (15 minutes)

1. **Operations** (`/admin`): the needs-attention list, safeguarding cases first. Anything over its target time is red.
2. **System status** (`/admin/status`): every check passing and a good backup from last night. If a check fails, see "When something breaks" below.
3. **Notifications**: overnight alerts (failed backups, blocker reports, payment problems).

## Queues and target times

| Queue | Where | Target |
|---|---|---|
| Safeguarding cases involving a minor | Admin → Cases | Same day |
| Content reports | Admin → Moderation | 24 hours |
| Mentor applications and checks | Admin → Mentors | 5 working days |
| Identity checks | Admin → Identity checks | 2 days (48 hours) |
| POPIA requests (access, correction, deletion) | Admin → Cases | 30 days by law; alert at 27 |
| Disputes | Admin → Cases | 5 working days |
| EFT payments to confirm | Admin → Billing | 1 working day |
| Round closes and exits to verify | Admin → Deals | 5 working days |

Every decision you take is written to the audit log, which nobody can change. Export it from Operations for an auditor.

## Common tasks

- **Why can't students see an approved mentor?** HQ approval is one of three steps. The mentor must also finish the Mentor onboarding course and complete their mentor profile (bio, languages, industries, available times). Approval pre-fills the profile from the sign-up and mentor-form answers; the mentor's dashboard, Mentor vetting and profile pages list what is left, and the verification page shows HQ "Shown to students" or what is still missing. Learn offers mentors the Mentor onboarding course first (Foundation is the students' course). On the server, `php artisan mentor:visibility <mentor email> [student email]` explains why a mentor is or is not shown, and where they rank for a student. Mentors who finished every lesson but have no certificate get it automatically. Students see their three best-matching mentors on their home page, with Apply. Mentors can press Draft with AI on their profile; saving it also completes their account profile.
- **Give someone a staff role**: Admin → Users → the person → Roles. Only administrators can give the administrator role.
- **Switch a module off** (for example the Idea Bank during an investigation): Admin → Modules. People see a polite "not available" page.
- **Approve a WhatsApp template**: create it in Meta's WhatsApp Manager, then record the approval in Admin → Messaging.
- **Review an AI instruction**: Admin → AI review. Every AI output is labelled and must be edited or kept by a person before it is used.
- **Commitments**: stay off until the securities lawyer's sign-off is recorded in Admin → Deals. The platform never holds money.
- **Pilot cohort**: Admin → Pilot cohort. Mark the cohort, then read the Monday report; onboarding is complete at 90% joined.
- **Analytics and reports**: Admin → Analytics (Excel export), Funding report, ESD reports from each organisation.

## When something breaks

1. Check **System status**. Database or storage failing means the site is down: call the on-call engineer.
2. Post an incident on the status page in plain words: what people notice and what they can do meanwhile. Update it at least every hour; mark it resolved when fixed.
3. Errors are in Sentry with personal information removed; give the engineer the time and the page.
4. A failed nightly backup sends an urgent alert. Run `php artisan backup:run` again; if it fails twice, call the engineer the same day.
5. Rollback steps are in `docs/launch/checklist.md`.

## Scheduled jobs (South African time)

Backups 01:30 and restore test 02:30; personal-data clean-up 03:15; held notifications 06:00; exchange rates 06:40; daily digest 07:00; renewals 07:30; POPIA alerts 07:45; funding deadlines 08:00; due-diligence and monthly-update alerts 08:15; supplier documents 08:30; pilot report Mondays 08:45; goal nudges 09:00; check-in surveys 09:15; WhatsApp alerts and Monday check-ins 10:00. Session reminders every five minutes, event reminders every ten, case escalation and club votes hourly.

## Commands

| Command | When |
|---|---|
| `php artisan launch:check` | Before launch and after every deploy |
| `php artisan security:check` | After every deploy (part of `launch:check`) |
| `php artisan content:status` | Lists every draft still waiting for the lawyer, Meta or staff |
| `php artisan backup:run` / `--verify` | By hand when a nightly run failed |
| `php artisan data:prune` | Runs nightly; removes personal data past its retention period |
