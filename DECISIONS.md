# Decisions

Why this project is built the way it is, including what was considered and rejected. The changelog records what shipped; this file records what was chosen.

## Adding an entry

- **Log a choice a person made**: a question put to the user and answered, or a call the team made. A detail an agent picked on its own is not an entry.
- **Append only**, in this shape:

  ```markdown
  ### YYYY-MM-DD — <the decision, as a statement>
  Why: <the reason, one or two lines>
  Rejected: <the alternatives, briefly — or "none considered">
  By: <skill or person> · revisit if: <the trigger that would reopen it | never>
  ```

- **Reversing one:** add a new entry with a `Supersedes: YYYY-MM-DD — <title>` line, and add one line, `Superseded by YYYY-MM-DD`, to the old entry. Change nothing else in it.
- **Check before appending.** A decision already logged is not logged twice.

## Entries

### 2026-12-04 — Build a TYPO3 CMS theme using Vite, Tailwind CSS, TypeScript, and pnpm
Why: The target platform is TYPO3 CMS (matching `malighting.com`) while using a modern frontend toolchain (`vite-plugin-typo3` + `praetorius/vite-asset-collector`) to implement the Vantage Stage System design tokens.
Rejected: Astro static site, Next.js App Router, Vite + React SPA, standalone plain HTML site.
By: user (`kickoff`) · revisit if: platform moves off TYPO3 CMS.

### 2026-12-04 — Use a full TYPO3 Composer project with Docker Compose and an isolated Site Package (`packages/ma_lighting_theme/`)
Why: Local machine has Docker, Node 24, and pnpm installed (no host PHP, Composer, or DDEV); Docker Compose allows running and verifying real TYPO3 Fluid rendering locally while keeping the theme cleanly exportable as a Composer package.
Rejected: Standalone site package extension without local TYPO3 runtime; DDEV-only setup requiring extra host installation; T3Planet's commercial T3Karma theme.
By: user (`kickoff`) · revisit if: team standardizes on DDEV or deploys theme exclusively from a separate Composer-only repository.

### 2026-12-04 — Target TYPO3 v13.4 LTS with Site Sets, Content Blocks, `georgringer/news`, and FAL File Collections
Why: Live `malighting.com` runs modern TYPO3 with `/_assets/` publishing and `tx_news` (`georgringer/news`); TYPO3 v13.4 LTS is the active LTS and pairs cleanly with declarative `friendsoftypo3/content-blocks` YAML and FAL File Collections without custom Extbase CRUD overhead.
Rejected: Native core TCA boilerplate without Content Blocks; TYPO3 v14 LTS; custom Extbase database models for products and downloads in v1.
By: user (`kickoff`) · revisit if: Downloads or Products require complex multi-facet database filtering or ERP/PIM sync.

### 2026-12-04 — Ship bilingual EN (`/`, default) and DE (`/de/`) in v1 with strict pages and fallback news/downloads
Why: Mirrors live `malighting.com` (`hreflang="en"` at `/`, `hreflang="de"` at `/de/`) while keeping the header language switcher functional from day one and avoiding dead links on untranslated news or download items.
Rejected: German-only v1; DE at root (`/`); strict translation hiding on news and downloads.
By: user (`kickoff`) · revisit if: marketing changes canonical locale routing or requires strict untranslated hiding across all record types.

### 2026-12-04 — Deliver full multi-template theme scope via a fast MVP-first phased plan
Why: Full v1 requires Startseite plus Product Detail, Downloads, News (`ext:news`), and Legal templates, while prioritizing fastest time to a runnable MVP (Stage 1: Docker TYPO3 + Vite/Tailwind/TS + Shell + Startseite; Stage 2: remaining templates on the verified shell).
Rejected: Startseite-only v1; shell-only v1; single-pass monolithic build delaying first live verification.
By: user (`kickoff`) · revisit if: MVP validation requires cutting subpage templates to v2.

### 2026-12-04 — Self-host fonts, use inline SVG icons, and store local placeholder FAL media
Why: Ensures DSGVO/GDPR compliance for a German/EU company site (zero runtime Google Fonts / Material Symbols CDN requests) and eliminates expiring `lh3.googleusercontent.com` URLs from the Stitch prototypes.
Rejected: External Google Fonts and Material Symbols CDN links; leaving image slots empty until official assets arrive.
By: user (`kickoff`) · revisit if: official MA Lighting brand assets and CDN/DAM policies replace local FAL placeholders.

### 2026-12-04 — Seed `README.md`, `CHANGELOG.md`, and `DECISIONS.md` at kickoff
Why: Establishes baseline project routing, Keep a Changelog history, and an append-only architecture decision log from day one.
Rejected: Skipping any of the three starter docs.
By: user (`kickoff`) · revisit if: never.

### 2026-12-05 — Adopt Conventional Commits (lower-case subject, ≤72 chars)
Why: Keeps git history consistent across TYPO3 PHP and TypeScript tooling without adding commitlint hooks before first commit.
Rejected: Sentence-case Conventional Commits; free-form commit messages.
By: user (`rolling-history`) · revisit if: commitlint or a CI commit-message check is introduced.

