#!/usr/bin/env bash
set -euo pipefail

docker compose exec -T -u www-data web bash -euc '
  mkdir -p public/fileadmin/ma_lighting/images public/fileadmin/ma_lighting/scraped public/fileadmin/ma_lighting/downloads var/log var/cache
  rm -rf var/cache/code/core/* var/cache/data/content_blocks*
  php scripts/seed-data.php "$@"
  vendor/bin/typo3 extension:setup
  vendor/bin/typo3 cache:flush
' -- "$@"
