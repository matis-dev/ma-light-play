# Project Profile

> Progressive lookup table — each skill fills its own section on first use.

## Identity

- **Project:** `MA Lighting TYPO3 Theme` — bilingual TYPO3 v13.4 LTS site package implementing the *MA Lighting — Vantage Stage System* redesign.
- **Stack:** `TYPO3 v13.4.40 LTS (PHP 8.3, Fluid, Site Sets, friendsoftypo3/content-blocks 1.6.5, georgringer/news 13.0.2, praetorius/vite-asset-collector 2.0.1) + Vite 6 + Tailwind CSS v4 + TypeScript 5.9 + Docker Compose (PHP 8.3 Apache + MariaDB 10.11)`
- **Package manager:** `pnpm` (frontend, v10.33.2 / Node v24.21.0) + `composer` (inside Docker PHP container)
- **Repo shape:** `Full TYPO3 Composer root project with isolated reusable Site Package at packages/ma_lighting_theme/`

## Commands (role → the command this project actually uses)

| Role | Command | Notes |
|---|---|---|
| `<lint>` | `pnpm lint && docker compose exec -T -u www-data web composer validate --strict` | Biome TS/test check + root Composer strict validation |
| `<format>` | `pnpm format` | Biome formatter |
| `<typecheck>` | `pnpm typecheck` | `tsc --noEmit` |
| `<test>` | `pnpm test` | Vitest + jsdom + v8 coverage (90% threshold) |
| `<build>` | `pnpm build` | Vite production bundle + manifest at `packages/ma_lighting_theme/Resources/Public/Vite/.vite/manifest.json` |
| `<e2e>` | `pnpm test:e2e` | Playwright desktop (`1280×900`) & mobile (`375×812`) against `http://localhost:8080` |
| `<visual>` | `n-a` | No golden screenshot baselines committed yet |
| `<a11y>` | `pnpm exec playwright test tests/e2e/a11y.spec.ts` | `@axe-core/playwright` (`wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`) across all 6 templates in EN & DE plus the support form error state |
| `<audit>` | `pnpm audit --prod && docker compose exec -T -u www-data web composer audit` | Frontend + PHP dependency advisories |
| `<run>` | `docker compose up -d && bash scripts/seed-typo3.sh` | Serves EN at `http://localhost:8080/` and DE at `http://localhost:8080/de/` |

**Gate order:** `<lint> → <typecheck> → <test> → <build> → <e2e> → <a11y> → <audit>`

**Golden / snapshot update command (USER-ONLY — never run by a skill):** `pnpm exec playwright test --update-snapshots`
**Report location for failed visual diffs:** `playwright-report/`

## Conventions

- **Design system / UI vocabulary:** *MA Lighting — Vantage Stage System* (`docs/ma_lighting_design_system.md`); desktop/mobile reference prototypes in `docs/ma_lighting_startseite_desktop/code.html` and `docs/ma_lighting_startseite_mobile/code.html`.
- **Styling:** `Tailwind CSS v4` (`@theme` tokens in `packages/ma_lighting_theme/Resources/Private/Styles/Styles.entry.css`) bundled via `Vite` (`vite-plugin-typo3` + `praetorius/vite-asset-collector`); self-hosted `@fontsource` fonts and inline SVG icons (`Partials/Page/Icon.html`).
- **State / data layer:** TYPO3 v13.4 LTS Site Set (`ma-lighting/theme`), `friendsoftypo3/content-blocks` YAML elements, `georgringer/news` (`tx_news`), TYPO3 FAL & File Collections (`FilesProcessor`).
- **Localized?** `yes — locales: en (default at /, x-default), de (/de/); TYPO3 Site Config (fallbackType: fallback + TCAdefaults.pages.l18n_cfg = 2 for strict pages) + XLIFF (packages/ma_lighting_theme/Resources/Private/Language/)`
- **Test layers in use:** `unit: Vitest + jsdom (v8 coverage) | e2e: Playwright (desktop-chrome + mobile-chrome) | a11y: @axe-core/playwright (wcag22aa) + keyboard walks | static: Biome + tsc + composer validate`
- **Test file placement:** `tests/unit/*.spec.ts` and `tests/e2e/*.spec.ts`
- **Coverage bar:** `>= 90% lines, functions, and branches on TypeScript interactive modules`

