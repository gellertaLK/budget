#!/usr/bin/env bash
# Weekly: rebuild on fresh base images (php, nginx, node) and pull postgres, so
# security fixes inside the containers arrive too. Run by budget-refresh.timer; the
# same code is redeployed, only the images change. The edge stack is refreshed by
# Activity's refresh, not here.
set -euo pipefail
cd /srv/budget

exec 9>/run/budget-deploy.lock
flock 9

compose() { docker compose -f deploy/budget/compose.yml "$@"; }

compose build --pull
compose pull postgres
compose up -d --remove-orphans --wait --wait-timeout 180
echo "budget images refreshed"

docker image prune -f >/dev/null
docker builder prune -f --keep-storage 2GB >/dev/null
