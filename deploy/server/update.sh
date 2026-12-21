#!/usr/bin/env bash
# Deploys origin/master when it differs from the last successfully deployed commit.
# Run every 5 minutes by budget-update.timer (start it by hand with
# `systemctl start budget-update`). A deploy counts only when the web healthcheck
# passes; otherwise .deployed stays and the next run retries.
set -euo pipefail
cd /srv/budget

# One deploy at a time (shared with refresh.sh).
exec 9>/run/budget-deploy.lock
flock -n 9 || { echo "another deploy is running"; exit 0; }

compose() { docker compose -f deploy/budget/compose.yml "$@"; }

git fetch -q origin master
target=$(git rev-parse origin/master)
if [ "$(cat .deployed 2>/dev/null || true)" = "$target" ]; then
    exit 0
fi

echo "deploying $target"
# Retries of the same commit keep the first pre-migration dump instead of rotating it out.
if [ "$(cat .attempted 2>/dev/null || true)" != "$target" ]; then
    /srv/budget/deploy/server/backup.sh pre-deploy
    echo "$target" > .attempted
fi
git reset -q --hard "$target"
compose build
compose up -d --remove-orphans --wait --wait-timeout 180
echo "$target" > .deployed
echo "deployed $target"

docker image prune -f >/dev/null
docker builder prune -f --keep-storage 2GB >/dev/null
