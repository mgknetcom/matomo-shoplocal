#!/bin/sh
set -eu
test -f config/.shoplocal-synthetic
rm -f /tmp/collected
while true; do
    if [ ! -s plugins/ShopLocal/plugin.json ] || [ ! -s plugins/ShopLocal/ShopLocal.php ]; then
        mkdir -p plugins/ShopLocal
        cp -R /plugin/. plugins/ShopLocal/
        php console core:update --yes
    fi
    php console plugin:activate ShopLocal
    php /lab/collect.php
    touch /tmp/collected
    sleep 3600
done
