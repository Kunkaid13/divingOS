# divingOS — Style Guide

This documents the current design system — a deep-ocean, editorial identity applied across the whole app via one shared stylesheet (`public/assets/css/base.css`). It replaced the original plain-functional placeholder styling that carried the app through Stages 1–11; this is that GUI rework, not a further placeholder.

## Philosophy

- **One stylesheet, no exceptions.** Every page — public, authenticated, and the separate admin shell — links the same `base.css`. A module that needs a new visual pattern gets it added here, not invented inline.
- **Tokens, not literals.** Every color, radius, spacing, and font is a CSS custom property. No view hardcodes a hex code.
- **Restrained, with one real flourish.** This is a working logbook, not a marketing site — most pages stay quiet (cards, tables, forms). The landing page gets a genuine hero; the header gets a thin gradient "horizon line"; everything else earns its personality from typography and the instrument-readout treatment, not decoration.
- **The subject sets the palette and the type.** Deep-water teal and reef coral, not a generic SaaS blue. A serif built for editorial reading carries headings; a monospace face — the kind a dive computer's own display would use — is reserved for measured and computed numbers (depth, pressure, SAC, temperature, weather) so they read as instrument readouts, not incidental text.
- **Dark mode is automatic, not a feature.** The whole palette redefines under `@media (prefers-color-scheme: dark)`, following the OS/browser setting — no in-app toggle.

## Color

| Token | Light | Dark | Used for |
|---|---|---|---|
| `--color-bg` | `#eef5f6` | `#061318` | Page background — seafoam mist / abyssal navy |
| `--color-surface` | `#ffffff` | `#0e222b` | Cards, header, inputs, dropdowns |
| `--color-surface-alt` | `#f4fafb` | `#0a1b22` | Stat tiles, table row hover |
| `--color-border` | `#cfe1e6` | `#1e3844` | All hairline borders/dividers |
| `--color-text` | `#0b2530` | `#e7f3f5` | Primary text |
| `--color-text-muted` | `#527180` | `#8fb0ba` | Secondary text, labels, nav links |
| `--color-primary` | `#0a5a78` | `#4fc3e0` | Links, primary buttons, active nav, stat-tile values |
| `--color-primary-hover` | `#084a63` | `#6fd3ed` | Primary button hover |
| `--color-primary-light` | `#eaf4f7` | `#0f2c35` | Hover backgrounds (nav, dropdown items) |
| `--color-primary-contrast` | `#ffffff` | `#04141a` | Text on top of `--color-primary` |
| `--color-accent` | `#e2703a` | `#f0895a` | Reef coral — the horizon line, hero flow arrows; used sparingly |
| `--color-accent-light` | `#fdece2` | `#2c1912` | Reserved coral tint |
| `--color-success` / `-bg` | `#157a5c` / `#dff3ea` | `#3fcf8e` / `#103524` | "Active"/valid badges, success alerts |
| `--color-danger` / `-bg` | `#b23a2e` / `#fbe8e4` | `#e57474` / `#3a1c1c` | Delete actions, error alerts, "disabled" badges |
| `--color-warning` / `-bg` | `#a8720e` / `#fbf0dc` | `#e0b04b` / `#3a2f10` | Warning alerts |

Deep-water teal is the one interactive hue; coral is its counterpoint, deliberately rationed to two spots (the header's horizon line, the landing page's flow arrows) rather than scattered as a second accent everywhere.

## Typography

Three faces, each with one job — loaded from Google Fonts in both layouts:

```css
--font-display: "Fraunces", Georgia, "Times New Roman", serif;   /* headings */
--font-sans: "Source Sans 3", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; /* everything else */
--font-mono: "JetBrains Mono", ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace; /* instrument readouts */
```

- **Fraunces** (a warm, optical-size-aware serif) carries `h1`/`h2` — gives the app an editorial, field-journal character rather than a generic dashboard face. `h3` stays in Source Sans at `700` weight; serifs get muddy at small sizes.
- **Source Sans 3** carries body text, labels, buttons, table content, form inputs — clean and legible for data-dense screens.
- **JetBrains Mono** is reserved for `.readout` — see below.

Type scale:

| Size | Where |
|---|---|
| `0.7rem` | Badge text (uppercase, `0.04em` letter-spacing) |
| `0.72rem`–`0.78rem` | Stat-tile labels, table headers (uppercase, letter-spaced) |
| `0.85rem`–`0.9rem` | Help text, table body, nav links, admin sidebar |
| `1rem` | Body text, form inputs |
| `1.05rem` | `h3` |
| `1.1rem` | Hero subhead |
| `1.3rem` | Brand wordmark (Fraunces) |
| `1.375rem` | `h2` |
| `1.75rem`–`2rem` | `h1`, stat-tile values |
| `clamp(2.1rem, 5vw, 3rem)` | Landing hero title only |

