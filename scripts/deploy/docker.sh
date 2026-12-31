#!/usr/bin/env bash
# Grassroots Enterprise on Docker, for a shared server (for example the simulator droplet). Run it from the
# repository folder on the server. Everything it starts is named grassroots-*; it never touches other projects.
#
#   scripts/deploy/docker.sh install      first time: settings and secrets, build, start, migrate, demo data, check
#   scripts/deploy/docker.sh update       pull main, build, migrate, restart, check; goes back by itself if unhealthy
#   scripts/deploy/docker.sh rollback     start the previous image again
#   scripts/deploy/docker.sh demo-refresh top up the demo people and data; keeps every other account (safe any time)
#   scripts/deploy/docker.sh demo-reset   WIPES THE WHOLE DATABASE (testers' accounts too) and loads the demo; asks first
#   scripts/deploy/docker.sh cleanup      free disk space: old images, build cache and old backups
#   scripts/deploy/docker.sh status | logs [service] | artisan <command...>
set -euo pipefail
cd "$(dirname "$0")/../.."

ENV_FILE=docker/.env.test
STATE=.deploy
COMPOSE=(docker compose -f compose.test.yml --env-file "$ENV_FILE")
mkdir -p "$STATE"

say() { printf '\033[1;34m>\033[0m %s\n' "$*"; }
ok() { printf '\033[1;32mOK\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mERROR %s\033[0m\n' "$*" >&2; exit 1; }

# Settings are plain KEY=value lines; trailing "  # notes" from the template are removed on install.
getenv() { grep -m1 "^$1=" "$ENV_FILE" | cut -d= -f2- || true; }
setenv() {
  local value; value=$(printf '%s' "$2" | sed 's/[#&|\\]/\\&/g')
  if grep -q "^$1=" "$ENV_FILE"; then sed -i "s|^$1=.*|$1=$value|" "$ENV_FILE"; else echo "$1=$2" >> "$ENV_FILE"; fi
}
secret() { head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c "${1:-32}"; }

current() { cat "$STATE/current" 2>/dev/null || true; }
previous() { cat "$STATE/previous" 2>/dev/null || true; }
run() { GRASSROOTS_TAG="$1" "${COMPOSE[@]}" "${@:2}"; }
artisan() { run "$(current)" exec -T app php artisan "$@"; }

healthy() {
  for _ in $(seq 1 40); do
    if run "$1" exec -T app curl -fsS http://127.0.0.1:8080/health >/dev/null 2>&1; then return 0; fi
    sleep 3
  done
  return 1
}

build() {
  say "Building image $1 (several minutes the first time)"
  docker build -t "grassroots:$1" --build-arg "APP_VERSION=$1" . >/dev/null
  ok "Built grassroots:$1"
}

# QA GE-011 The nightly backup restore test needs its own empty database; make sure it exists (safe to repeat).
restore_db() {
  local db; db="$(getenv DB_DATABASE)"; db="${db:-grassroots}_restore_test"
  run "$1" exec -T mysql sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" -e \"CREATE DATABASE IF NOT EXISTS \\\`$db\\\`; GRANT ALL ON \\\`$db\\\`.* TO '\$MYSQL_USER'@'%';\"" >/dev/null 2>&1 \
    || say "Could not prepare the restore test database $db (the nightly restore test will report it)"
}

start() {
  run "$1" up -d --remove-orphans >/dev/null
  restore_db "$1"
  run "$1" exec -T app php artisan migrate --force
  run "$1" exec -T app php artisan optimize >/dev/null
  run "$1" restart worker scheduler >/dev/null
}

cmd_install() {
  command -v docker >/dev/null || fail "Docker is not installed"
  [ -f "$ENV_FILE" ] && fail "Already installed. Use: scripts/deploy/docker.sh update"
  sed -E 's/[[:space:]]+#.*$//' scripts/deploy/config/env.test.example > "$ENV_FILE"
  chmod 600 "$ENV_FILE"
  setenv APP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
  for key in DB_PASSWORD MYSQL_ROOT_PASSWORD REDIS_PASSWORD HEALTH_TOKEN BACKUP_PASSWORD; do setenv "$key" "$(secret 40)"; done
  if [ -z "$(getenv CLOUDFLARE_TUNNEL_TOKEN)" ]; then
    read -r -p "Cloudflare tunnel token: " token
    [ -n "$token" ] || fail "The tunnel token is needed (Cloudflare Zero Trust -> Networks -> Tunnels)"
    setenv CLOUDFLARE_TUNNEL_TOKEN "$token"
  fi
  local tag; tag=$(git rev-parse --short HEAD)
  build "$tag"
  echo "$tag" > "$STATE/current"
  start "$tag"
  healthy "$tag" || fail "The app did not become healthy: scripts/deploy/docker.sh logs app"
  cmd_demo_reset
  ok "Installed. Open $(getenv APP_URL) (the secrets are in $ENV_FILE: keep a copy in the password manager)"
}

