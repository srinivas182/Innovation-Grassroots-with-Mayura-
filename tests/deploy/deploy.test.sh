#!/usr/bin/env bash
# S18.4 Rehearses deploy.sh without a server: a local git repo stands in for GitHub, stubs stand in
# for composer, npm and php, and the health check reads public/health from the live release.
# Checks: a good deploy goes live, a broken one is rolled back automatically, rollback works, and
# a failed build leaves the live site untouched.
set -euo pipefail
HERE=$(cd "$(dirname "$0")" && pwd)
SCRIPT="$HERE/../../scripts/deploy/deploy.sh"
T=$(mktemp -d)
trap 'rm -rf "$T"' EXIT

mkdir -p "$T/bin" "$T/base/releases" "$T/base/shared/storage" "$T/repo"
# shellcheck disable=SC2016 # the stub expands $PWD when it runs, not now
for tool in composer npm; do printf '#!/bin/sh\n[ -f "$PWD/BUILD_FAILS" ] && exit 1\nexit 0\n' > "$T/bin/$tool"; done
printf '#!/bin/sh\nexit 0\n' > "$T/bin/php"
chmod +x "$T/bin/"*
touch "$T/base/shared/.env"

git -C "$T/repo" init -q -b main
git -C "$T/repo" config user.email t@t && git -C "$T/repo" config user.name t
release() { # tag, healthy?, build fails?
  mkdir -p "$T/repo/public"
  rm -f "$T/repo/public/health" "$T/repo/BUILD_FAILS"
  [ "$2" = yes ] && echo ok > "$T/repo/public/health"
  [ "$3" = yes ] && touch "$T/repo/BUILD_FAILS"
  echo "$1" > "$T/repo/version"
  git -C "$T/repo" add -A && git -C "$T/repo" commit -qm "$1" && git -C "$T/repo" tag "$1"
}
release v1 yes no; release v2 yes no; release v3 no no; release v4 yes yes

export PATH="$T/bin:$PATH" DEPLOY_CONF=/nonexistent BASE="$T/base" REPO="file://$T/repo" PHP="$T/bin/php" \
  SERVICES=0 HEALTH_URL="file://$T/base/current/public/health" HEALTH_TRIES=1 HEALTH_WAIT=0
live() { cat "$T/base/current/version"; }
fail() { echo "FAIL: $*" >&2; exit 1; }

bash "$SCRIPT" deploy v1 >/dev/null; sleep 1
[ "$(live)" = v1 ] || fail "v1 should be live"
[ -L "$T/base/current/storage" ] && [ -L "$T/base/current/.env" ] || fail "shared storage and .env should be linked"

bash "$SCRIPT" deploy v2 >/dev/null; sleep 1
[ "$(live)" = v2 ] || fail "v2 should be live"

if bash "$SCRIPT" deploy v3 >/dev/null 2>&1; then fail "an unhealthy deploy should fail"; fi
sleep 1
[ "$(live)" = v2 ] || fail "an unhealthy v3 should be rolled back to v2, live is $(live)"

if bash "$SCRIPT" deploy v4 >/dev/null 2>&1; then fail "a failed build should fail"; fi
[ "$(live)" = v2 ] || fail "a failed build must not change the live release"
[ "$(find "$T/base/releases" -mindepth 1 -maxdepth 1 | wc -l)" = 3 ] || fail "the failed build should be cleaned up"

bash "$SCRIPT" rollback >/dev/null
[ "$(live)" = v1 ] || fail "rollback should put v1 back"
bash "$SCRIPT" status | grep "^\* .* v1$" >/dev/null || fail "status should mark v1 live"

if bash "$SCRIPT" demo-reset >/dev/null 2>&1; then fail "demo-reset must refuse outside staging"; fi
echo "APP_ENV=production" > "$T/base/shared/.env"
if ENVIRONMENT=staging bash "$SCRIPT" demo-reset >/dev/null 2>&1; then fail "demo-reset must refuse a production .env"; fi
echo "APP_ENV=staging" > "$T/base/shared/.env"
ENVIRONMENT=staging bash "$SCRIPT" demo-reset >/dev/null || fail "demo-reset should run on staging"

echo "deploy.sh rehearsal passed"