### The `.readout` convention

Any *measured or computed* figure — depth, pressure, temperature, SAC/RMV, wind speed, tide times, dive duration — is wrapped in `<span class="readout">`, switching it to `--font-mono` with `font-variant-numeric: tabular-nums`. Free text, dates, and select-driven values (site names, conditions descriptions, buddy names) never get it. The rule is mechanical: if a dive computer would have displayed the number, it gets the readout treatment; if a person typed the words, it doesn't. Applied on the Dive Log, Dive Sites, and Conditions (Weather/Tides) pages; stat tiles get the same face automatically via `.stat-tile .value`.

## Spacing & radius

Spacing scale unchanged from the original system — every gap/padding/margin is one of:

| Token | Value |
|---|---|
| `--space-1` … `--space-5` | `4px`, `8px`, `16px`, `24px`, `40px` |

Radius scale gained a third step for more hierarchy between small controls and top-level containers:

| Token | Value | Used for |
|---|---|---|
| `--radius-sm` | `5px` | Inputs, buttons, alerts |
| `--radius-md` | `9px` | Dropdowns, stat tiles |
| `--radius-lg` | `14px` | Cards |

Two shadows:
```css
--shadow-card: 0 1px 2px rgba(10,40,55,.06), 0 4px 14px rgba(10,40,55,.07);  /* cards */
--shadow-float: 0 10px 30px rgba(6,25,35,.16);                              /* nav dropdowns */
```

## Layout primitives

Unchanged: `.container` (1080px), `.container-narrow` (480px, now with real vertical padding so auth/profile cards don't sit flush under the header), `.stack`, `.row`, `.grid-cards`.

## Components

### Header & navigation
White header, a **2px gradient "horizon line"** (`--color-primary` → `--color-accent`) along its bottom edge — the app's one signature detail, present on every page. Brand wordmark set in Fraunces 600. Nav is grouped into click-to-toggle dropdowns (Dive / Plan / Explore / Gear / Journal / Progress / Account); panels use `--shadow-float` and `--radius-md`, hover states use `--color-primary-light`.

### Landing hero
The one page that gets full editorial treatment: a `clamp()`-sized Fraunces headline, specific copy about what the app actually computes (not generic marketing filler), and the product's own "Discover → Plan → Prepare → Dive → Record → Maintain → Learn → Progress" flow reframed as a small-caps sequence with coral arrow separators (`.hero`, `.hero-title`, `.hero-sub`, `.hero-flow`).

### Cards
`--radius-lg` (14px), `--shadow-card`, `--space-4` padding — the primary container everywhere past the landing page.

### Stat tiles
`--color-surface-alt` background; the value is set in `--font-mono` at `1.75rem`/`600`, `--color-primary` — an instrument-panel number — over an uppercase, letter-spaced label.

### Forms
Inputs/selects/textareas share one style: `--radius-sm`, `--color-border`, hover darkens the border, focus adds a `2px` `--color-primary` outline. Labels are `600`-weight Source Sans at `0.875rem`.

### Buttons
`.btn-primary` (solid teal, darkens on hover), `.btn-secondary` (bordered, fills `--color-primary-light` on hover), `.btn-sm`/`.btn-lg`/`.btn-block` modifiers. All buttons dip `1px` on `:active` for tactile feedback.

### Alerts, badges, tables
Alerts keep the semantic `-error`/`-success`/`-warning` pairing, now with a matching tinted border. Badges are uppercase, letter-spaced pills. Tables have uppercase letter-spaced headers, tabular-nums body cells, and a subtle `--color-surface-alt` row-hover.

### Admin shell
Unchanged structurally — fixed `220px` sidebar beside a flexible main area — restyled through the same tokens as everything else.

## What's intentionally absent

No CSS framework, no icon set (arrows/carets are Unicode), no charting library, no animation beyond the `0.2s` dropdown-arrow rotation and the `1px` button-press dip, no custom scrollbars, no print styles.

## Adding to this system

1. Check this guide first — a card, stat tile, badge, table, or `.readout` almost always already covers it.
2. A genuinely new pattern goes into `base.css` as tokens-based rules, documented here.
3. Never introduce a new color, spacing value, or shadow outside the tokens above. Reserve `--color-accent` (coral) for real emphasis — it's deliberately rare.
