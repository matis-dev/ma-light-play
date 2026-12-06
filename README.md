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
   - Support section: `/support` (hub), `/support/online-manuals`, `/support/fixture-share`, `/support/contact`, `/support/request` — DE: `/de/support`, `/de/support/kontakt`, `/de/support/anfrage`
   - Footer pages: `/intellectual-property`, `/sitemap`
6. Read the mail the Support request form sends (a local catcher; nothing leaves your machine): `http://localhost:8025` (override the port with `MAILPIT_UI_PORT`). `docker-compose.yml` points TYPO3 at it through `TYPO3_MAIL_SMTP_SERVER=mailpit:1025`; set it to an empty value (`TYPO3_MAIL_SMTP_SERVER=` in `.env`) to fall back to `sendmail`.

### Support request form

- **Definition:** [SupportRequest.form.yaml](packages/ma_lighting_theme/Resources/Private/Forms/SupportRequest.form.yaml); labels and error texts live in `Resources/Private/Language/Form/` (EN + DE).
- **Recipient:** the demo sends to the placeholder `support@example.com`. To use a real address, open the form plugin on the *Support Request* page in the TYPO3 backend, enable *Override finisher settings*, and set the `EmailToReceiver` recipient. Never commit a real inbox.
- **Uploads:** attachments (pdf, txt, png, jpg, xml, gzip, zip, 7z; up to 15 MB) are stored in the non-public FAL storage uid 2 at `var/form-uploads/support/`, never in `public/`. They are kept until someone deletes them.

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
- **7 Content Blocks (`friendsoftypo3/content-blocks`):** `hero`, `console-comparator`, `network-specs`, `resource-grid`, `product-specs`, `downloads-collection`, `link-ledger`.
- **6 Page Templates:** `Startseite` (`split-column`), `ProductDetail` (`spec-sheet`), `Downloads` (`table-with-inspector`), `News` (`broadsheet` + `georgringer/news` overrides), `Legal` (`document-with-sticky-rail`), `Support` (`rail-and-canvas`, pinned 24/7 hotline).
- **Navigation:** single-level header of five links (grandMA3, Network, MA University, Support, News); Downloads, Online Manuals, Fixture Share, Contact & Hotline, and the Support request live in the Support section menu.
- **Support request form:** `typo3/cms-form` with theme partials that expose `aria-invalid`/`aria-describedby`, a focused error summary, and a stateless honeypot.
- **DSGVO/GDPR-Clean Assets:** Self-hosted `@fontsource` fonts (`Saira`, `Geologica`, `Reddit Mono`), inline SVG icons, and local FAL placeholders — zero external CDN calls.
- **Bilingual Routing:** EN at `/` (`x-default`) and DE at `/de/`, strict page translation (`l18n_cfg = 2`) with EN fallback on `ext:news` and FAL downloads.

## Reference Docs

- [Design System — Vantage Stage System](docs/ma_lighting_design_system.md)
- [Architecture & Product Decisions](DECISIONS.md)
- [Changelog](CHANGELOG.md)
- [Project Profile](.claude/PROJECT-PROFILE.md)
