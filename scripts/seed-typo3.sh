#!/usr/bin/env bash
set -euo pipefail

docker compose exec -T -u www-data web bash -euc '
  mkdir -p public/fileadmin/ma_lighting/images public/fileadmin/ma_lighting/downloads var/log var/cache
  php scripts/seed-data.php "$@"
  vendor/bin/typo3 extension:setup
  vendor/bin/typo3 cache:flush
' -- "$@"
