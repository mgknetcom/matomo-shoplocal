#!/bin/bash
set -eu
cd "$(dirname "$0")"
if ! test -f MatomoHide/plugin.json; then
    git submodule update --init MatomoHide
fi
if ! test -f .env; then
    db_password=$(openssl rand -hex 20)
    admin_password=$(openssl rand -hex 18)
    (umask 077; set -C; printf 'DB_PASSWORD=%s\nADMIN_PASSWORD=Aa9%s\n' "$db_password" "$admin_password" > .env)
fi
docker compose up -d --wait --wait-timeout 120 db app
docker compose up --no-deps --force-recreate --exit-code-from provision provision
if [ "${1:-}" = --test ]; then
    bash smoke.sh
fi
