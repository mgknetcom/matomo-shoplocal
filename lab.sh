#!/bin/bash
set -eu
cd "$(dirname "$0")"
export COMPOSE_PROJECT_NAME=shoplocal-synthetic SHOPLOCAL_LAB_PORT=18767
case "${1:-start}" in
  start)
    bash start.sh
    docker compose exec -T app touch config/.shoplocal-synthetic
    docker compose --profile synthetic up -d --wait --wait-timeout 80 collector
    docker compose logs --tail 3 collector
    echo 'Matomo demo http://127.0.0.1:18767/ (owner, ADMIN_PASSWORD in .env)'
    ;;
  run) docker compose exec -T collector php /lab/collect.php ;;
  check) docker compose exec -T collector php /lab/check.php ;;
  status) docker compose --profile synthetic ps; docker compose logs --tail 5 collector ;;
  stop) docker compose --profile synthetic stop ;;
  *) exit 2 ;;
esac
