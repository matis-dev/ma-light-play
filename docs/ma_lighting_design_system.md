---
name: "MA Lighting — Vantage Stage System"
description: "Dark-stage technical precision design system for MA Lighting, uniting MA's iconic red and obsidian hardware identity with Vantage's austere typographic clarity."
---

## Overview

MA Lighting — Vantage Stage System translates the precision of professional live-event and broadcast lighting control into a calm, architectural web experience. Designed for lighting designers, programmers, and rental houses evaluating **grandMA3** consoles and network infrastructure, the interface pairs deep obsidian stage surfaces with crisp tabular telemetry and restrained **MA Red** accents. The visual direction blends **High-Contrast Technical Minimalism** with **Vantage** editorial discipline: generous negative space, single-level navigation, and hardware-first hierarchy without decorative clutter.

## Colors

The palette preserves MA Lighting's signature **MA Red** (`#D91B1B`) and deep stage blacks (`#101419`), anchored by cool slate neutrals inspired by Vantage's technical surfaces. Color is used with restraint: surfaces step gently from `#0A0F13` to `#262A30`, while MA Red is reserved exclusively for primary actions, the `[M][A]` brand mark, and active selection states.

- **Primary & MA Red:** `#D91B1B` (`primary-container` / `ma-red`) carries primary CTAs and brand identity; `#FFB4AA` (`primary`) provides accessible inline red highlights on dark surfaces.
- **Surfaces:** `#101419` (`surface`) serves as the obsidian stage ground, stepping through `#181C21` (`surface-container-low`) and `#1C2025` (`surface-container`) to `#262A30` (`surface-container-high`).
- **Telemetry & Status:** `#A2C9FF` (`tertiary`) and `#F5A623` (`stage-amber`) indicate live DMX parameters, network status, and hardware specs without competing with MA Red.

```yaml
colors:
  ma-red: "#D91B1B"
  on-ma-red: "#FFFFFF"
  stage-amber: "#F5A623"
  on-stage-amber: "#181C21"
  primary: "#FFB4AA"
  on-primary: "#690003"
  primary-container: "#D91B1B"
  on-primary-container: "#FFFFFF"
  secondary: "#E0E2EA"
  on-secondary: "#181C21"
  secondary-container: "#2D3136"
  on-secondary-container: "#EEF1F8"
  tertiary: "#A2C9FF"
  on-tertiary: "#00315B"
  tertiary-container: "#004881"
  on-tertiary-container: "#EAF1FF"
  error: "#FFB4AB"
  on-error: "#690005"
  error-container: "#93000A"
  on-error-container: "#FFDAD6"
  background: "#101419"
  on-background: "#E0E2EA"
  surface: "#101419"
  surface-dim: "#0A0F13"
  surface-bright: "#36393F"
  surface-container-lowest: "#0A0F13"
  surface-container-low: "#181C21"
  surface-container: "#1C2025"
  surface-container-high: "#262A30"
  surface-container-highest: "#31353B"
  on-surface: "#E0E2EA"
  surface-variant: "#2D3136"
  on-surface-variant: "#A8ABB2"
  outline: "#74777E"
  outline-variant: "#2D3136"
  inverse-surface: "#E0E2EA"
  inverse-on-surface: "#181C21"
  inverse-primary: "#C0000D"
  shadow: "#000000"
  scrim: "#000000"
```

## Typography

A three-family technical pairing: **Saira** brings engineered geometric authority to display and section headlines, **Geologica** provides clean humanist legibility for German body copy and navigation, and **Reddit Mono** renders DMX channel counts, firmware versions, and hardware dimensions in `tabular-nums`.

