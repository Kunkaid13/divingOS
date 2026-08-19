# divingOS — Application Overview

A modular, API-first scuba diving platform: a personal dive log that grows into a full logbook, trip planner, gear tracker, marine-life catalogue, and analytics dashboard — all built around one account's real diving history, with nothing duplicated or faked. Built from scratch against `scuba_diving_platform_developer_brief.md`.

## What it does, in one paragraph

You log dives with full conditions/gas/equipment detail; the app converts and displays everything in your preferred units and computes SAC/RMV, moon phase, and live weather/swell for the dive's site — none of it re-typed or re-entered. Dive sites, equipment, trips, marine species, journal entries, certifications, goals, and a bucket list all attach to your dives the same way media does everywhere: a small relationship, resolved once, reused everywhere. A Statistics page then rolls all of it up — totals, trends, progress — by re-reading the same data every other page already shows, never a second copy of a number.

## How it's built

- **Stack**: plain PHP 8.0 + MySQL/MariaDB + vanilla HTML/CSS/JS, run on XAMPP. No frontend or backend framework — Composer supplies a handful of small libraries (routing, migrations, JWT, logging, Markdown, `.env` config) rather than hand-rolling plumbing or pulling in a framework.
- **Two ways in, one set of rules**: every page is server-rendered PHP, and a parallel versioned JSON API (`/api/v1`) exposes the same actions for AJAX today and the planned Android app later. Both paths run through the same `Service` classes, so there's exactly one place business logic lives.
- **Multi-tenant from the ground up**: every table that holds user data is scoped by `account_id`, and every lookup filters by it — a wrong or foreign ID returns a 404, never someone else's data. A user can belong to more than one account (individual, dive centre, club, etc.).
- **Module system**: 17 features are declared in a manifest (`config/modules.php`) with a status (`active`/`planned`) and can be toggled per account. A `RequireModule` middleware gates every route on it, so entitlement logic never leaks into a controller.
- **Computed, never duplicated**: anywhere a number could be derived from data that already exists — SAC/RMV, moon phase, a species' first-sighting date, an item's maintenance due-status, a certification's expiry tier, a goal's progress — it's calculated at read time instead of stored. This is the single rule applied most consistently across the whole codebase, specifically to avoid the class of bug where a list page and a detail page quietly disagree.
- **Provider abstraction for anything external**: Maps and Weather sit behind an interface with a free, keyless default (OpenStreetMap, Open-Meteo) so a paid provider is a config change, not a rewrite; Tides sits behind the same kind of interface with an honest "not configured" stub, since no solid free global tide API exists.
- **One polymorphic Media system** (`entity_type` + `entity_id`) reused unmodified by every module that needs photos/videos/documents — dives, sites, equipment, trips, species, journal entries, certifications — never a per-module upload feature.
- **Auth**: session cookies for the web pages, JWT bearer tokens for the API, resolved transparently by the same `AuthContext` either way.

## Modules

Each module follows the same shape (a `Service` class doing account-scoped CRUD, a Web controller + an API controller, shared views) — what's described below is what makes each one distinct.

### Platform Core
Registration, login, password reset, email verification, personal accounts created automatically on signup, roles/permissions checked server-side (never trusted from the client), the module registry and feature-flag system every other module plugs into, an audit log, and the admin foundation (`/admin`) other modules extend.

### Dive Logging
The core dive record — basic info, conditions, gas/cylinder, buddy, notes. Depth/temperature/pressure are always stored in metric and converted for display *and form input* to whichever units the diver prefers, so the database stays consistent regardless of who's reading it. SAC/RMV and moon phase are computed at display time, never stored. Schema is ready for future dive-computer import (raw data table + `source` column) without any parser built yet.

### Dive Sites + Maps
A reusable site entity (GPS, type, typical depth, hazards, access notes) that a dive either links to or auto-creates inline from the dive form. A global map (Leaflet, vendored locally — no CDN) plots every site, styled by whether you've dived there. The tile provider is swappable via one interface; it defaults to free OpenStreetMap.

### Media
Private-by-default photo/video/document storage, streamed through PHP (never a direct static URL) with an ownership check on every fetch. Images get an auto-generated thumbnail; uploads are validated by real MIME sniffing, not file extension. This is the module every other module's "Photos" section is built on top of, unmodified.

