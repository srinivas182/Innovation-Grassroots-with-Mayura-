# Launch checklist (Sprint 11.3)

S11.3 is done when every box below is ticked. `php artisan launch:check` checks everything marked ⚙ on the production server and fails while any of it is open; the rest needs a person.

Hosting (S18, decision 3): an RSA VPS in Johannesburg set up with `scripts/deploy/`; see `docs/launch/vps.md` for the set-up and the go-live runbook. Sentry; pentest within 30 days of launch.

## T–2 weeks: decisions and accounts

- [ ] Hosting provider and region confirmed by the client; production and staging accounts opened in the client's name, with us as administrators
- [ ] Domain, DNS access and the from-address for email confirmed
- [ ] Sentry project created (EU or US data region; record the cross-border transfer in the legal pack)
- [ ] Uptime monitor chosen (any service that can call a URL every minute), alerting the on-call phone
- [ ] Payment gateway live credentials received (PayFast, Peach Payments, Paystack, Ozow), each tested in sandbox
- [ ] Meta Business verification done and every WhatsApp template submitted
- [ ] Lawyer's sign-off on the legal pack (`docs/compliance/legal-pack.md`) scheduled
- [ ] External penetration test (CREST-accredited, South African) booked within 30 days after launch

## T–1 week: production server

- [ ] ⚙ `APP_ENV=production`, `APP_DEBUG=false`, HTTPS only, secure cookies (`security:check`)
- [ ] MySQL 8 or PostgreSQL 16 database; Redis for cache, sessions and queues
- [ ] Queue worker under Supervisor (`php artisan queue:work --tries=3 --max-time=3600`), restarted on each deploy (`php artisan queue:restart`)
- [ ] ⚙ Cron runs `php artisan schedule:run` every minute (the heartbeat proves it)
- [ ] ⚙ `SENTRY_LARAVEL_DSN`, `SENTRY_RELEASE` (the git commit) and `SENTRY_TRACES_SAMPLE_RATE=0.1`
- [ ] ⚙ `HEALTH_TOKEN` set; the uptime monitor calls `https://<domain>/health?token=…` every minute and alerts on a 503 or on `"status":"degraded"` for 10 minutes
- [ ] ⚙ Backups leave the server (a bucket on `BACKUP_DISK`, or on the VPS the nightly `rclone` copy), `BACKUP_PASSWORD` stored in the password manager, `BACKUP_VERIFY_CONNECTION=restore_test`
- [ ] ⚙ Mail, WhatsApp and SMS on real providers; `php artisan content:status` shows every template approved
- [ ] ⚙ `UAT_ENABLED=false` on production (it stays `true` only on staging)
- [ ] `qpdf` installed for watermarking
- [ ] Load test from `scripts/load/journeys.k6.js` against staging at 200 people; pages under 2 seconds on 4G from Cape Town (`docs/performance.md`)

## Launch day

1. Freeze merges to `main` except launch fixes.
2. Tag the release (`v1.0.0`) and deploy it: `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan optimize`, `php artisan queue:restart`.
3. Run `php artisan launch:check`. Do not continue until it says **Ready to launch**.
4. Seed only the production content (`php artisan db:seed`); never the demo seeder (it refuses).
5. Create the first administrator accounts; turn on two-step sign-in for each.
6. Switch DNS; check TLS, `/status`, `/health`, sign-in with a WhatsApp code, one real payment of R1 refunded afterwards.
7. Post "We are live" on the status page; watch Sentry and the uptime monitor for two hours.

## Rollback

The full runbook for the RSA VPS, with timings and the rehearsal record, is `docs/launch/rollback.md`. In short:

Use when a release breaks sign-in, payments, messaging or data, and a fix will take more than 30 minutes.

1. Post an incident on the status page (Admin → System status).
2. `php artisan down --render="errors::503" --retry=60` (keeps `/health` and `/status` answering through the load balancer's maintenance page).
3. Redeploy the previous release tag.
4. Only if the release changed the database in a way the old code cannot read: `php artisan migrate:rollback --step=<migrations in the release>`. Migrations that delete data are never part of a launch release, so rollback loses nothing.
5. If data was damaged: restore the newest good backup (Admin → System status shows it; the nightly restore test proves it opens) into a new database, check it, then switch the app to it. Record what was lost between the backup and the incident.
6. `php artisan up`, resolve the incident with what happened, and write a short postmortem within two working days.

## T+30 days

- [ ] External penetration test done; findings added to `docs/security/README.md`; high and critical fixed
- [ ] First month's pilot report and check-in scores reviewed with the client
- [ ] Backups: one full restore rehearsed by the Platform Team on a scratch server
