# Dive Trip Album / Printable Digital Booklet
## Design and Development Specification

---

# 1. Objective

Build a **Trip Album feature** that transforms structured trip planning, dive logs, marine-life encounters, equipment usage, photos, and trip outcomes into a visually rich digital and printable expedition booklet.

The Trip Album must support both:

1. **Interactive Digital Album**
2. **Print-Optimised A4 Booklet / PDF**

The album is a **read-only presentation layer** built from existing Trip, Dive, Dive Site, Species, Equipment, Media and Planning data.

> **Core Design Principle**
>
> Do not build a printable database report. Build an expedition story generated from structured diving data.

The user should enter and manage structured information throughout the application, while the Trip Album transforms that information into a narrative representation of the expedition.

---

# 2. Product Concept

Each dive trip should be capable of generating its own digital and printable expedition album.

The Trip Album should feel like a combination of:

- Scuba diving expedition journal
- Explorer's field notebook
- Premium travel magazine
- RPG quest journal
- Personal diving history

The album should document the complete lifecycle of a trip:

```text
Dream
  ↓
Destination Selection
  ↓
Research
  ↓
Planning
  ↓
Savings & Preparation
  ↓
Travel
  ↓
Diving
  ↓
Marine Life Encounters
  ↓
Quest Completion
  ↓
Trip Reflection
  ↓
Personal Dive History
```

The Trip Album should become a permanent historical record of the expedition.

---

# 3. Album Structure

The album should be generated in the following order:

```text
01. Cover
02. Expedition Summary
03. The Destination
04. Why This Destination
05. Planning the Journey
06. Budget & Funding
07. The Diving
08. Dive Site Atlas
09. Marine Life Journal
10. The Quest
11. The Journey
12. The Dive Log
13. Expedition Loadout
14. Expedition Conditions
15. Memories & Media
16. Safety & Preparation
17. Expedition Debrief
18. The Next Horizon
```

Sections without meaningful data should either:

1. Be hidden from the final album, or
2. Display an intentional empty state.

Do not display empty database fields as blank visual content.

---

# 4. Trip Album Data Architecture

The Trip Album should aggregate existing application data.

```text
Trip
│
├── Trip Overview
├── Destination Selection
├── Dive Site Research
├── Accommodation Options
├── Budget
├── Savings Plan
├── Travel & Logistics
├── Diving Requirements
├── Gear Requirements
├── Safety & Insurance
├── Travel Documentation
├── Planning Checklist
├── Packing List
│
├── Linked Dives
│   ├── Core Dive Information
│   ├── People
│   ├── Conditions
│   ├── Gas & Cylinder
│   ├── Equipment Used
│   ├── Species Encounters
│   ├── Notes
│   └── Dive Media
│
├── Dive Sites
├── Species
├── Equipment
├── Documents
└── Media
```

The Trip Album must be a presentation layer.

Do not duplicate information already stored elsewhere.

---

# 5. Core Component

Create the main presentation component:

```text
TripAlbum
```

The component should receive an aggregated view model:

```typescript
TripAlbumData
```

The data should be generated from existing records and computed selectors.

The album should not become a separate source of truth.

---

# 6. Album Modes

The album must support two modes:

```typescript
type AlbumMode =
  | "digital"
  | "print";
```

---

# 7. Digital Album Mode

The digital album should support:

- Responsive layouts
- Desktop-first presentation
- Mobile readability
- Vertical scrolling
- Optional page-style navigation
- Interactive charts
- Interactive maps
- Expandable dive information
- Clickable links to:
  - Dive records
  - Dive Sites
  - Species
  - Equipment
- Media galleries
- Photo viewing
- Album navigation

The digital experience should feel like browsing a premium expedition journal.

---

# 8. Print Album Mode

The print version should be optimised for:

```text
Paper Size: A4
Default Orientation: Portrait
Optional Orientation: Landscape for maps and wide charts
```

Requirements:

