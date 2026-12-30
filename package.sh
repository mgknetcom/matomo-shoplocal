#!/bin/bash
set -eu
plugin=${1:-ShopLocal}
case "$plugin" in ShopLocal|MatomoHide) ;; *) exit 2 ;; esac
version=$(python3 -c 'import json,sys;print(json.load(open(sys.argv[1]))["version"])' "$plugin/plugin.json")
mkdir -p dist
file="dist/$plugin-$version.zip"
zip -q -FS -r "$file" "$plugin" -i '*.php' '*/plugin.json' '*/LICENSE' '*/README.md' '*/lang/*.json' '*/templates/*.twig' -x '*/tests/*'
unzip -tq "$file"
# Fail if anything outside the plugin, development aids or private data reach the archive.
bad=$(unzip -Z1 "$file" | grep -vE "^$plugin/" || true)
bad+=$(unzip -Z1 "$file" | grep -E '(^|/)(tests|\.agents|\.github|vendor|node_modules)/|(^|/)(\.env|AGENTS\.md|CLAUDE\.md)|\.(sql|csv|zip)$' || true)
if [ -n "$bad" ]; then
    printf 'Unexpected files in %s:\n%s\n' "$file" "$bad" >&2
    exit 1
fi
echo "OK: $file ($(unzip -Z1 "$file" | wc -l | tr -d ' ') files)"
