# User acceptance testing (Sprint 11.1)

## Set up staging

1. Deploy the release candidate to staging and set `UAT_ENABLED=true`.
2. Run `php artisan migrate --force` and `php artisan db:seed --class=DemoSeeder` for demo ventures, mentors and investors (never on production; the seeder refuses).
3. Create one account per tester with the role they test (Admin → Users). Staff testers get the moderator or admin role.

## For the client's testers

- Open **Acceptance testing** (`/uat`). You see the script for each of your roles.
- For each step, press **Open**, do the step, then mark it **Passed** or **Failed**. A failed step needs a note and opens a problem report for the team.
- For anything else, press **Report a problem** (bottom right on every page). Choose how serious it is and attach a screenshot if you can. The page and your browser are recorded for you.
- You get a notification when the team fixes something; test it again and mark the step.

Severity: **Blocker**, you cannot continue; **Major**, a wrong result or hard to use; **Minor**, wording, layout or polish.

## For staff

- **Admin → Acceptance testing** (`/admin/uat`) shows each role's steps passed and open problems, blockers first. Filter by role or status, set severity and status, and leave a note for the tester. Export everything to Excel for the weekly client call.
- Fixes ship daily: each fix goes through a normal PR with CI, then to staging; mark the problem **Fixed** with a note.
- **Sign-off:** an administrator records the client's name against a role once every step has passed and no blocker or major problem is open. The sign-off is in the audit log.

S11.1 is done when every role is signed off.

## Scripts

The scripts live in `config/uat.php`, one per role, following the end-to-end journeys (`e2e/journeys.spec.ts`). A test checks that every step points to a real page.
