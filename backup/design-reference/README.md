# Design Reference — Initial Designs & Design System

The design files the TYPO3 theme was built from. They are reference material, not part of the running site.

| File | What it is |
| --- | --- |
| [`design-system.md`](design-system.md) | The **MA Lighting — Vantage Stage System** spec: color tokens, the three-font type scale (Saira, Geologica, Reddit Mono), layout and spacing, shapes, motion, voice, and do's and don'ts. |
| [`homepage-desktop.html`](homepage-desktop.html) | Static mockup of the German home page (Startseite) at desktop width. |
| [`homepage-mobile.html`](homepage-mobile.html) | The same page at mobile width. |

## Viewing the Mockups

Open either HTML file directly in a browser. They load Tailwind, Google Fonts, and Material Symbols from CDNs, so they need an internet connection.

The mockup photos were hosted on `lh3.googleusercontent.com` and no longer load (the links return HTTP 403). Layout, colors, type, and copy still render; image areas stay empty.

## How They Map to the Theme

- The color tokens and fonts in `design-system.md` are the ones the theme uses in [`Styles.entry.css`](../../packages/ma_lighting_theme/Resources/Private/Styles/Styles.entry.css), for example `ma-red` `#D91B1B` and `surface` `#101419`.
- The home page mockups became the [`Startseite.html`](../../packages/ma_lighting_theme/Resources/Private/Templates/Page/Startseite.html) page template and its Content Blocks.
- The **Components** section of `design-system.md` refers to `components/*.html` sticker sheets. Those files are not included here.
