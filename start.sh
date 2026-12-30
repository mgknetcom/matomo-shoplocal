#!/bin/bash
set -eu
if ! test -f .env; then
    (umask 077; printf 'DB_PASSWORD=%s\nADMIN_PASSWORD=Aa9%s\n' "$(openssl rand -hex 20)" "$(openssl rand -hex 18)" > .env)
fi
docker compose up -d --wait
if ! docker compose exec -T app test -s config/config.ini.php; then
    curl -fsSL --retry 20 --retry-all-errors --retry-delay 2 http://127.0.0.1:${SHOPLOCAL_LAB_PORT:-18766}/ >/dev/null
    bash install.sh
fi
bash deploy-pilot.sh