## Design

- **Does this project have a UI?** `yes`
- **Direction brief:**
  ```text
  /* direction
  surface:   MA Lighting Startseite & multi-template TYPO3 theme · mode: Persuade / Operate / Read
  visitor:   lighting designer, programmer, or rental house evaluating grandMA3 consoles & grabbing software/specs · task: compare console models and access software/datasheets
  world:     anodized aluminum console chassis, motorized faders, 16-bit rotary encoders, 19-inch touring racks, stage blackouts
  inventory: real grandMA3 specs, Paderborn HQ, 2026 production stories from Stitch docs · pictures local SVG/FAL hardware placeholders ready for official MA photography · absent fabricated metrics/testimonials
  structure: split-column (Startseite) · spec-sheet (ProductDetail) · table-with-inspector (Downloads) · broadsheet (News) · document-with-sticky-rail (Legal) · divides: 1px outline-variant hairlines + surface stepping
  palette:   anchor MA Red (#D91B1B) · paper dark obsidian (#101419 → #262A30) · accent owns primary CTA, [M][A] mark, and active tab state
  type:      Saira (display/headline) / Geologica (body/UI) + Reddit Mono (tabular-nums telemetry) · tone: authoritative technical
  signature: interactive grandMA3 four-model system comparator with tabular hardware telemetry
  refuses:   tracked all-caps eyebrows · decorative 01/02/03 numbers · border-l-4 accent stripes · nested cards · drop shadows / glassmorphism · multi-tier nav dropdowns
  source:    docs/ma_lighting_design_system.md
  */
  ```
- **Structure family in use:** `split-column` (Startseite), `spec-sheet` (ProductDetail), `table-with-inspector` (Downloads), `broadsheet` (News), `document-with-sticky-rail` (Legal), `rail-and-canvas` (Support, pinned 24/7 hotline)
- **Palette:** `MA Red (#D91B1B) · dark stage (#101419 surface stepping to #262A30) · telemetry #A2C9FF and #F5A623`
- **Type pairing:** `Saira / Geologica / Reddit Mono · authoritative technical`
- **Signature-moment convention:** `Interactive grandMA3 four-console system comparator with tabular hardware telemetry`
- **Design tokens live in:** `packages/ma_lighting_theme/Resources/Private/Styles/Styles.entry.css` (mapped 1:1 from `docs/ma_lighting_design_system.md`)
- **Component vocabulary:** Fluid partials (`Partials/Page/{Header,Footer,LanguageSwitcher,Icon,SectionRail}.html`, `Partials/Content/LedgerRow.html`) + Content Blocks (`hero`, `console-comparator`, `network-specs`, `resource-grid`, `product-specs`, `downloads-collection`, `link-ledger`)
- **Themes shipped:** `dark`
- **Default visitor mode:** `Persuade` (Startseite, ProductDetail) / `Operate` (Comparator, Downloads) / `Read` (News, Legal)
- **Refuses:** `tracked all-caps eyebrows, decorative 01/02/03 numbers, border-l-4 accent stripes, nested cards, glassmorphism/drop shadows, multi-tier dropdown navigation`

## Security

- **Auth model:** `TYPO3 Backend authentication (admin/editor); public frontend requires no login in v1`
- **Authorization enforced at:** `TYPO3 Core backend/page access controls; one public POST endpoint: the Support request form (typo3/cms-form, anonymous, no frontend login). Contact links elsewhere stay tel:/mailto:`
- **Ownership check helper:** `n-a — no frontend user accounts in v1`
- **Secrets come from:** `local gitignored .env copied from .env.example; never committed`
- **Untrusted input enters at:** `TYPO3 Backend editor content rendered in Fluid (auto-escaped + RTE parseFunc, zero f:format.raw), ext:news route enhancers, FAL file downloads, Support request form POST + file upload (Resources/Private/Forms/SupportRequest.form.yaml: server-side validators, MIME allow-list, 15 MB cap, stateless honeypot; uploads land in non-public FAL storage uid 2 = var/form-uploads/, never public/ — Classes/Form/RequirePrivateUploadFolder.php refuses the submission if that folder is missing or public; no rate limiting; recipient is the RFC 2606 placeholder support@example.com)`
- **Standard tracked:** `OWASP Top 10:2025`
- **Audit gate:** `pnpm audit --prod && docker compose exec -T -u www-data web composer audit`
- **Accepted risks:** `Support form uploads have no rate limit and no retention cleanup (anonymous 15 MB POSTs accumulate in var/form-uploads/support/) — accepted for the local demo only; revisit before first deploy (deployment-architect)`

