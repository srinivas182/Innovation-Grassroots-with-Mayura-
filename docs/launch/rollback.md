# Rollback runbook (S18.3)

For the RSA VPS (see `docs/launch/vps.md`). Goal: back on the last good release in **under 5 minutes**, without losing data.

## Decide (2 minutes)

| What broke | Smallest safe step |
| --- | --- |
| One feature misbehaves, the rest is fine | Switch it off: Admin → Modules (or Admin → Deals → commitments off for investing). No deploy. |
| The phone app sends bad requests | Raise `MOBILE_MINIMUM_VERSION` to the last good app version; old apps ask people to update. |
| Sign-in, payments, messaging or pages fail after a release | **Code rollback** below. |
| Data is wrong or missing | **Data restore** below. Never on a guess: confirm with two queries first. |

## Code rollback (about 1 minute)

```bash
ssh deploy@<server>
sudo -u deploy /srv/grassroots/scripts/deploy/deploy.sh rollback
```

The script points `current` back to the previous release, clears and rebuilds caches, reloads PHP-FPM, restarts the queue workers and checks `/health`. Releases share `storage/` and `.env`, so uploads and settings stay put.

Only if the bad release changed the database in a way the old code cannot read:

```bash
cd /srv/grassroots/current && php artisan migrate:rollback --step=<migrations in the bad release> --force
```

Launch releases never contain migrations that delete data, so this loses nothing.

## Data restore (15–30 minutes)

1. `php artisan down --retry=60` and post an incident on the status page (Admin → System status).
2. Restore the newest good backup (Admin → System status shows it; the nightly restore test proves it opens) into a **new** database; check counts of users, commitments and escrow payments.
3. Point `DB_DATABASE` in `/srv/grassroots/shared/.env` at it, `php artisan config:cache`, `php artisan up`.
4. Run `php artisan escrow:reconcile` so the partner and the platform agree again.
5. Write down what was lost between the backup and the incident; tell the affected people.

## After any rollback

- Resolve the status page incident with what happened.
- Note it in the next daily launch report (hypercare) and write a short postmortem within two working days.

## Rehearsal record

Rehearse on staging before go-live and after any change to `deploy.sh`. A rehearsal passes when a deliberately broken release is rolled back and `/health` answers OK within 5 minutes.

| Date | Who | Code rollback time | Data restore time | Notes |
| --- | --- | --- | --- | --- |
| | | | | |
