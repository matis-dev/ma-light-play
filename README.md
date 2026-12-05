# MA Lighting — TYPO3 v13 Theme

**Status:** `0.1.0` pre-release.

A bilingual **TYPO3 v13.4 LTS** site package (`packages/ma_lighting_theme/`) implementing the *MA Lighting — Vantage Stage System* redesign with **Vite**, **Tailwind CSS v4**, **TypeScript**, and **pnpm**, running in **Docker Compose** (PHP 8.3 + Apache + MariaDB 10.11).

## Who This Is For

- **TYPO3 integrators and frontend developers** building and maintaining the MA Lighting website theme.
- **TYPO3 backend editors** authoring bilingual (`EN` `/` + `DE` `/de/`) pages, console specs, FAL downloads, and `georgringer/news` stories without touching code.

## Prerequisites

- **Docker Engine** with **Docker Compose v2** (PHP 8.3, Composer 2, and MariaDB 10.11 run inside containers — host PHP is not required; defined in [docker-compose.yml](docker-compose.yml)).
- **Node.js** (tested on `v24.21.0`) and **pnpm** (`10.33.2` per [package.json](package.json)).
- Ports `8080` (web) and `5173` (Vite dev) available on localhost, or override `APP_PORT` / `VITE_PORT` in `.env` (see [.env.example](.env.example)).

## Run Locally

1. Copy the environment placeholder template (replace local passwords/keys as needed):
   ```bash
   cp .env.example .env
   ```
2. Start TYPO3 (PHP 8.3 Apache) and MariaDB 10.11:
   ```bash
   docker compose up -d --build
   ```
3. Install PHP dependencies inside Docker and frontend dependencies on host:
   ```bash
   docker compose exec -T -u www-data web composer install --no-interaction
   pnpm install
   ```
4. Build production Vite assets (self-hosted fonts + Tailwind CSS + TypeScript) and seed EN + DE pages/records:
   ```bash
   pnpm build
   bash scripts/seed-typo3.sh
   ```
   *(Optional — populate live demo photography, EN/DE news, and grandMA3 specs from `malighting.com` into gitignored local FAL storage before seeding; falls back automatically to the committed SVG placeholders if skipped):*
   ```bash
   pnpm demo:scrape
   bash scripts/seed-typo3.sh
   ```
5. Open the running site:
   - English (default): `http://localhost:8080/`
   - Deutsch: `http://localhost:8080/de/`
   - Subpage templates: `/grandma3`, `/downloads`, `/news`, `/imprint` (and `/de/grandma3`, `/de/downloads`, `/de/news`, `/de/impressum`)

## Quality Gates

```bash
pnpm lint                                                     # Biome check
pnpm typecheck                                                # TypeScript strict check
pnpm test                                                     # Vitest unit + security tests + coverage
pnpm build                                                    # Vite production manifest & self-hosted font bundle
docker compose exec -T -u www-data web composer validate --strict
pnpm test:e2e                                                 # Playwright desktop + mobile E2E & axe WCAG 2.2 AA
pnpm audit --prod && docker compose exec -T -u www-data web composer audit
```

## Architecture Highlights

- **Isolated Site Package:** `packages/ma_lighting_theme/` (Composer `typo3-cms-extension`, TYPO3 v13 Site Set `ma-lighting/theme`).
- **6 Content Blocks (`friendsoftypo3/content-blocks`):** `hero`, `console-comparator`, `network-specs`, `resource-grid`, `product-specs`, `downloads-collection`.
- **5 Page Templates:** `Startseite` (`split-column`), `ProductDetail` (`spec-sheet`), `Downloads` (`table-with-inspector`), `News` (`broadsheet` + `georgringer/news` overrides), `Legal` (`document-with-sticky-rail`).
- **DSGVO/GDPR-Clean Assets:** Self-hosted `@fontsource` fonts (`Saira`, `Geologica`, `Reddit Mono`), inline SVG icons, and local FAL placeholders — zero external CDN calls.
- **Bilingual Routing:** EN at `/` (`x-default`) and DE at `/de/`, strict page translation (`l18n_cfg = 2`) with EN fallback on `ext:news` and FAL downloads.

## Reference Docs

- [Design System — Vantage Stage System](docs/ma_lighting_design_system.md)
- [Architecture & Product Decisions](DECISIONS.md)
- [Changelog](CHANGELOG.md)
- [Project Profile](.claude/PROJECT-PROFILE.md)
