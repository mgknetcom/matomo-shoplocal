#!/bin/bash
set -eu
. ./.env
jar=$(mktemp)
trap 'rm -f "$jar"' EXIT
step(){
  curl -fsSL -b "$jar" -c "$jar" "http://127.0.0.1:${SHOPLOCAL_LAB_PORT:-18766}/index.php?action=$1" "${@:2}"
}
step systemCheck >/dev/null
step databaseSetup -d "host=db&username=pilot&password=$DB_PASSWORD&dbname=matomo&tables_prefix=matomo_&adapter=MYSQLI&schema=Mariadb&submit=Next" >/dev/null
step setupSuperUser -d "login=owner&password=$ADMIN_PASSWORD&password_bis=$ADMIN_PASSWORD&email=owner@example.org&submit=Next" >/dev/null
step firstWebsiteSetup -d 'siteName=Pilot&url=https://shop.invalid&timezone=Europe/Sofia&ecommerce=1&submit=Next' >/dev/null
step 'finished&module=Installation&site_idSite=1&site_name=Pilot' -d 'anonymise_ip=1&submit=Continue' >/dev/null
docker compose exec -T app test -s config/config.ini.php