```yaml
typography:
  display-lg:
    fontFamily: "Saira"
    fontSize: 56px
    fontWeight: 500
    lineHeight: 62px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Saira"
    fontSize: 32px
    fontWeight: 500
    lineHeight: 38px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Saira"
    fontSize: 36px
    fontWeight: 500
    lineHeight: 42px
    letterSpacing: -0.25px
  headline-lg-mobile:
    fontFamily: "Saira"
    fontSize: 26px
    fontWeight: 500
    lineHeight: 32px
    letterSpacing: -0.15px
  headline-md:
    fontFamily: "Saira"
    fontSize: 24px
    fontWeight: 500
    lineHeight: 30px
    letterSpacing: 0px
  title-lg:
    fontFamily: "Geologica"
    fontSize: 20px
    fontWeight: 500
    lineHeight: 28px
    letterSpacing: 0px
  title-md:
    fontFamily: "Geologica"
    fontSize: 16px
    fontWeight: 500
    lineHeight: 24px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Geologica"
    fontSize: 18px
    fontWeight: 400
    lineHeight: 28px
    letterSpacing: 0px
  body-md:
    fontFamily: "Geologica"
    fontSize: 15px
    fontWeight: 400
    lineHeight: 24px
    letterSpacing: 0px
  label-lg:
    fontFamily: "Geologica"
    fontSize: 14px
    fontWeight: 500
    lineHeight: 20px
    letterSpacing: 0px
  label-sm:
    fontFamily: "Geologica"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0px
  mono-md:
    fontFamily: "Reddit Mono"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 20px
    letterSpacing: 0px
```

## Layout & Spacing

Desktop layouts use a centered **1280px max-width 12-column grid** with `24px` gutters and generous `48px`–`64px` section rhythm; mobile layouts collapse to a single fluid column with `16px` page margins. Navigation is strictly **single-level** (maximum 5 primary destinations plus language switch and contact CTA), eliminating multi-tier dropdowns.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 64px
  page-margin: 24px
```

## Elevation & Depth

Hierarchy relies on **tonal surface layering** (`surface` → `surface-container-low` → `surface-container`) paired with crisp `1px` `outline-variant` (`#2D3136`) architectural hairlines rather than drop shadows or glassmorphism blurs. Interactive rows and console tabs highlight via subtle surface stepping (`surface-container-high`).

## Shapes

Precision-machined hardware geometry: tight `4px`–`8px` corner radii reflect anodized aluminum console chassis and rotary encoder bezels. Never use oversized pill cards.

```yaml
rounded:
  none: 0px
  sm: 4px
  DEFAULT: 6px
  md: 8px
  lg: 12px
  full: 9999px
```

## Motion & Micro-interaction

Motion is crisp and mechanical, mirroring motorized faders and tactile console keys. Interactive state transitions resolve in `120ms`; tab and console-spec switches transition opacity and transform in `200ms`. Honour `prefers-reduced-motion` and animate only `transform`, `opacity`, and color.

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  panel-switch:
    duration: 200ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
```

## Voice & Content Strategy

- **Tone of voice:** Authoritative, technical, and direct — written in natural German (`/de/`) for lighting professionals. Avoid marketing fluff ("Revolutionär", "Nahtlos"); lead with concrete capabilities, DMX parameter counts, and real productions.
- **Capitalisation:** Sentence case for headings, buttons, and navigation links (`grandMA3`, `Netzwerklösungen`, `Downloads`, `MA University`, `News`). Never use tracked all-caps eyebrows.
- **Button and action labels:** Action-oriented verb phrases (`grandMA3 entdecken`, `Software laden`, `Handbuch öffnen`, `Kontakt aufnehmen`).
- **Numbers & units:** European/German technical formatting with `tabular-nums` (`250.000 Parameter`, `15 Motorfader`, `2.048 DMX-Kanäle`).

## Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Tabs** → `@components/tabs.html` — `tabs-horizontal`, `tabs-with-icon`
- **Typography** → `@components/typography.html` — `typography-display`, `typography-body`, `typography-label`

## Do's and Don'ts

- **Do** keep the top navigation strictly single-level with 5 clear links, language toggle, and primary contact action.
- **Do** use `tabular-nums` (`font-mono` / `mono-md`) for all DMX, parameter, and hardware specification values.
- **Don't** use tracked uppercase eyebrow chips above headings, `01/02/03` decorative numbers, or `border-l-4` accent stripes.
- **Don't** nest cards inside cards; use `outline-variant` hairlines and tonal surface shifts to separate data rows.
