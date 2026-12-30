# Test deployment on a shared Docker server

For now Grassroots Enterprise runs **for testing and demos** on the droplet that also hosts the Julo Code simulator, at **https://grassrootsenterprise.co.za**. It is its own Docker stack (`grassroots-*` containers: app, worker, scheduler, MySQL, Redis, Cloudflare Tunnel). It publishes **no ports**, so it never touches the simulator, which keeps ports 80 and 443. Visitors arrive through a Cloudflare Tunnel.

Messaging, payments and the other integrations stay on test drivers, search engines are blocked (`SEARCH_INDEXING=false`), every one-time code is `123456` (`TEST_ONE_TIME_CODE`, ignored in production), and the demo people from `docs/launch/demo.md` are loaded. `update` adds any new settings from the template to `docker/.env.test` and keeps your existing values. When the real server is ready, set that up with `docs/launch/vps.md` and remove this stack (last section).

## 1. Cloudflare Tunnel (once, in the browser)

1. Cloudflare dashboard → **Zero Trust → Networks → Tunnels → Create a tunnel** → type **Cloudflared**, name `grassroots`.
2. Copy the **token** (the long string after `--token` in the install command). Do not run the install command; Docker runs the tunnel.
3. **Public hostnames → Add**: domain `grassrootsenterprise.co.za`, no sub-domain, service **HTTP**, URL `app:8080`. Add `www` the same way if wanted.
4. If DNS already has an A record for `grassrootsenterprise.co.za`, delete it first; the tunnel adds its own record.

## 2. On the droplet (from Windows PowerShell)

```bash
ssh root@<droplet-ip>
free -h                     # if "Swap" shows 0B, add 2 GB so the first build does not run out of memory:
fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile && echo '/swapfile none swap sw 0 0' >> /etc/fstab

git clone https://github.com/srinivas182/Innovation-Grassroots-with-Mayura- ~/grassroots
cd ~/grassroots
scripts/deploy/docker.sh install          # paste the tunnel token when asked; about 10 minutes the first time
```

`install` writes `docker/.env.test` with strong random passwords and keys (copy it into the password manager), builds the image, starts the stack, creates the database and loads the demo. Then open https://grassrootsenterprise.co.za and sign in as a demo person.

## 3. Everyday commands (from `~/grassroots`)

| Command | What it does |
| --- | --- |
| `scripts/deploy/docker.sh update` | Pull the latest `main`, build, migrate, restart; goes back by itself if the new release is unhealthy |
| `scripts/deploy/docker.sh demo-reset` | Wipe the data and load the demo again (before each presentation) |
| `scripts/deploy/docker.sh cleanup` | Free disk space: removes old app images and build cache, and keeps only the newest backup (sets `BACKUP_KEEP_DAYS=0` on test servers). `update` also removes old images by itself |
| `scripts/deploy/docker.sh rollback` | Start the previous release |
| `scripts/deploy/docker.sh status` | Containers and the live release |
| `scripts/deploy/docker.sh logs app` | Follow the app's log (also `worker`, `scheduler`, `cloudflared`) |
| `scripts/deploy/docker.sh artisan <command>` | Run an artisan command in the app |

**Deploy on every merge (optional):** let the server check for new code every 5 minutes; it builds only when `main` has changed.

```bash
( crontab -l 2>/dev/null; echo '*/5 * * * * cd /root/grassroots && scripts/deploy/docker.sh update >> /root/grassroots/.deploy/update.log 2>&1' ) | crontab -
```

## 4. Memory on a 4 GB droplet

The stack is capped at about 2 GB (app 512 MB, worker 300 MB, scheduler 200 MB, MySQL 700 MB, Redis 160 MB, tunnel 100 MB), leaving the rest for the simulator. Check with `docker stats --no-stream`. If both are slow, resize the droplet to 8 GB.

## 5. Moving to the real server, then removing this stack

1. Set up the real server with `docs/launch/vps.md` (or the Azure server), deploy, and run the launch check.
2. In Cloudflare, point the tunnel's public hostname away (or delete the tunnel) and add the real server's DNS.
3. On the droplet: `cd ~/grassroots && docker compose -f compose.test.yml --env-file docker/.env.test down -v && cd ~ && rm -rf ~/grassroots` (this deletes the test data and images; there is nothing to keep, it is demo data). Remove the cron line if you added it.

## Demo reset without logging in (S62)

The demo reloads by itself when `scripts/deploy/demo-reset.request` changes on main: the next update (cron, every 5 minutes) runs `demo-reset` once, after the new release is live and healthy. It wipes the test database, so it is only changed when nobody is part-way through testing. It never runs on production; set `AUTO_DEMO_RESET=0` in `docker/.env.test` to turn it off. `scripts/deploy/docker.sh demo-reset` by hand still works.