### Equipment + Maintenance
An inventory of gear plus a related-but-separate maintenance/service history. Due-status (Overdue / Due soon / Up to date / No service record) is computed from the latest maintenance record, not stored. Equipment links to individual dives via a checklist on the dive form; a dedicated `/maintenance` overview page rolls up due-status and full service history across every item.

### Trip Planning
Trips as first-class entities with accommodation/transport/operator details, a packing checklist, and cost line items that sum to a trustworthy total (never a manually-typed number). A trip's dives are just dives created with that `trip_id` — a "planned" dive is a future-dated one, not a separate concept.

### Species (marine-life catalogue)
The most structurally ambitious module: a shared global catalogue (official entries, curated) alongside private per-account entries that user-created species stay in until an admin promotes them — promotion is a single column flip (`account_id` → `NULL`) that preserves full provenance, never a data copy. Four-tier status (Not Seen / Wanted / Seen / Frequently Seen) is entirely computed from real logged encounters — the only stored fact is whether you've marked something "Wanted." Species support hierarchy (a group like "Sea Turtle" with individual species under it), multiple aliases and scientific-name revisions, per-encounter photos, and personal goals ("see 100 species") with live-computed progress. A stats page (`/species/stats`) summarizes seen/wanted/rare/by-country/by-site/by-trip.

### Journal
Free-form dive-linked or standalone entries, written in Markdown (rendered safely — raw HTML is stripped, not trusted) with rating, highlights, and lessons-learned fields. Visibility (Private/Shared/Public) is genuinely enforced through an unguessable share-token URL, not just a label — a Private entry 404s even with a valid link.

### Certifications
Agency, course, instructor, issue/expiry, prerequisites and skills covered, with an optional "builds on" link to another of your own certifications so a real progression chain (Open Water → Advanced → Rescue → Divemaster) renders automatically. Expiry status (Valid / Expiring soon / Expired / No expiry) is computed from the date, not tracked manually.

### Goals
Quantifiable targets with progress computed live from real data: dive count, a specific dive type's count (Night/Wreck/Deep, etc.), completed trips, or earning a specific certification. A `custom` type covers anything with no derivable source (a skill, a photography goal) and is the only type with a manually-stamped completion time — every other type's "achieved" and its completion date are derived from the underlying dives/trips/certifications themselves.

### Bucket List
A simple wish-list, deliberately separate from Goals: aspirational one-off items (a wreck, a country, a certification not yet started, a skill) marked done manually rather than computed, since there's usually no single objective signal for "have I done this." Optionally records which dive fulfilled it.

### Weather + Tides
A "Conditions" card embedded on Dive Site and Trip pages (not a standalone page) — live temperature, wind, visibility, swell, sunrise/sunset, and moon phase via the free Open-Meteo API for a site's coordinates, or a forecast for a trip's start date at the site of its earliest linked dive. Tide *times* have no solid free global data source, so that half stays a real, swappable interface behind an honest "not configured" message rather than fake numbers. Responses are cached briefly so the same site/date doesn't repeatedly hit the external API.

### Statistics / Analytics
One dashboard (`/statistics`) computing everything from data every other module already has: totals (dives, bottom time, max/average depth), longest/deepest dive, sites and countries visited, species seen, dives per year/location, equipment usage, average cost per dive (only counting dives that were part of a costed trip — an honest exclusion, not a fabricated zero), a SAC/RMV trend, and certification/goal progress. Every figure reuses the owning module's own computation rather than re-deriving it, so this page can never disagree with what that module shows on its own page.

## Cross-cutting design choices worth knowing

- **No visual framework, one shared design system** — a token-based stylesheet (`base.css`) covers every module. Stages 1–11 were built on a deliberately plain placeholder version of it while the platform's functionality took priority; that placeholder has since been replaced with a real visual identity (deep-ocean palette, Fraunces/Source Sans/JetBrains Mono typography, an instrument-readout treatment for measured figures) — see `STYLE_GUIDE.md`.
- **Search, audit logging, and notifications** are shared platform services every module writes into, not features any one module owns.
- **Cross-module relationships are resolved at the controller layer**, never inside a Service — keeps modules decoupled from each other (a Species Service doesn't need to know Dives exist; the Dive controller is what links them).

## Status

Stages 1–11 of the brief's 13-stage roadmap are built and live-tested end-to-end. Remaining: Stage 12 (fuller admin/operational tooling) and Stage 13 (testing, security, performance, and production hardening — including MySQL hardening deferred since day one). Android and Payments/Subscriptions are explicitly out of scope for now.
