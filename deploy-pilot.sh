#!/bin/bash
set -eu
# Only for this project's trusted, locally built package.
bash package.sh
version=$(python3 -c 'import json;print(json.load(open("ShopLocal/plugin.json"))["version"])')
docker compose exec -T app php -r 'if (!copy("php://stdin","/tmp/shoplocal-release.zip")) exit(1);
$z=new ZipArchive(); if ($z->open("/tmp/shoplocal-release.zip")!==true || !$z->extractTo("plugins")) exit(1);
$z->close(); unlink("/tmp/shoplocal-release.zip");' < "dist/ShopLocal-$version.zip"
docker compose exec -T --user www-data app php console core:update --yes
docker compose exec -T --user www-data app php console plugin:activate ShopLocal
