#!/bin/bash
set -eu
plugin=${1:-ShopLocal}
case "$plugin" in ShopLocal|MatomoHide) ;; *) exit 2 ;; esac
version=$(python3 -c 'import json,sys;print(json.load(open(sys.argv[1]))["version"])' "$plugin/plugin.json")
mkdir -p dist
file="dist/$plugin-$version.zip"
zip -q -FS -r "$file" "$plugin" -i '*.php' '*/plugin.json' '*/LICENSE' '*/README.md' '*/lang/*.json' '*/templates/*.twig'
unzip -tq "$file"