# Adds settings that newer releases introduced to the template (only those with a default value); existing values stay.
new_settings() {
  local line key
  while IFS= read -r line; do
    key=${line%%=*}
    [ -n "${line#*=}" ] || continue
    grep -q "^$key=" "$ENV_FILE" || { echo "$line" >> "$ENV_FILE"; say "New setting: $key"; }
  done < <(sed -E 's/[[:space:]]+#.*$//' scripts/deploy/config/env.test.example | grep -E '^[A-Z0-9_]+=')
}

cmd_update() {
  [ -f "$ENV_FILE" ] || fail "Not installed yet: scripts/deploy/docker.sh install"
  git pull --ff-only -q
  new_settings
  local tag before; tag=$(git rev-parse --short HEAD); before=$(current)
  [ "$tag" = "$before" ] && { ok "Already on $tag"; return; }
  build "$tag"
  start "$tag"
  if ! healthy "$tag"; then
    say "Release $tag is not healthy; going back to $before"
    run "$before" up -d >/dev/null
    fail "Rolled back to $before. See: scripts/deploy/docker.sh logs app"
  fi
  echo "$before" > "$STATE/previous"
  echo "$tag" > "$STATE/current"
  cleanup_images "$tag" "$before"
  ok "Live: $tag (previous: $before)"
}

# Every update builds a new image; keep only the live one and the one before it (for rollback),
# and drop the build cache, so the disk does not fill up. Only grassroots images are touched.
cleanup_images() {
  local image
  for image in $(docker images grassroots --format '{{.Repository}}:{{.Tag}}'); do
    case "$image" in "grassroots:$1"|"grassroots:$2") ;; *) docker rmi "$image" >/dev/null 2>&1 || true ;; esac
  done
  docker builder prune -f >/dev/null 2>&1 || true
}

cmd_cleanup() {
  # Test and demo servers keep only the newest backup.
  if [ "$(getenv APP_ENV)" != production ] && [ "$(getenv BACKUP_KEEP_DAYS)" != 0 ]; then
    setenv BACKUP_KEEP_DAYS 0
    run "$(current)" up -d >/dev/null
    artisan optimize >/dev/null
    say "Backups: now keeping only the newest one"
  fi
  cleanup_images "$(current)" "$(previous)"
  artisan backup:run >/dev/null && ok "Old backups removed (newest kept)"
  df -h / | tail -1
}

cmd_rollback() {
  local to; to=$(previous)
  [ -n "$to" ] || fail "No previous release"
  run "$to" up -d >/dev/null
  healthy "$to" || fail "Still unhealthy on $to"
  previous > "$STATE/current.tmp"; current > "$STATE/previous"; mv "$STATE/current.tmp" "$STATE/current"
  ok "Back on $to"
}

# S65 Safe: re-runs the demo seeder only. Missing demo people and data come back; nothing is deleted.
cmd_demo_refresh() {
  [ "$(getenv APP_ENV)" = production ] && fail "demo-refresh never runs on production"
  say "Topping up the demo people and data (other accounts are kept)"
  artisan db:seed --class=DemoShowcaseSeeder --force
  ok "Demo refreshed (people and password: docs/launch/demo.md)"
}

# S65 Deletes every account on the test server, testers' included. Never runs by itself; asks before it starts.
cmd_demo_reset() {
  [ "$(getenv APP_ENV)" = production ] && fail "demo-reset never runs on production"
  if [ "${2:-}" != "--yes-wipe-everything" ]; then
    printf 'This deletes EVERY account and record on this server, including testers'"'"' own accounts.\nUse demo-refresh to top up the demo without deleting anyone.\nType WIPE to continue: '
    read -r answer || answer=''
    [ "$answer" = WIPE ] || fail "Stopped. Nothing was deleted."
  fi
  say "Wiping the database and loading the demo"
  artisan migrate:fresh --force --seed
  artisan db:seed --class=DemoShowcaseSeeder --force
  run "$(current)" exec -T app sh -c ': > storage/logs/fake-messages.log' || true
  ok "Demo ready (people and password: docs/launch/demo.md)"
}

case "${1:-}" in
  install) cmd_install ;;
  update) cmd_update ;;
  rollback) cmd_rollback ;;
  demo-refresh) cmd_demo_refresh ;;
  demo-reset) cmd_demo_reset "$@" ;;
  cleanup) cmd_cleanup ;;
  status) run "$(current)" ps; echo "Release: $(current)  Previous: $(previous)" ;;
  logs) shift; run "$(current)" logs --tail=200 -f "$@" ;;
  artisan) shift; artisan "$@" ;;
  *) sed -n '2,10p' "$0"; exit 2 ;;
esac
