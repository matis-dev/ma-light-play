#!/usr/bin/env bash
set -euo pipefail

# Restores the exact MA Lighting TYPO3 state (fileadmin media + MariaDB dump)
# into the checkout this script lives in. Run it from a fresh clone.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(cd "${SCRIPT_DIR}/../.." && pwd)"
cd "${PROJECT_DIR}"

echo "This replaces the TYPO3 database and public/fileadmin/ of: ${PROJECT_DIR}"
read -r -p "Continue? [y/N] " answer
[[ "${answer}" =~ ^[Yy]$ ]] || { echo "Aborted."; exit 1; }

echo "==> 1/6 Restoring public/fileadmin media files"
tar -xzf "${SCRIPT_DIR}/fileadmin.tar.gz" -C "${PROJECT_DIR}"

echo "==> 2/6 Preparing .env from .env.example"
if [ ! -f .env ]; then
  cp .env.example .env
fi

echo "==> 3/6 Starting Docker Compose services"
docker compose up -d --build

echo "==> 4/6 Waiting for MariaDB to become ready"
db_ready=false
for _ in $(seq 1 30); do
  if docker compose exec -T db sh -c 'mariadb -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" -e "SELECT 1" "$MARIADB_DATABASE"' >/dev/null 2>&1; then
    db_ready=true
    break
  fi
  sleep 2
done
if [ "${db_ready}" != true ]; then
  echo "MariaDB did not become ready within 60 seconds. Check: docker compose logs db" >&2
  exit 1
fi

echo "==> 5/6 Installing PHP & frontend dependencies and building Vite assets"
docker compose exec -T -u www-data web composer install --no-interaction
pnpm install
pnpm build

echo "==> 6/6 Importing MariaDB database dump and flushing TYPO3 caches"
gzip -dc "${SCRIPT_DIR}/typo3-database.sql.gz" | docker compose exec -T db sh -c 'mariadb -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
docker compose exec -T -u www-data web vendor/bin/typo3 cache:flush

echo ""
echo "Done! Open the restored site at:"
echo "  EN:      http://localhost:8080/"
echo "  DE:      http://localhost:8080/de/"
echo "  Backend: http://localhost:8080/typo3 (TYPO3_ADMIN_USER / TYPO3_ADMIN_PASSWORD from .env.example)"
echo "  Mailpit: http://localhost:8025/"
