#!/bin/bash
set -eu
cd "$(dirname "$0")"
if docker compose exec -T app test -f config/.shoplocal-synthetic; then
    echo 'Run smoke tests against the separate smoke instance.' >&2
    exit 1
fi
# Synthetic development site only.
import_rows() {
    docker compose exec -T --user www-data app php console shoplocal:import 1
}
for pass in 1 2; do
    echo '[["2026-12-14","X","EUR",1,2200]]' | import_rows
done
if echo '[["2026-12-14","X","EUR",1,999],["2026-02-30","Y","EUR",2,123]]' | import_rows >/dev/null 2>&1; then
    echo 'Invalid batch accepted' >&2
    exit 1
fi
echo '{"day":"2026-12-15","status":"complete","rows":[["2026-12-15","X","EUR",1,500]]}' | import_rows
echo '{"day":"2026-12-15","status":"complete","rows":[]}' | import_rows
echo '[["2026-12-16","X","EUR",2,8150]]' | import_rows
echo '{"day":"2026-12-16","status":"failed","rows":[]}' | import_rows
docker compose exec -T --user www-data app php -d display_errors=1 < tests/clarity.php
docker compose exec -T --user www-data app php -d display_errors=1 < tests/shopify.php
shopify_day() {
    docker compose exec -T --user www-data app php console shoplocal:shopify 1 2024-01-08
}
for pass in 1 2; do
    shopify_day < tests/shopify.csv
done
if (cat tests/shopify.csv; tail -1 tests/shopify.csv) | shopify_day >/dev/null 2>&1; then
    echo 'Duplicate Shopify line accepted' >&2
    exit 1
fi
if echo '[["2024-01-08","X","EUR",1,900]]' | import_rows >/dev/null 2>&1; then
    echo 'Overlapping JSON accepted' >&2
    exit 1
fi
docker compose exec -T --user www-data app php -d display_errors=1 < tests/settings.php
for day in 09 10 11 12 13 14; do
    (head -1 tests/shopify.csv; echo "2024-01-$day,3$day,4$day,X,100,EUR,100,0,0") |
        docker compose exec -T --user www-data app php console shoplocal:shopify 1 "2024-01-$day"
done
for source in ga4 gsc meta googleads; do
    for pass in 1 2; do
        docker compose exec -T --user www-data app php console shoplocal:report 1 "$source" 2024-01-08 < "tests/$source.json"
    done
    if echo '{"rows":[]}' | docker compose exec -T --user www-data app php console shoplocal:report 1 "$source" 2024-01-08 >/dev/null 2>&1; then
        exit 1
    fi
done
cost_day() {
    docker compose exec -T --user www-data app php console shoplocal:costs 1 2024-01-08
}
cost_day < tests/costs.csv
cost_day < tests/costs.csv
if sed 's/,EUR,/,USD,/' tests/costs.csv | cost_day >/dev/null 2>&1; then
    echo 'Accepted mismatched cost currency' >&2
    exit 1
fi
docker compose exec -T --user www-data app php console shoplocal:shopify 1 2024-01-18 < tests/baskets.csv
for pass in 1 2; do
    docker compose exec -T --user www-data app php console shoplocal:inventory 1 < tests/inventory.csv
    docker compose exec -T --user www-data app php console shoplocal:journey 1 < tests/journey.json
done
for pass in 1 2; do
    docker compose exec -T --user www-data app php console shoplocal:customers 1 < tests/customers.csv
done
"${PYTHON:-python3}" check_widget.py
docker compose exec -T --user www-data app php -d display_errors=1 < tests/site-access.php
docker compose exec -T --user www-data app php -d display_errors=1 < tests/premium-sections.php
for source in meta googleads; do
    if docker compose exec -T --user www-data app php console shoplocal:report 1 "$source" 2024-01-09 < "tests/$source.json" >/dev/null 2>&1; then
        echo 'Accepted a mismatched advertising date' >&2
        exit 1
    fi
done
sed 's/,500$/,400/' tests/shopify.csv | shopify_day
docker compose exec -T --user www-data app php -d display_errors=1 < tests/revised.php
shopify_day < tests/shopify.csv
docker compose exec -T --user www-data app php -d display_errors=1 < tests/monitor.php
docker compose exec -T --user www-data app php console shoplocal:shopify 1 2023-01-01 --empty
if docker compose exec -T --user www-data app php console shoplocal:shopify 1 2024-01-08 --empty >/dev/null 2>&1; then
    echo 'Populated sales date incorrectly cleared'
    exit 1
fi
for task in syncCatalog syncObservations syncClarity syncShopify syncReports syncFiles refreshAlerts; do
    docker compose exec -T --user www-data app php console scheduled-tasks:run "Piwik\Plugins\ShopLocal\Tasks.$task"
done
docker compose exec -T --user www-data app php console shoplocal:collect 1
docker compose exec -T --user www-data app php -d display_errors=1 < tests/collection.php
docker compose exec -T --user www-data app php -d display_errors=1 < tests/observations.php
docker compose exec -T --user www-data app php -d display_errors=1 < tests/ga-details.php
docker compose exec -T --user www-data app php -d display_errors=1 < tests/details.php
"${PYTHON:-python3}" - <<'PY' | docker compose exec -T --user www-data app php -d display_errors=1 -r "$(tail -n +2 tests/local-feed.php)"
import json, pathlib
data={name:pathlib.Path('tests/'+name+('.json' if name=='journey' else '.csv')).read_text() for name in ['journey','inventory','customers','costs']}
data['inventory']='\n'.join(line for line in data['inventory'].splitlines() if line.startswith(('day,','2024-01-08,')))+'\n'
print(json.dumps(data))
PY
docker compose exec -T --user www-data app php -d display_errors=1 < tests/token.php