- Print-safe margins
- Page numbers
- Section titles
- Controlled page breaks
- Avoid splitting cards across pages
- Avoid orphaned headings
- Hide navigation
- Hide edit buttons
- Hide interactive controls
- Hide unnecessary application UI
- Hide sensitive information by default

Example print CSS:

```css
@media print {
  .screen-only {
    display: none !important;
  }

  .print-break-before {
    break-before: page;
    page-break-before: always;
  }

  .print-break-after {
    break-after: page;
    page-break-after: always;
  }

  .avoid-break {
    break-inside: avoid;
    page-break-inside: avoid;
  }
}
```

Print functionality should be considered a first-class feature and not added as an afterthought.

---

# 9. Album Component Structure

Recommended component structure:

```text
TripAlbum
│
├── AlbumCover
├── ExpeditionSummary
├── DestinationProfile
├── DestinationDecision
├── PlanningTimeline
├── BudgetReport
├── DivingSummary
│
├── DiveSiteAtlas
│   └── DiveSitePage
│
├── MarineLifeJournal
│   └── SpeciesEncounterCard
│
├── QuestReport
├── JourneyTimeline
│
├── DiveLogSection
│   └── AlbumDiveEntry
│
├── ExpeditionLoadout
├── ConditionsOverview
├── MediaGallery
├── SafetySummary
├── TripDebrief
└── NextHorizon
```

---

# 10. Section 01 — Album Cover

The cover should act as the visual identity of the expedition.

## Layout

```text
┌───────────────────────────────────────────────┐
│                                               │
│              HERO IMAGE                       │
│                                               │
│              TRIP NAME                        │
│                                               │
│         DESTINATION • DATES                   │
│                                               │
│               EXPEDITION                      │
│                                               │
│        PRIMARY QUEST / DREAM DIVE             │
│                                               │
│        DIVES • SITES • SPECIES                │
│                                               │
│              DIVER NAME                       │
│                                               │
└───────────────────────────────────────────────┘
```

## Data

- Hero image
- Trip name
- Destination
- Country
- Trip dates
- Primary quest
- Dream dive
- Diver name
- Total dives
- Total dive sites
- Total species encountered
- Optional trip status

The cover should be generated dynamically from Trip data.

---

# 11. Section 02 — Expedition Summary

This section should provide a quick overview of the entire expedition.

## Summary Information

Display:

- Why this trip
- Dream dive
- Primary quest
- Total dives
- Total bottom time
- Unique dive sites
- Species encountered
- New species
- Maximum depth
- Media count

Example:

```text
EXPEDITION RECORD

DIVES
12

BOTTOM TIME
8h 42m

DIVE SITES
8

SPECIES
47

MEDIA
126

MAX DEPTH
31.2m
```

This should function as the executive summary of the expedition.

---

# 12. Section 03 — The Destination

Create a destination profile.

## Display

- Destination
- Country
- Region
- Best time to visit
- Water temperature
- Typical conditions
- Signature marine life
- Travel information
- Destination rating

Optional:

- Map
- Hero photography
- Location information

---

# 13. Section 04 — Why This Destination

The destination selection process should be presented as a story rather than a raw database table.

## Include

- Selected destination
- Alternative destinations considered
- Destination comparison
- Why the selected destination won

Compare candidates using:

- Dive quality
- Marine life
- Conditions
- Travel difficulty
- Cost
- Safety
- Accommodation
- Bucket-list value

The full planning data remains available in the application.

The album should focus on the decision and the outcome.

---

# 14. Section 05 — Planning the Journey

Transform the planning process into an expedition timeline.

Example:

```text
EXPEDITION TIMELINE

JAN
│ Dream begins
│
FEB
│ Destination selected
│
MAR
│ Savings plan started
│
APR
│ Flights booked
│
MAY
│ Dive operator confirmed
│
JUN
│ Gear prepared
│
▼
EXPEDITION BEGINS
```

Also display planning checklist progress.

The seven planning phases are:

1. Destination & Goals
2. Research
3. Budget & Savings
4. Booking Phase
5. Preparation Phase
6. Final Countdown
7. Travel & Safety Admin

