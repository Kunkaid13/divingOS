# divingOS — UI Style Guide

## 1. Design Identity

### Product identity

**divingOS is a personal diving platform, not a generic SaaS dashboard.**

The interface should feel like:

> **Dive computer × underwater expedition journal × modern exploration application**

The UI should communicate:

- Diving
- Exploration
- Discovery
- Technical precision
- Personal history
- Adventure
- Marine life
- Equipment

The interface must remain professional and functional rather than becoming a game or cartoon.

### Core visual concept

**"My diving life."**

The application should make the user's diving history feel like an expedition record.

The three primary visual pillars are:

1. **Dives** — What have I done?
2. **Species** — What have I seen?
3. **Exploration** — Where am I going next?

Equipment, trips, certifications, goals, statistics and maintenance support those pillars.

---

## 2. Design Principles

Every new page or component should follow these principles.

### 2.1 Dark ocean first

The default interface should use a dark ocean-inspired theme.

Avoid:

- White SaaS dashboards
- Excessive gradients
- Bright neon interfaces
- Excessive glassmorphism
- Excessive shadows
- RGB/gaming aesthetics

### 2.2 Information must remain readable

This application contains technical diving information.

Depth, temperature, duration, SAC/RMV, pressure, visibility and other metrics should be easy to scan.

Use:

- Large numbers
- Strong hierarchy
- Short labels
- Consistent units
- High contrast

### 2.3 Photography should provide emotion

Use underwater photography where appropriate.

Photography should be used particularly for:

- Species
- Dive sites
- Dives
- Trips
- Journal entries
- Equipment where useful

Do not turn every card into an image card.

### 2.4 Technical details should feel intentional

Use subtle diving/nautical visual language:

- Coordinates
- Depth indicators
- Compass headings
- Contour lines
- Dive-site markers
- Sonar-inspired details
- Depth-grid patterns
- Dive flags

These should remain subtle background elements.

---

## 3. Colour System

Define all colours as CSS variables.

```css
:root {
    /* Ocean foundations */
    --color-ocean-950: #050D13;
    --color-ocean-900: #07141D;
    --color-ocean-850: #0A1A24;
    --color-ocean-800: #0D202B;
    --color-ocean-750: #102733;
    --color-ocean-700: #122B38;

    /* Primary */
    --color-aqua-500: #19D3C5;
    --color-aqua-400: #39E1D5;
    --color-aqua-300: #72EEE5;

    /* Secondary */
    --color-blue-500: #2589C7;
    --color-blue-400: #42A5E5;

    /* Text */
    --color-text-primary: #F1F7F8;
    --color-text-secondary: #9EB4BE;
    --color-text-muted: #68808B;

    /* Status */
    --color-success: #48C78E;
    --color-warning: #E6B85C;
    --color-danger: #E57373;
    --color-info: #58A6D8;

    /* Borders */
    --color-border: #1C3946;
    --color-border-subtle: #142D38;
}
```

### Usage rules

**Aqua is an accent, not a background colour.**

Use aqua for:

- Primary actions
- Active navigation
- Important metrics
- Selected states
- Links
- Progress indicators
- Map markers
- Focus states

Do not use aqua for:

- Large backgrounds
- Entire cards
- Large blocks of text

---

## 4. Typography

The interface should use a clean technical sans-serif.

Recommended:

```css
font-family:
    Inter,
    "Segoe UI",
    Roboto,
    Arial,
    sans-serif;
```

### Hierarchy

```css
.text-display {
    font-size: 2.5rem;
    font-weight: 700;
}

.text-title {
    font-size: 1.5rem;
    font-weight: 700;
}

.text-heading {
    font-size: 1.15rem;
    font-weight: 650;
}

.text-body {
    font-size: 0.95rem;
}

.text-small {
    font-size: 0.8rem;
}

.text-label {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}
```

Technical metrics may use a slightly more monospaced appearance:

```css
.metric-value {
    font-variant-numeric: tabular-nums;
}
```

---

## 5. Layout

The application should use a consistent application shell.

```text
┌──────────────────────────────────────────────────────┐
│ TOP BAR                                              │
├──────────────┬───────────────────────────────────────┤
│              │                                       │
│ SIDEBAR      │ PAGE CONTENT                          │
│              │                                       │
│ Navigation   │                                       │
│              │                                       │
└──────────────┴───────────────────────────────────────┘
```

### Sidebar

Navigation should be grouped conceptually.

```text
DIVING
    Dashboard
    Dives
    Sites

EXPLORE
    Species
    Trips
    Map
    Media

MY GEAR
    Equipment
    Maintenance

PROGRESSION
    Certifications
    Goals
    Bucket List

RECORD
    Journal
    Statistics
```

Do not introduce a completely different navigation structure on individual modules.

---

## 6. Cards

Cards should look like **equipment panels or dive-computer displays**, not generic Bootstrap cards.

