# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added
- **2026-12-05 · `feat` — MA Lighting TYPO3 v13.4 LTS bilingual multi-template theme (`0.1.0` pre-release):**
  - Built a local Docker Compose runtime (PHP 8.3 Apache + MariaDB 10.11) paired with an isolated Composer site package (`packages/ma_lighting_theme/`, Site Set `ma-lighting/theme`) targeting TYPO3 `13.4.40`, `friendsoftypo3/content-blocks` `1.6.5`, `georgringer/news` `13.0.2`, and `praetorius/vite-asset-collector` `2.0.1`.
  - Configured Vite 6 + `vite-plugin-typo3` (`resolve.preserveSymlinks: true` so Composer path-repo symlinks match `EXT:` manifest keys), Tailwind CSS v4 `@theme` Vantage tokens, `@layer base` `@media (scripting: none)` fallback for no-JS console panels, self-hosted `@fontsource` fonts (`Saira`, `Geologica`, `Reddit Mono`), and inline SVG partials (`Partials/Page/Icon.html`) with zero external CDN requests.
  - Implemented bilingual EN (`/`, `x-default`) and DE (`/de/`) routing with strict page enforcement (`TCAdefaults.pages.l18n_cfg = 2`), connected DE content localization (`l18n_parent`/`l10n_source`), and site `fallbackType: fallback` so untranslated `ext:news` articles and FAL downloads resolve to EN.
  - Added 5 page templates (`Startseite`, `ProductDetail`, `Downloads`, `News`, `Legal`), 6 Content Blocks (`hero`, `console-comparator`, `network-specs`, `resource-grid`, `product-specs`, `downloads-collection` via `FilesProcessor`), `ext:news` List/Detail overrides + route enhancers, WAI-ARIA roving-tabindex console tabs (`consoleTabs.ts`), accessible mobile drawer (`mobileDrawer.ts`), idempotent EN/DE seeder (`scripts/seed-data.php`), 14 Vitest unit/security specs (92.3% branch coverage), and 41 Playwright E2E + axe WCAG 2.2 AA tests across desktop (`1280×900`) and mobile (`375×812`).
  - *Business value:* Delivers a runnable, DSGVO-compliant, accessible TYPO3 v13 theme package ready for backend content editing and drop-in Composer installation.
  - *Affected components:* `docker-compose.yml`, `docker/`, `composer.json`, `config/`, `package.json`, `vite.config.ts`, `packages/ma_lighting_theme/`, `scripts/seed-{typo3.sh,data.php}`, `tests/{unit,e2e}/`, `README.md`, `DECISIONS.md`, `.claude/PROJECT-PROFILE.md`.
- **2026-12-04 · `docs` — Project kickoff:** Seeded `.claude/PROJECT-PROFILE.md`, `README.md`, `CHANGELOG.md`, and `DECISIONS.md` from the Vantage Stage System design specification (`docs/ma_lighting_design_system.md`).
