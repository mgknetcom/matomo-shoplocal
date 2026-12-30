#!/bin/bash
set -eu
version=$(python3 -c 'import json;print(json.load(open("ShopLocal/plugin.json"))["version"])')
mkdir -p dist
file="dist/ShopLocal-$version.zip"
zip -q -FS -r "$file" ShopLocal -i '*.php' '*/plugin.json' '*/LICENSE' '*/README.md' '*/lang/*.json' '*/templates/*.twig'
unzip -tq "$file"