Display completion progress per phase.

---

# 15. Section 06 — Budget & Funding

The budget section should look like an expedition funding record.

## Summary

Display:

- Planned total cost
- Actual total cost
- Budget difference
- Current savings
- Percentage funded
- Savings milestones

## Budget Breakdown

| Category | Planned | Actual | Difference |
|---|---:|---:|---:|
| Flights | | | |
| Accommodation | | | |
| Diving | | | |
| Equipment Rental | | | |
| Transport | | | |
| Food | | | |
| Travel Insurance | | | |
| DAN Coverage | | | |
| Passport / Visa | | | |
| Emergency Fund | | | |
| Spending Money | | | |
| Other | | | |
| **TOTAL** | | | |

Difference must be computed.

Do not store redundant difference values.

---

# 16. Section 07 — The Diving

This section introduces the actual diving portion of the expedition.

## Display

- Total dives
- Total bottom time
- Unique dive sites
- Maximum depth
- Average depth
- Total species encountered

Optional charts:

- Depth distribution
- Dive duration
- Dive activity by date
- Dive site frequency

The visual hierarchy should emphasise the diving experience rather than raw data.

---

# 17. Section 08 — Dive Site Atlas

Each significant dive site should receive its own profile.

## Dive Site Information

Display:

- Dive site name
- Location
- Dive type
- Access type
- Maximum depth
- Average depth
- Difficulty
- Water temperature
- Visibility
- Current
- Surface conditions
- Best season

## Marine Life

Display:

- Signature species
- Rare species
- Seasonal sightings
- Personal target species

## Requirements

Display:

- Minimum certification
- Minimum logged dives
- Special training
- Equipment requirements

## History

For normal sites:

- Historical background
- Interesting facts
- Why the site is significant

For wrecks:

- Vessel name
- Year built
- Year sunk
- Reason for sinking
- Historical background

## Conservation

Display:

- Conservation status
- Marine protected area flag
- Threats
- Conservation projects

## Personal Interest

Include why this site mattered to the expedition.

---

# 18. Section 09 — Marine Life Journal

This section should connect directly to the application's marine life collection.

The experience should resemble a diving-focused Pokédex or field journal.

## Summary

Display:

- Total species encountered
- New species added to personal collection
- Rare encounters
- Target species completed

## Species Cards

Each species card can include:

- Photo
- Common name
- Scientific name
- Number of encounters
- First dive encountered
- New species badge
- Rarity
- Personal notes

---

# 19. Section 10 — The Quest

The Quest section represents the gamified objectives of the trip.

## Primary Quest

Display:

- Primary objective
- Progress
- Completion status

## Side Quests

Display optional objectives.

Example:

```text
✓ Complete a wreck dive
✓ See a turtle
✓ Photograph a shark
✓ Complete a night dive
✗ Find a nudibranch
```

## Quest Rewards

Generate a summary:

```text
QUEST REWARDS

+ 12 Dives
+ 8 New Sites
+ 3 New Species
+ 1 Bucket List Goal
```

---

# 20. Section 11 — The Journey

This section records the non-diving experience.

Create a chronological timeline containing:

- Travel
- Flights
- Accommodation
- Food
- Local experiences
- Personal notes
- Photography

This section should make the album feel like a travel journal rather than only a dive report.

---

# 21. Section 12 — The Dive Log

Each linked Dive should appear in the album.

## Dive Information

Display:

- Dive number
- Dive date
- Start time
- Duration
- Dive site
- Access type
- Entry method
- Dive type
- Maximum depth
- Average depth

## People

Display where available:

- Buddy
- Dive Master
- Signatures where appropriate

## Conditions

Display:

- Water temperature
- Air temperature
- Visibility
- Current
- Swell
- Surface conditions
- Weather
- Tide

## Gas & Cylinder

Display:

- Gas type
- Nitrox percentage
- Cylinder size
- Cylinder unit
- Start pressure
- End pressure
- PPO2

