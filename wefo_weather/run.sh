#!/bin/sh
# Starts the web server for the Home Assistant ingress panel (port 8099) and, optionally, the model-reliability job.
set -e
export WEFO_DATA_DIR=/data/wefo
export PHP_CLI_SERVER_WORKERS=4
mkdir -p "$WEFO_DATA_DIR"

opt() { php -r '$o = json_decode(@file_get_contents("/data/options.json"), true); $v = $o[$argv[1]] ?? ""; echo is_bool($v) ? ($v ? "true" : "false") : $v;' "$1"; }

if [ "$(opt reliability_job)" = "true" ]; then
  (
    sleep 120
    while true; do
      php -d memory_limit=512M /var/www/wefo/tools/verify-cron.php || true
      sleep 86400
    done
  ) &
fi

echo "WeFO Καιρός: listening on :8099"
exec php -d memory_limit=256M -d date.timezone=UTC -S 0.0.0.0:8099 -t /var/www/wefo /var/www/wefo/router.php
