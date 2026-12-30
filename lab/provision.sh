#!/bin/sh
set -eu

step() {
    action=$1
    shift
    curl -fsSL --noproxy '*' --max-time 60 -b "$jar" -c "$jar" \
        --connect-to "127.0.0.1:$SHOPLOCAL_LAB_PORT:127.0.0.1:80" \
        "http://127.0.0.1:$SHOPLOCAL_LAB_PORT/index.php?action=$action" "$@" >/dev/null
}

installed() {
    php -r '$config = @parse_ini_file("config/config.ini.php", true);
        exit(!empty($config["database"]["username"]) && empty($config["General"]["installation_in_progress"]) ? 0 : 1);'
}

if ! installed; then
    echo 'Installing Matomo'
    jar=$(mktemp)
    trap 'rm -f "$jar"' EXIT
    step systemCheck
    step databaseSetup -d 'host=db&username=pilot&dbname=matomo&tables_prefix=matomo_&adapter=MYSQLI&schema=Mariadb&submit=Next' \
        --data-urlencode "password=$DB_PASSWORD"
    step setupSuperUser -d 'login=owner&email=owner@example.org&submit=Next' \
        --data-urlencode "password=$ADMIN_PASSWORD" --data-urlencode "password_bis=$ADMIN_PASSWORD"
    step firstWebsiteSetup -d 'siteName=Pilot&url=https://shop.invalid&timezone=Europe/Sofia&ecommerce=1&submit=Next'
    step 'finished&module=Installation&site_idSite=1&site_name=Pilot' -d 'anonymise_ip=1&submit=Continue'
    if ! installed; then
        echo 'Matomo did not finish installation.' >&2
        exit 1
    fi
fi

mkdir -p plugins/ShopLocal
cp -R /plugin/. plugins/ShopLocal/
chown -R www-data:www-data plugins/ShopLocal
mkdir -p plugins/MatomoHide
cp -R /hide-premium/. plugins/MatomoHide/
chown -R www-data:www-data plugins/MatomoHide
runuser -u www-data -- php console core:update --yes
runuser -u www-data -- php console plugin:activate ShopLocal
runuser -u www-data -- php console plugin:activate MatomoHide