```css
.card {
    background: var(--color-ocean-800);
    border: 1px solid var(--color-border);
    border-radius: 10px;
    padding: 1.25rem;
}
```

Cards should have:

- Subtle borders
- Minimal shadows
- Moderate corner radius
- Clear headings
- Strong information hierarchy

Avoid excessive floating-card effects.

---

## 7. Dive Metrics

Metrics are one of the most important components.

Example:

```html
<div class="metric">
    <div class="metric-label">MAX DEPTH</div>
    <div class="metric-value">28.4</div>
    <div class="metric-unit">m</div>
</div>
```

Visual hierarchy:

```text
28.4
m
MAX DEPTH
```

not:

```text
Max Depth: 28.4m
```

Important metrics:

- Depth
- Duration
- Temperature
- Visibility
- Pressure
- SAC
- RMV
- Distance
- Species count
- Dive count

---

## 8. Dive Detail Page

The dive detail page should feel like opening a dive record.

Preferred structure:

```text
DIVE #047

ALIWAL SHOAL

28.4 m       47 min
21°C         12.4m VIS

────────────────────────

CONDITIONS

Temperature
Visibility
Swell
Wind
Moon
Sunrise / Sunset

────────────────────────

GAS & CYLINDER

────────────────────────

EQUIPMENT

────────────────────────

MEDIA

────────────────────────

DIVE NOTES
```

The hero section should prioritise:

1. Dive number
2. Site
3. Depth
4. Duration
5. Key conditions

The detailed data comes afterwards.

---

## 9. Species Design

Species should be one of the most visually attractive sections of the application.

Species cards should prioritise photography.

```text
┌─────────────────────────────┐
│                             │
│       SPECIES PHOTO         │
│                             │
├─────────────────────────────┤
│ GREEN SEA TURTLE             │
│ Chelonia mydas               │
│                             │
│ ● SEEN 7 TIMES              │
│ First: Aliwal Shoal         │
└─────────────────────────────┘
```

Species status:

```text
NOT SEEN
WANTED
SEEN
FREQUENTLY SEEN
```

Use colour and iconography carefully.

The status should visually reinforce the concept of a living dive record rather than a manually maintained database.

---

## 10. Equipment

Equipment should feel like a **diver's gear locker**.

Where practical, use equipment-slot layouts.

```text
              [ MASK ]

       [ REGULATOR ] [ BCD ]

              [ TANK ]

       [ COMPUTER ] [ LIGHT ]

              [ FINS ]

            [ WETSUIT ]
```

Clicking a slot should reveal equipment belonging to that category.

Example:

```text
WETSUIT

5mm EVO

34 DIVES

Last used
12 Aug 2026

Service
✓ UP TO DATE

[ SELECT ]
```

The visual design must still support the application's equipment maintenance model, including calculated maintenance status.

---

## 11. Maps

Maps should use a dark visual treatment where the map provider allows it.

Dive sites should have visually meaningful markers.

Suggested states:

```text
●  Visited
○  Planned / Bucket List
◆  Frequently visited
```

Marker colour should follow the application accent system.

Map screens should feel like **exploration maps**, not administrative GIS screens.

---

## 12. Journal

Journal entries should feel like a digital expedition log.

Example:

```text
19 AUGUST 2026
ALIWAL SHOAL

★★★★★

The moment we dropped below 20 metres...

[ PHOTO ]

Water was surprisingly clear...
```

Use:

- Large photography
- Dates
- Dive-site information
- Star rating
- Highlights
- Lessons learned

Avoid making Journal look like a standard CMS editor.

---

## 13. Dashboard

The dashboard should answer:

> **"What is happening in my diving life?"**

Recommended layout:

```text
GOOD EVENING

Your diving journey

┌─────────┐ ┌─────────┐ ┌─────────┐
│   147   │ │   42    │ │   127   │
│  DIVES  │ │  SITES  │ │ SPECIES │
└─────────┘ └─────────┘ └─────────┘

┌───────────────────────┐ ┌───────────────┐
│                       │ │ NEXT DIVE     │
│        MAP            │ │               │
│                       │ │ Aliwal Shoal  │
│                       │ │ 22 Aug        │
└───────────────────────┘ └───────────────┘

RECENT DIVE

DIVE #147
Aliwal Shoal

28.4m · 47min · 21°C
```

The dashboard should not become an analytics wall.

Statistics has its own dedicated purpose.

---

## 14. Buttons

Primary button:

```css
.btn-primary {
    background: var(--color-aqua-500);
    color: var(--color-ocean-950);
    border: none;
    border-radius: 7px;
    padding: 0.65rem 1rem;
    font-weight: 700;
}
```

Secondary:

```css
.btn-secondary {
    background: var(--color-ocean-700);
    color: var(--color-text-primary);
    border: 1px solid var(--color-border);
}
```

Danger:

```css
.btn-danger {
    background: transparent;
    color: var(--color-danger);
    border: 1px solid var(--color-danger);
}
```

