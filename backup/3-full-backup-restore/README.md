# Option 3 — Full Exact Backup & Restore

Use this option to restore the **exact** state of the TYPO3 site: the MariaDB database (all pages, content edits, news, downloads, and backend records) plus all `public/fileadmin/` media files.

## Contents

- `typo3-database.sql.gz` — compressed MariaDB dump of the `typo3` database. Cache, session, log, and processed-file tables are included empty; TYPO3 refills them on first request.
- `fileadmin.tar.gz` — archive of `public/fileadmin/` (excluding regenerated `_processed_` thumbnails).
- `restore.sh` — one-command restore into the checkout it lives in.

The project source is the repository itself, so start from a clone.

## Prerequisites

- Docker Engine + Docker Compose v2
- Node.js (v20+) and `pnpm`
- Free local ports `8080` (site) and `8025` (Mailpit)

## Option A: One-Command Restore (Recommended)

```bash
git clone https://github.com/matis-dev/ma-light-play.git
cd ma-light-play
bash backup/3-full-backup-restore/restore.sh
```

The script asks for confirmation, then restores the media files, copies `.env.example` to `.env`, boots Docker, installs PHP/JS dependencies, builds Vite assets, imports `typo3-database.sql.gz`, and flushes TYPO3 caches. It stops with an error if MariaDB is not ready within 60 seconds.

> **Warning:** the import replaces the TYPO3 database of the checkout you run it in. Run it in a fresh clone, not in a working copy whose content you want to keep.

## Option B: Manual Restore (Step by Step)

Run from the root of a fresh clone:

1. Restore media files:
   ```bash
   tar -xzf backup/3-full-backup-restore/fileadmin.tar.gz
   ```
2. Boot Docker and install dependencies:
   ```bash
   cp .env.example .env
   docker compose up -d --build
   docker compose exec -T -u www-data web composer install --no-interaction
   pnpm install && pnpm build
   ```
3. Import the database dump and flush caches:
   ```bash
   gzip -dc backup/3-full-backup-restore/typo3-database.sql.gz | docker compose exec -T db sh -c 'mariadb -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
   docker compose exec -T -u www-data web vendor/bin/typo3 cache:flush
   ```
4. Open `http://localhost:8080/` (EN), `http://localhost:8080/de/` (DE), and `http://localhost:8025/` (Mailpit).

## Backend Login

The dump already contains a backend account. Log in at `http://localhost:8080/typo3` with the `TYPO3_ADMIN_USER` and `TYPO3_ADMIN_PASSWORD` values from `.env.example`.

Changing those values in `.env` does **not** change this login: the account comes from the dump. Change the password in the backend under *User settings* instead.

## About the Media Files

The photos in `public/fileadmin/ma_lighting/scraped/` were fetched from the public pages of malighting.com by `pnpm demo:scrape`, for this local demo only. All rights stay with MA Lighting. The SVG placeholders in `images/` and the text files in `downloads/` are demo content made for this project.
