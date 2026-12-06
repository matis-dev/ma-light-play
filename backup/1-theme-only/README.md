# Option 1 — Standalone TYPO3 v13 Theme (`ma_lighting_theme`)

This folder contains the isolated **MA Lighting — Vantage Stage System** TYPO3 v13.4 LTS site package (`ma-lighting/ma-lighting-theme`), including pre-built Vite production assets (`Resources/Public/Vite/`), self-hosted fonts, Tailwind CSS, TypeScript, page templates, and all 7 Content Blocks.

## Contents

- `ma_lighting_theme.tar.gz` — the TYPO3 extension folder `ma_lighting_theme/`, including the compiled `Resources/Public/Vite/` assets, so no Node.js build is needed in the target project.
- The reference site configuration (Site Set `ma-lighting/theme`, EN/DE routing) is in the repository at [`config/sites/ma-lighting/config.yaml`](../../config/sites/ma-lighting/config.yaml).

## Requirements (Target TYPO3 Project)

- PHP `^8.2`
- TYPO3 `^13.4` (`typo3/cms-core`, `typo3/cms-fluid-styled-content`, `typo3/cms-form`)
- Composer extensions:
  - `friendsoftypo3/content-blocks:^1.1`
  - `georgringer/news:^12.3 || ^13.0`
  - `praetorius/vite-asset-collector:^1.10 || ^2.0`

## Installation in an Existing TYPO3 v13 Project

1. Extract the archive into your project's `packages/` directory:
   ```bash
   tar -xzf ma_lighting_theme.tar.gz -C /path/to/your-project/packages
   ```
2. Add the local path repository to your root `composer.json` if not already present:
   ```json
   "repositories": [
     {
       "type": "path",
       "url": "packages/*",
       "options": { "symlink": true }
     }
   ]
   ```
3. Require the theme via Composer:
   ```bash
   composer require ma-lighting/ma-lighting-theme:@dev
   ```
4. Enable the Site Set `ma-lighting/theme` in your TYPO3 site configuration (see [`config/sites/ma-lighting/config.yaml`](../../config/sites/ma-lighting/config.yaml) for the full EN + DE setup):
   ```yaml
   dependencies:
     - ma-lighting/theme
   ```
5. Update database schema (for Content Blocks fields) and flush caches:
   ```bash
   vendor/bin/typo3 extension:setup
   vendor/bin/typo3 cache:flush
   ```

> **Note:** Installing the theme alone gives you all styles, layouts, and Content Blocks, **not** the demo pages or records. If you want the complete demo pages as well, use `2-seed-project/` or `3-full-backup-restore/`.

## Rebuilding the Archive

The archive is a snapshot. After changing the theme, rebuild it from the repository root:

```bash
pnpm build
tar -czf backup/1-theme-only/ma_lighting_theme.tar.gz -C packages ma_lighting_theme
```
