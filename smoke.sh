#!/bin/bash
set -eu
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
echo '{"day":"2026-12-16","status":"failed","rows":[]}' | import_rows
python3 check_widget.py
docker compose exec -T --user www-data app php -d display_errors=1 < tests/clarity.php