Buttons should be functional and restrained.

---

## 15. Forms

Forms should prioritise usability over decoration.

Example:

```text
MAXIMUM DEPTH
[ 28.4                         ] m
```

Use:

- Clear labels
- Units beside fields
- Helpful descriptions
- Consistent spacing
- Visible validation

Do not hide important information behind tooltips.

---

## 16. Status System

Use consistent status language throughout the application.

### Positive

- `UP TO DATE`
- `VALID`
- `COMPLETED`
- `SEEN`

### Warning

- `DUE SOON`
- `EXPIRING`
- `PLANNED`

### Negative

- `OVERDUE`
- `EXPIRED`
- `NOT SEEN`
- `FAILED`

---

## 17. Icons

Use icons consistently.

Preferred visual language:

- Thin/medium line icons
- Simple silhouettes
- No cartoon icons
- No emoji in core UI

Good:

```text
[ depth icon ] 28.4 m
[ clock icon ] 47 min
[ temperature ] 21°C
```

Avoid using emoji as the primary interface icon system.

---

## 18. Animation

Animation should be subtle.

Allowed:

- Hover transitions
- Button transitions
- Card expansion
- Map marker effects
- Progress animations
- Modal transitions

Avoid:

- Constant moving backgrounds
- Bubbles everywhere
- Animated waves everywhere
- Excessive particle effects
- Gaming-style UI animations

The application should feel **premium and calm**.

---

## 19. Responsive Design

Desktop is the primary experience, but the UI must remain usable on tablets and mobile.

At smaller widths:

```text
Desktop

SIDEBAR | CONTENT


Mobile

☰ divingOS        USER

CONTENT
```

Cards should collapse vertically.

Metric grids should change from horizontal to vertical layouts as required.

---

## 20. CSS Architecture

Continue using the existing shared design-token approach rather than creating independent styling systems for every module.

Recommended structure:

```text
/assets/css/

    base.css
    tokens.css

    components/
        buttons.css
        cards.css
        forms.css
        metrics.css
        navigation.css
        badges.css
        modals.css
        tables.css
        media.css

    modules/
        dashboard.css
        dives.css
        sites.css
        species.css
        equipment.css
        trips.css
        journal.css
        certifications.css
        goals.css
        statistics.css
```

### Important rule

**Module CSS may extend the design system but must not redefine it.**

Good:

```css
.species-card {
    background: var(--color-ocean-800);
    border: 1px solid var(--color-border);
}
```

Bad:

```css
.species-card {
    background: #123456;
    color: #00ffff;
}
```

---

## 21. Component Rules for Codex

When Codex creates a new component:

### DO

- Reuse existing CSS variables.
- Reuse existing components.
- Follow the dark ocean theme.
- Use consistent spacing.
- Use existing status colours.
- Make important diving metrics visually prominent.
- Keep accessibility in mind.
- Make layouts responsive.
- Keep styling modular.

### DON'T

- Introduce Bootstrap.
- Introduce Tailwind.
- Introduce React/Vue/etc.
- Create a new CSS framework.
- Hard-code colours unnecessarily.
- Create a separate visual language for a module.
- Add excessive gradients.
- Add unnecessary animations.
- Turn the application into a gaming UI.
- Use emoji as primary UI icons.

---

## 22. Codex Master Instruction

When modifying or creating divingOS UI, treat this document as the authoritative visual design specification.

Preserve the existing PHP, HTML, CSS and JavaScript architecture.

The visual identity is:

> **Deep Ocean / Expedition**

The interface should feel like a combination of:

> **Professional dive computer + underwater expedition journal + modern exploration application**

Prioritise usability, readability and technical accuracy over decoration.

Use the shared CSS design tokens and components. Do not introduce a frontend framework or a competing CSS framework.

Use:

- Dark ocean backgrounds
- Aqua accents
- Restrained nautical details
- Strong metric typography
- Underwater photography

The three primary visual themes are:

**Dives — What have I done?**

**Species — What have I seen?**

**Exploration — Where am I going next?**

Equipment, trips, certifications, goals, maintenance, journal and statistics should visually support these themes.

Every new page must look like it belongs to the same divingOS product.

---

## 23. Codex Pre-Implementation Rule

Before creating new UI:

1. Inspect the existing components.
2. Inspect the existing CSS tokens.
3. Inspect existing page patterns.
4. Reuse existing components wherever possible.
5. Only create a new component when an existing one cannot satisfy the requirement.
6. Add reusable styling to the shared component/design system when appropriate.
7. Do not implement one-off visual solutions without a strong reason.
8. Preserve existing functionality while improving presentation.
9. Do not change backend/data behaviour unless specifically requested.
10. Test the resulting page at desktop and mobile widths.

### Final rule

> **Consistency beats novelty.**

A new page should feel like a new room in the same dive centre—not a completely different application.
