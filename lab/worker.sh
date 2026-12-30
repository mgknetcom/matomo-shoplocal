#!/bin/sh
set -eu
test -f config/.shoplocal-synthetic
rm -f /tmp/collected
while true; do
    php /lab/collect.php
    touch /tmp/collected
    sleep 3600
done