### 2026-12-05 — Track site package releases with SemVer cut from git tags (`vX.Y.Z`) starting at `0.1.0`
Why: Keeps `packages/ma_lighting_theme/composer.json`, `packages/ma_lighting_theme/ext_emconf.php`, and `package.json` synchronized per tagged release while staying at `0.1.0` for initial pre-release work.
Rejected: Unversioned `[Unreleased]`-only tracking (`n-a`).
By: user (`rolling-history`) · revisit if: deployment switches to date-based or CI build-number releases.

### 2026-12-05 — Scrape all demo slots (console/network/training photos, EN & DE news, and grandMA3 specs) from `malighting.com`
Why: Replaces SVG placeholders and synthetic demo copy with authentic MA Lighting photography, specs, and bilingual news articles for a realistic live demo while preserving the EN-only Story 3 fallback behavior.
Rejected: Images-only scraping; Startseite & News-only scraping.
By: user (`planning-architect`) · revisit if: official brand asset packages or a TYPO3 content export replace web scraping.

### 2026-12-05 — Store scraped demo content and images in gitignored local folders with automatic fallback to committed SVG placeholders
Why: Keeps third-party copyrighted MA Lighting photography out of git history and preserves offline/CI test determinism while allowing a repeatable one-command local scrape and seed workflow.
Rejected: Committing scraped JSON and images directly into the repository.
By: user (`planning-architect`) · revisit if: MA Lighting provides licensed media cleared for repository check-in.

### 2026-12-05 — Add per-console hardware photos to each Console Comparator tab (`console-comparator` Content Block)
Why: Lets visitors see each of the four grandMA3 hardware tiers (`full-size`, `light`, `compact XT`, `Processing Unit XL`) alongside its technical specs when switching tabs.
Rejected: Keeping the `console-comparator` schema text-only without per-model images.
By: user (`planning-architect`) · revisit if: comparator layout simplifies back to a pure telemetry spec table.

### 2026-12-05 — Use a stepped 5-level MA University progression ladder on Startseite and `/ma-university`
Why: Mirrors the official `malighting.com/ma-university/` "brick by brick" curriculum (`First steps` → `Essentials` → `User` → `Advanced` → `MA System Specialist`) plus the 4 learning channels, adapted to Vantage Stage System obsidian surfaces with an elevated MA Red hairline highlight on `MA System Specialist` and exact live syllabus topics (no `L1`–`L5` labels, no solid amber fill).
Rejected: Startseite-only ladder; `/ma-university`-only ladder; keeping `/ma-university` as a plain legal prose page; solid `#F5A623` yellow/amber card fill.
By: user (`design-architect`) · revisit if: MA University restructures its official training track levels.

### 2026-12-05 — Invert `[M][A]` brand mark letter colors across header and footer
Why: Pairs dark slate `M` (`surface-container-highest`) inside the MA Red square with MA Red `A` inside the dark slate square as exact color inverses.
Rejected: White letters on both squares; swapping tile backgrounds while keeping white letters.
By: user (`rolling-history`) · revisit if: official MA Lighting vector SVG mark replaces the CSS tile mark.

### 2026-12-06 — Swap Downloads for Support in the 5-link header; Downloads moves under Support and keeps `/downloads`
Why: Support was missing entirely versus live `malighting.com`; swapping keeps the design system's single-level, max-5 header rule while Support's sub-pages (Online Manuals, Fixture Share, Downloads, Contact & Hotline, Support request) are reached through a section rail.
Rejected: Support as a 6th header link (superseding the max-5 rule); live-style multi-tier dropdown menus.
By: user (`planning-architect`) · revisit if: a sixth section becomes primary or the design system lifts the single-level navigation rule.

### 2026-12-06 — Scope the first IA gap slice to the Support section plus Intellectual Property and Sitemap footer pages
Why: Fastest close of the largest gap (Support absent) with the cheap footer legal gaps; Unternehmen, product archive, per-product downloads, MA University and News sub-pages stay for later slices.
Rejected: Support + Unternehmen in one plan; the full live gap list in one plan.
By: user (`planning-architect`) · revisit if: a later slice is approved.

### 2026-12-06 — Mimic the live Support-Anfrage form (fields, file upload, honeypot, privacy consent) with the TYPO3 Form Framework
Why: User asked to mirror what the live page offers; the live form collects category, software version, serial, request text, an attachment (pdf/txt/png/jpg/xml/tar.gz, zip/7z, max 15 MB), contact details, country, callback wish and privacy consent, guarded by a honeypot.
Rejected: Phone/email-only contact page with no public form endpoint.
By: user (`planning-architect`) · revisit if: support moves to an external ticket system or the demo must stay free of public POST endpoints.

### 2026-12-06 — Accept no rate limit and no retention cleanup on Support form uploads for the local demo
Why: Review finding on anonymous 15 MB uploads that accumulate in `var/form-uploads/support/`; at local-demo load it is a defense-in-depth gap, so it is recorded as an accepted risk in the profile instead of building rate limiting and a cleanup job now.
Rejected: Rate limiting and a retention job in this slice.
By: user (`code-review-architect` fix batch) · revisit if: before first deploy (`deployment-architect`).
