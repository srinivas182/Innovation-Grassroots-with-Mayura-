#!/usr/bin/env bash
# S18.4 Zero-downtime deploys and one-command rollback (run as the deploy user).
#
#   deploy.sh deploy <git ref>   build a new release beside the live one, migrate, switch, health-check
#   deploy.sh rollback           switch back to the previous release
#   deploy.sh status             show the releases and which one is live
#   deploy.sh demo-reset         staging only: wipe the database and load the demo people and data
#
# Layout: $BASE/releases/<timestamp>, $BASE/shared/{.env,storage}, $BASE/current -> the live release.
# The switch is one atomic rename, so visitors never see a half-built release. If the health check
# fails after a deploy, the previous release is put back automatically.
set -euo pipefail

CONF=${DEPLOY_CONF:-/srv/grassroots/deploy.conf}
# shellcheck source=/dev/null
[ -f "$CONF" ] && . "$CONF"
BASE=${BASE:-/srv/grassroots}
KEEP=${KEEP:-5}
HEALTH_URL=${HEALTH_URL:-http://127.0.0.1/health}
DOMAIN=${DOMAIN:-localhost}
PHP=${PHP:-php}
# Set to 0 only in rehearsals and tests where there is no PHP-FPM or Supervisor.
SERVICES=${SERVICES:-1}
HEALTH_TRIES=${HEALTH_TRIES:-6}
HEALTH_WAIT=${HEALTH_WAIT:-5}

log() { printf '[%s] %s\n' "$(date +%H:%M:%S)" "$*"; }
die() { log "ERROR: $*" >&2; exit 1; }

releases() { find "$BASE/releases" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort; }
live() { [ -L "$BASE/current" ] && basename "$(readlink "$BASE/current")" || true; }

switch_to() {
  ln -sfn "$BASE/releases/$1" "$BASE/current.next"
  mv -Tf "$BASE/current.next" "$BASE/current"
  ( cd "$BASE/current" && $PHP artisan optimize:clear >/dev/null && $PHP artisan optimize >/dev/null )
  if [ "$SERVICES" = 1 ]; then
    sudo /usr/bin/systemctl reload php8.3-fpm   # clears OPcache so the new code is used
    sudo /usr/bin/supervisorctl restart 'grassroots-worker:*' >/dev/null
  fi
  ( cd "$BASE/current" && $PHP artisan queue:restart >/dev/null )
  log "Live: $1"
}

healthy() {
  local i
  for ((i = 1; i <= HEALTH_TRIES; i++)); do
    if curl -fsS -m 5 -H "Host: $DOMAIN" "$HEALTH_URL" >/dev/null 2>&1; then return 0; fi
    sleep "$HEALTH_WAIT"
  done
  return 1
}

previous() {
  local current; current=$(live)
  releases | awk -v c="$current" '$0 < c' | tail -n 1
}

deploy() {
  local ref=${1:?Give the git tag or branch to deploy, for example v1.0.1}
  [ -n "${REPO:-}" ] || die "REPO is not set in $CONF"
  local id; id=$(date +%Y%m%d%H%M%S)
  local dir="$BASE/releases/$id"
  log "Building $ref as release $id"
  git -c advice.detachedHead=false clone -q --depth 1 --branch "$ref" "$REPO" "$dir"
  rm -rf "$dir/storage" && ln -s "$BASE/shared/storage" "$dir/storage"
  ln -sfn "$BASE/shared/.env" "$dir/.env"
  ( cd "$dir" \
    && composer install -q --no-dev --optimize-autoloader --no-interaction \
    && npm ci --silent --no-audit --no-fund && npm run build --silent && rm -rf node_modules ) \
    || { rm -rf "$dir"; die "Build of $ref failed; nothing changed on the live site."; }
  ( cd "$dir" && $PHP artisan storage:link >/dev/null 2>&1 ) || true
  echo "$ref" > "$dir/RELEASE"
  log "Migrating (new tables and columns only; old code keeps working until the switch)"
  ( cd "$dir" && $PHP artisan migrate --force --isolated )
  local before; before=$(live)
  switch_to "$id"
  if ! healthy; then
    log "Health check failed after deploying $ref"
    if [ -n "$before" ]; then
      switch_to "$before"
      die "Rolled back to $before. Check storage/logs/laravel.log; migrations from $ref were left in place."
    fi
    die "No previous release to roll back to."
  fi
  log "Healthy. Deployed $ref."
  releases | head -n -"$KEEP" | while read -r old; do [ "$old" != "$(live)" ] && rm -rf "${BASE:?}/releases/$old"; done
}

rollback() {
  local to; to=$(previous)
  [ -n "$to" ] || die "There is no earlier release to roll back to."
  log "Rolling back from $(live) to $to ($(cat "$BASE/releases/$to/RELEASE" 2>/dev/null || echo unknown))"
  switch_to "$to"
  healthy || die "The site is still unhealthy on $to: follow docs/launch/rollback.md (data restore)."
  log "Healthy on $to. If the bad release changed the database, see docs/launch/rollback.md."
}

demo_reset() {
  [ "${ENVIRONMENT:-production}" = staging ] || die "demo-reset runs only on staging (ENVIRONMENT=staging in $CONF)."
  grep -q '^APP_ENV=production' "$BASE/shared/.env" && die "The .env says production: refusing to wipe it."
  log "Wiping the staging database and loading the demo"
  ( cd "$BASE/current" && $PHP artisan migrate:fresh --force --seed && $PHP artisan db:seed --class=DemoShowcaseSeeder --force )
  rm -f "$BASE/shared/storage/logs/fake-messages.log"
  log "Demo ready. Sign in as any demo person (see docs/launch/demo.md)."
}

status() {
  local current; current=$(live)
  releases | while read -r r; do
    printf '%s %s  %s\n' "$([ "$r" = "$current" ] && echo '*' || echo ' ')" "$r" "$(cat "$BASE/releases/$r/RELEASE" 2>/dev/null || echo '?')"
  done
}

case "${1:-}" in
  deploy) shift; deploy "$@" ;;
  rollback) rollback ;;
  status) status ;;
  demo-reset) demo_reset ;;
  *) echo "Usage: $0 deploy <git ref> | rollback | status | demo-reset" >&2; exit 2 ;;
esac
