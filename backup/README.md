# MA Lighting TYPO3 — Backup & Sharing Options

Three ways to get the project running locally without deploying to a server. The repository itself is the project source; this folder only holds what the repository cannot: a prebuilt theme archive, the database dump, and the media files. **No `.env` secrets are included.**

| Folder | Best For | What's Inside |
| --- | --- | --- |
| [`1-theme-only/`](1-theme-only/README.md) | Someone who already has a TYPO3 v13 site | `ma_lighting_theme.tar.gz` — the standalone theme extension with compiled Vite assets. |
| [`2-seed-project/`](2-seed-project/README.md) | A fresh local copy built by the seed script | Step-by-step instructions: clone, Docker, `scripts/seed-typo3.sh`. |
| [`3-full-backup-restore/`](3-full-backup-restore/README.md) | An exact 1:1 copy of the current DB + media | `typo3-database.sql.gz`, `fileadmin.tar.gz`, and the one-command `restore.sh`. |

The initial designs and the design system the theme was built from are in [`design-reference/`](design-reference/README.md).