## Computed

Display where useful:

- SAC/RMV
- Moon phase

## Other

Display:

- Notes
- Equipment used
- Species encountered
- Media

Recommended visual hierarchy:

```text
Dive Number
  ↓
Dive Site
  ↓
Maximum Depth
  ↓
Duration
  ↓
Conditions
  ↓
Marine Life
  ↓
Personal Story
```

Do not give every database field equal visual importance.

---

# 22. Section 13 — Expedition Loadout

Present the equipment used during the trip as an expedition loadout.

Display:

- Wetsuit / Drysuit
- BCD
- Regulator
- Dive Computer
- Fins
- Mask
- Additional equipment

Equipment should link back to the Equipment inventory where possible.

---

# 23. Section 14 — Expedition Conditions

Create a visual overview of conditions across the expedition.

Display:

- Water temperature
- Air temperature
- Visibility
- Current
- Swell
- Surface conditions
- Weather
- Tide

Use charts where useful.

These values should be aggregated from Dive Logs.

---

# 24. Section 15 — Memories & Media

This is a photography-first section.

Display:

- Hero images
- Dive photos
- Travel photos
- Marine life photos
- Videos where supported

Media can be grouped by:

- Day
- Dive site
- Dive
- Marine species

---

# 25. Section 16 — Safety & Preparation

Keep this section compact and summary-focused.

Display:

- DAN membership status
- DAN coverage type
- Travel insurance status
- Passport status
- Visa status
- Certification status
- Emergency fund availability

Do not expose sensitive information by default.

---

# 26. Section 17 — Expedition Debrief

The final reflection on the expedition.

Display:

- Best dive
- Biggest challenge
- Lessons learned
- Final rating
- Would return

Also include computed trip outcomes:

- Dives completed
- Sites visited
- Species encountered
- Checklist completion
- Budget vs actual

---

# 27. Section 18 — The Next Horizon

The final page should connect this expedition to the diver's next adventure.

Example:

```text
THE EXPEDITION IS OVER

BUT THE OCEAN REMAINS.

NEXT DESTINATION

[ PLANNED / LOCKED ]

THE NEXT QUEST BEGINS...
```

If another Trip exists with a future date, optionally link to it.

---

# 28. Computed Album Statistics

Create a computed selector:

```typescript
getTripAlbumStatistics(tripId)
```

Return:

```typescript
{
  totalDives: number;
  totalBottomTimeMinutes: number;
  uniqueDiveSites: number;
  totalSpecies: number;
  newSpecies: number;
  mediaCount: number;
  maxDepth: number | null;
  averageDepth: number | null;
  totalCost: number;
  plannedCost: number;
  budgetDifference: number;
  checklistCompletion: number;
}
```

These values must be computed.

Do not store redundant calculated values.

---

# 29. Computed Trip Data

The Trip Album should compute:

```text
Total Dives
Total Bottom Time
Unique Dive Sites
Total Species
New Species
Media Count
Maximum Depth
Average Depth
Total Cost
Planned Cost
Budget Difference
Checklist Completion
Savings Percentage
Savings Remaining
Monthly Savings Required
Quest Progress
Quest Completion
```

The source data should remain in its existing domain models.

---

# 30. Data Integrity Rules

## Never Duplicate Dive Data

Do not create a separate persistent model such as:

```text
TripAlbumDive
```

that duplicates existing Dive information.

Instead:

```text
Trip
  ↓
Linked Dive Records
  ↓
Trip Album Presentation
```

The Trip Album must always reflect the existing Dive record.

The same principle applies to:

- Dive Sites
- Species
- Equipment
- Media
- Documents

---

# 31. Privacy Rules

The printed album must not automatically expose:

```text
Insurance policy numbers
Raw import references
Private contact details
Passport details
Visa reference numbers
Sensitive emergency information
```

Create privacy settings:

```typescript
type AlbumPrivacySettings = {
  showInsuranceDetails: boolean;
  showEmergencyDetails: boolean;
  showTravelDocumentDetails: boolean;
};
```

