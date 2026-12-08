# The South African VPS (S18.4)

Decision 3: one VPS in Johannesburg, **4 vCPU, 8 GB RAM, 160 GB SSD**, Ubuntu 24.04, with encrypted backups copied off the server every night. Any RSA provider with a Johannesburg data centre works (for example Afrihost, Xneelo, Hetzner South Africa, or DigitalOcean's nearest region if the client later prefers it). Keep staging on a second, smaller VPS (2 vCPU, 4 GB) built with the same scripts and `ENVIRONMENT=staging` (see `docs/launch/demo.md`).

Everything below is in `scripts/deploy/`:

| File | What it does |
| --- | --- |
| `provision.sh` | One-time set-up of a fresh server (safe to run again) |
| `deploy.sh` | `deploy <tag>`, `rollback`, `status`, and on staging `demo-reset` |
| `config/nginx.conf` | Site, security headers, asset caching, stricter limit on sign-in |
| `config/php-fpm.conf`, `config/php.ini` | 40 PHP workers, OPcache, upload limits |
| `config/mysql.cnf` | MySQL 8 tuned for 8 GB, slow query log |
| `config/supervisor.conf` | 3 queue workers |
| `config/cron` | The scheduler every minute; off-server backup copy at 04:00 |
| `config/env.production.example` | Production settings with every secret marked CHANGE |
| `config/env.staging.example` | Staging and demo settings: test drivers, demo inbox, testing tools on |

`tests/deploy/deploy.test.sh` rehearses deploy, automatic rollback, manual rollback and a failed build on every change (CI job `deploy-scripts`).

## 1. Set up the server (about 20 minutes)

1. Create the VPS with your SSH key. Point `A` records for the domain and `www` at its IP.
2. Copy the scripts and run them as root:

   ```bash
   scp -r scripts/deploy root@<ip>:/root/deploy
   ssh root@<ip>
   DOMAIN=grassrootsenterprise.co.za ADMIN_EMAIL=ops@example.co.za \
   REPO=git@github.com:srinivas182/Innovation-Grassroots-with-Mayura-.git \
   bash /root/deploy/provision.sh
   ```

   It installs nginx, PHP 8.3, MySQL 8, Redis, Supervisor, Node 22, Composer, rclone and certbot; turns on the firewall (SSH, HTTP, HTTPS only), fail2ban, key-only SSH and automatic security updates (reboots at 03:45 when a kernel update needs it); creates the `deploy` user, the database (and an empty `_restore_test` database for the nightly restore test) and issues the TLS certificate.
3. Give the `deploy` user read access to the repository: `sudo -u deploy ssh-keygen -t ed25519`, add the public key as a read-only deploy key on GitHub.
4. Fill in `/srv/grassroots/shared/.env` (every `CHANGE`), then `cd /tmp && sudo -u deploy php -r "echo 'base64:'.base64_encode(random_bytes(32));"` for `APP_KEY`.
5. Off-server backups: `sudo -u deploy rclone config`, create a remote called **offsite** on storage outside the data centre (an S3-compatible bucket in Cape Town or abroad). Archives are already AES-256 encrypted with `BACKUP_PASSWORD` before they leave. Test it: `sudo -u deploy rclone lsd offsite:`.

## 2. Deploy

```bash
sudo -u deploy /srv/grassroots/scripts/deploy.sh deploy v1.0.0
```

Each deploy builds the release in its own folder beside the live one (Composer, `npm ci`, `npm run build`), runs new migrations, then switches the `current` link in one step, reloads PHP, restarts the workers and checks `/health`. If the health check fails it switches back by itself. The last five releases are kept.

Migrations run before the switch, so a release may only **add** tables and columns that the old code ignores; removing or renaming happens in a later release. This keeps rollback safe.

```bash
sudo -u deploy /srv/grassroots/scripts/deploy.sh status     # * marks the live release
sudo -u deploy /srv/grassroots/scripts/deploy.sh rollback   # back to the previous one
```

Full rollback steps, including a data restore: `docs/launch/rollback.md`.

## 3. Go-live runbook

Staged launch (decision 1): day one opens learning, mentoring, ventures and the apps; investing stays off until the lawyer signs off and the partner contracts are signed.

**T–3 days**
- [ ] Staging built with the same scripts; rollback rehearsed and recorded in `docs/launch/rollback.md`
- [ ] Production server provisioned; `.env` complete; `rclone` copy ran once and `storage/app/offsite-ok` exists
- [ ] Uptime monitor calls `https://<domain>/health?token=…` every minute
- [ ] Admin → Launch: go-live date and the client's report list saved

**Launch day (morning, SAST)**
1. Freeze merges to `main`; tag `v1.0.0`.
2. `deploy.sh deploy v1.0.0`.
3. `php artisan db:seed --force` (production content only), create the administrators, two-step sign-in on.
4. `php artisan launch:check --stage=open` until it says ready. Investing stays off: `--stage=investing` is expected to fail today.
5. Check by hand: TLS, `/status`, sign-in with a WhatsApp code, a course, a mentoring request, the app sign-in and a push notification.
6. Post "We are live" on the status page; watch Sentry and the uptime monitor for two hours.

**Days 1–14 (hypercare, decision 4)**
- The daily launch report arrives at 07:30 SAST (`launch:daily-report`). Anything marked ⚠ gets an owner the same morning.
- Daily 15-minute stand-up with the client on the report.

**Switching on investing (later)**
1. Lawyer's sign-off recorded in Admin → Deals; partner licence, contract and test transaction recorded in Admin → Partners.
2. `php artisan launch:check --stage=investing` passes.
3. Admin → Deals → commitments on.

## Sizing and when to grow

| Sign of strain | Next step |
| --- | --- |
| CPU above 70% at peak for a week | 8 vCPU / 16 GB (same scripts; raise `pm.max_children` to 80) |
| MySQL slow log growing, buffer pool full | Move MySQL to its own VPS or a managed database |
| More than one app server needed | Put uploads on an S3 disk (`FILESYSTEM_DISK`, `DOCUMENTS_DISK`) and Redis on its own server first |