## Accessibility

- **Conformance target:** `WCAG 2.2 AA`
- **Legal or contractual driver:** `EU / German public-facing corporate web accessibility (BFSG / EN 301 549 alignment)`
- **A11y engine + rule tags:** `@axe-core/playwright` (`wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`)
- **Themes the scan must cover:** `dark`
- **Assistive tech actually tested with:** `keyboard-only traversal + Chromium axe-core (not screen-reader tested)`
- **Component patterns already solved:** `packages/ma_lighting_theme/Resources/Private/Extensions/Form/` (form field shell: visible label, aria-invalid + aria-describedby, always-present error element, focused error summary and confirmation, native elements only), `packages/ma_lighting_theme/Resources/Private/TypeScript/consoleTabs.ts` (WAI-ARIA roving-tabindex tabs + `@media (scripting: none)` fallback), `packages/ma_lighting_theme/Resources/Private/TypeScript/mobileDrawer.ts` (disclosure drawer with focus-in, Escape close, focus return), `Partials/Page/LanguageSwitcher.html` (semantic `<a href hreflang aria-current="page">`)
- **Known exemptions:** `none`

## Search Visibility

- **Is this project a public web property?** `yes`
- **Production origin:** `pending: first deploy`
- **Engine targets:** `assumed: Google AI Overviews/AI Mode + Perplexity (product-spec and reference queries); confirm before a measurement program`
- **Rendering mode per route type:** `server-rendered (TYPO3 Fluid HTML) — all route types verified by non-JS fetch 2026-12-06`
- **Crawl policy:** `TODO — /robots.txt allows all bots (only /typo3/ disallowed); retrieval-bot vs training-bot decision not made`
- **`robots.txt` / sitemap generated by:** robots.txt: static route in `config/sites/ma-lighting/config.yaml`; sitemap: `typo3/cms-seo` (Site Set `typo3/seo-sitemap`) at `/sitemap.xml` with `pages` + `news` (`NewsXmlSitemapDataProvider`) providers
- **Site origin:** `TYPO3_SITE_BASE` env → site `base`; all absolute URLs derive from it
- **Head metadata (description / Open Graph / JSON-LD):** description from page field (seeded); OG + `twitter:card` fallbacks in `setup.typoscript` `page.meta`, news detail owns its own; JSON-LD via `ma:jsonLd` (`Classes/ViewHelpers/JsonLdViewHelper.php`); share card `Resources/Public/Images/og-default.png`; guarded by `tests/e2e/seo.spec.ts`

## Distribution

- **Status:** `pending: deferred at kickoff (user skipped marketing/distribution)`

## Documentation Targets

| File | Path | Updated when |
|---|---|---|
| Changelog | `CHANGELOG.md` | every session (Rolling History) |
| Decisions | `DECISIONS.md` | a user decision in a question round — appended in the file's header format |
| README | `README.md` | setup/scripts/feature-list changes |

## Documentation Standards

- **Markup flavour:** `GFM`
- **Docs site / generator:** `none — docs live in the repo`
- **Docs build / link check command:** `n-a`
- **Primary readers, in order:** `integrators, frontend developers, backend editors`
- **Docstring convention on exported symbols:** `none — n-a the rest`
- **Generated reference?** `no`
- **Diagram convention:** `none yet`
- **Voice:** `direct, task-shaped imperative headings, factual technical tone — e.g. "Copy the environment placeholder template"`
- **Fixed terminology:** `site package = packages/ma_lighting_theme/ · Startseite = homepage (EN / & DE /de/)`
- **Deliberately undocumented:** `docs/stitch_ma_lighting_website_redesign.zip — archived upstream design export`

## Product Definition

- **Status:** `pending: product-architect if work is later formally sliced`

## Commit Convention

- **Enforced by:** `none` (adopted at kickoff / first commit)
- **Types allowed:** `feat, fix, docs, style, refactor, perf, test, chore, ci`
- **Subject case:** `lower-case` (first character after `<type>: ` is lowercase)
- **Header limit:** `72 chars`