Default all sensitive information options to:

```text
false
```

The application may support separate digital and print privacy settings if required.

---

# 32. Visual Design Direction

The design should feel like:

```text
Scuba Diving Expedition Journal
+
Explorer's Field Notebook
+
Premium Travel Magazine
+
RPG Quest Journal
```

## Avoid

- Generic SaaS dashboards
- Bright corporate cards
- Excessive rounded containers
- Neon gaming interfaces
- Overuse of gradients
- Dense database tables
- Every field receiving equal visual importance

## Prefer

- Large photography
- Editorial typography
- Maps
- Fine dividers
- Field-note annotations
- Expedition stamps
- Quest markers
- Data visualisations
- Species photography
- Dive site maps
- Strong page composition
- White space

The digital application and printable album should feel like the same product.

---

# 33. Empty States

If a section has no data, use one of the following strategies.

## Hide the Section

Recommended for:

- No budget data
- No accommodation comparison
- No destination alternatives

## Display an Intentional Empty State

Recommended for:

- No species encountered
- No media
- No completed quest

Example:

```text
NO ENCOUNTERS RECORDED

The expedition continues...
```

Do not show empty labels followed by blank values.

---

# 34. Export and Printing

Create an export component:

```text
ExportTripAlbum
```

Initial functionality:

- Preview
- Print
- Browser Save as PDF

Use browser-native printing initially.

Do not implement server-side PDF generation unless browser printing proves insufficient.

The print layout should be tested independently.

---

# 35. Print Requirements

The printed booklet should:

```text
✓ Fit A4 paper
✓ Maintain visual hierarchy
✓ Preserve large images
✓ Control page breaks
✓ Avoid splitting important cards
✓ Include page numbers
✓ Include section headings
✓ Hide application navigation
✓ Hide edit controls
✓ Hide sensitive information
✓ Be readable in grayscale where possible
```

Maps and wide charts may optionally use landscape pages.

---

# 36. Recommended Implementation Order

## Phase 1 — Foundation

```text
TripAlbum Shell
Album Data Aggregation
Cover
Expedition Summary
Computed Statistics
```

## Phase 2 — Diving

```text
Dive Log
Diving Summary
Dive Site Atlas
```

## Phase 3 — Discovery

```text
Marine Life Journal
Species Cards
Quest System
Quest Progress
```

## Phase 4 — Planning

```text
Destination Decision
Planning Timeline
Budget Report
Savings Progress
```

## Phase 5 — Expedition Story

```text
Journey Timeline
Equipment Loadout
Conditions Overview
Media Gallery
```

## Phase 6 — Completion

```text
Safety Summary
Trip Debrief
Next Horizon
```

## Phase 7 — Printing

```text
Print Layout
A4 Formatting
Page Break Rules
Privacy Rules
Print Testing
Browser PDF Export
```

---

# 37. Acceptance Criteria

The Trip Album feature is complete when:

```text
✓ Every Trip can generate an album
✓ The album uses live Trip data
✓ Linked dives automatically appear
✓ Species encounters are automatically aggregated
✓ Equipment usage is automatically aggregated
✓ Dive site information is reused
✓ Budget planned vs actual is calculated
✓ Savings progress is calculated
✓ Quest progress is calculated
✓ Planning progress is calculated
✓ Empty sections are handled intentionally
✓ No duplicate sources of truth are introduced
✓ The digital album is responsive
✓ The A4 print output is usable
✓ Page breaks are controlled
✓ Sensitive information is hidden by default
✓ The album feels like an expedition story rather than a database report
```

---

# 38. Final Development Principle

The most important principle for all development decisions is:

> **The application stores structured diving and travel data. The Trip Album transforms that data into the story of an expedition.**

The user should not feel like they are printing a database report.

They should feel like they are creating a permanent record of:

- The dream
- The planning
- The journey
- The dives
- The discoveries
- The challenges
- The quest
- The memories

Every completed trip should become part of the diver's personal expedition history.