## Deployment

- **Status:** `pending: deployment-architect before first deploy`
- **Versioning scheme:** `semver` (initial pre-release `0.1.0`); version appears in: `packages/ma_lighting_theme/composer.json`, `packages/ma_lighting_theme/ext_emconf.php`, `package.json`; released from: `git tags (vX.Y.Z)`

## Guardrails Specific to This Project

- **Do not touch:** `docs/stitch_ma_lighting_website_redesign.zip` (original design archive)
- **Deliberately held dependencies:** `none`
- **Known blind spots:**
  - `vite.config.ts must keep resolve.preserveSymlinks: true so Composer-symlinked path repo packages/ma_lighting_theme/ matches praetorius/vite-asset-collector EXT: lookup keys.`
  - `Content Blocks templates inherit partials via lib.contentBlock.partialRootPaths (not lib.contentElement.partialRootPaths).`
  - `Never place [hidden] { display: none !important; } inside @layer base — in CSS Cascade Layers, layered !important overrides unlayered rules like @media (scripting: none).`
  - `Stitch HTML prototypes contain temporary lh3.googleusercontent.com URLs and external font CDNs — guarded by tests/unit/templateSecurity.spec.ts.`
  - `Content Blocks caches compiled YAML TCA/SQL definitions in var/cache/; clear var/cache/ before running SchemaMigrator in scripts/seed-typo3.sh whenever a config.yaml field is added.`
  - `pnpm build replaces the hashed Vite CSS/JS, but TYPO3's page cache keeps linking the old file (404): run docker compose exec -T -u www-data web vendor/bin/typo3 cache:flush after <build> and before <e2e>/<a11y>, or every page renders unstyled and axe fails target-size on all routes.`
- **Security-sensitive sinks in this codebase:** `Fluid templates (zero f:format.raw; guarded by tests/unit/templateSecurity.spec.ts), Vite dev CORS (http://localhost:8080 only), local .env gitignored.`

## Recurring Propagation Sites

- **Form definition** → `packages/ma_lighting_theme/Resources/Private/Forms/SupportRequest.form.yaml` ↔ `Resources/Private/Language/Form/{,de.}locallang.xlf` (keys are element/finisher/validation-code based) ↔ `tests/e2e/support-form.spec.ts` ↔ `tests/unit/templateSecurity.spec.ts`; `privacyLinkPageUid: 9` ↔ the Privacy Policy page uid in `scripts/seed-data.php` (asserted by the privacy link `href` in `support-form.spec.ts`); `UploadGuardFixture.form.yaml` ↔ hidden fixture page uid 21 `/e2e-upload-guard` ↔ `Classes/Form/RequirePrivateUploadFolder.php`
- **Support page tree** → `scripts/seed-data.php` (uids 14–20 / DE 114–120, fixture uid 21) ↔ `config/sites/ma-lighting/settings.yaml` (`supportUid`, `contactUid`) ↔ `settings.definitions.yaml` ↔ `setup.typoscript` settings passthrough ↔ `Header.html` CTA
- **Design tokens** → `docs/ma_lighting_design_system.md` ↔ `packages/ma_lighting_theme/Resources/Private/Styles/Styles.entry.css`
- **Content Block schemas** → `packages/ma_lighting_theme/ContentBlocks/ContentElements/*/config.yaml` ↔ `templates/frontend.html` ↔ `scripts/seed-data.php`
- **Locale config** → `config/sites/ma-lighting/config.yaml` ↔ `packages/ma_lighting_theme/Resources/Private/Language/*.xlf` ↔ `scripts/seed-data.php`
- **EXT:form finisher text** → `packages/ma_lighting_theme/Resources/Private/Forms/*.form.yaml` finisher `options` (subject, message) ↔ `finisher.<Identifier>.<option>` trans-units in `Resources/Private/Language/Form/locallang.xlf` and `de.locallang.xlf` — the XLF wins at runtime, so a YAML-only edit changes nothing
- **Vite entrypoints** → `packages/ma_lighting_theme/Configuration/ViteEntrypoints.json` ↔ `vite.config.ts` ↔ `packages/ma_lighting_theme/Resources/Private/Layouts/Page/Default.html`

<!-- m-skills-fingerprint: 108838024 -->
