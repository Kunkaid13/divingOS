# Scuba Diving Platform — Developer Project Brief

## 1. Project Overview

Build a modular, API-first web application that acts as a complete digital platform for scuba divers.

The initial product should go well beyond a traditional dive logbook. It should allow users to manage their entire diving lifecycle:

**Discover → Plan → Prepare → Dive → Record → Maintain → Learn → Progress**

The platform must be designed from the beginning as a future SaaS/subscription product. However, **payment processing/subscriptions and the Android application are explicitly the final implementation phases**. All core functionality must be completed and stable before those are introduced.

The product should be private-first, user-centric, modular, extensible, and capable of supporting future individual, instructor, club, and dive-centre accounts.

---

# 2. Core Architectural Principle

The application must be designed as a **platform with independent modules**, not as a monolithic dive-log application.

Each major capability should be independently developed and loosely coupled while sharing a common platform core.

Conceptually:

```text
                    WEB APPLICATION
                          │
                          ▼
                    API / SERVICES
                          │
        ┌─────────────────┼─────────────────┐
        │                 │                 │
     PLATFORM          MODULES         INTEGRATIONS
       CORE
        │                 │                 │
   Users/Auth        Dive Log          Maps
   Accounts          Trips             Weather
   Permissions       Equipment         Tides
   Media             Species           etc.
   Notifications     Journal
   Audit              Goals
   Admin              etc.
```

Future clients:

```text
                 API / SERVICES
                  /          \
                 /            \
              WEB           ANDROID
```

The web application and eventual Android application must consume the same backend/API.

---

# 3. Development Priorities

## Phase 0 — Architecture & Platform Foundation

Build first:

- Application architecture
- Database architecture
- API architecture
- User authentication
- User profiles
- Account/tenant model
- Roles and permissions
- Module framework
- Feature flags
- File/media infrastructure
- Notifications framework
- Audit logging
- Search capability
- Configuration/settings
- Admin backend foundation

Do **not** implement payment processing yet.

Do **not** implement the Android application yet.

---

# 4. Platform Core

The platform core is shared by all modules.

## Users

Support:

- Registration
- Login/logout
- Password reset
- Email verification
- User profile
- Avatar/profile image
- Time zone
- Measurement preferences
- Currency
- Language/preferences
- Account settings

Authentication should be designed so MFA and OAuth/social login can be added later.

## Accounts / Tenants

Do not assume that every account will permanently be a single individual.

The architecture should support future:

- Individual divers
- Dive instructors
- Dive clubs
- Dive centres
- Organisations

Example:

```text
Account
 ├── Users
 ├── Dives
 ├── Trips
 ├── Equipment
 └── Content
```

A user may belong to one or more accounts in future.

## Roles & Permissions

Implement a proper permission system.

Examples:

- User
- Account Admin
- Staff
- Instructor
- Platform Admin
- Support/Admin roles

Do not rely on hard-coded UI restrictions alone. Permissions must be enforced server-side.

---

# 5. Module System

Modules must be independently identifiable and configurable.

Initial modules:

1. Dive Logging
2. Dive Sites / Locations
3. Maps
4. Trip Planning
5. Equipment Inventory
6. Equipment Maintenance
7. Species / Marine Life
8. Journal / Blog
9. Media
10. Certifications
11. Goals
12. Bucket List
13. Tides
14. Weather / Conditions
15. Statistics / Analytics
16. Dive Computer Integration
17. Notifications

Modules should have:

- Identifier
- Name
- Version
- Status
- Dependencies
- Configuration
- Feature flags
- Availability rules

The commercial subscription system will eventually grant access to modules, but modules must **not** contain hard-coded subscription logic.

Use an entitlement/capability model.

Example:

```text
dive.logging
trip.planning
equipment.inventory
equipment.maintenance
species.tracking
journal
media.storage
certifications
maps
tides
goals
divecomputer.import
```

---

# 6. Dive Logging Module

This is the primary domain module.

A dive should support:

## Basic Information

- Dive number
- Date
- Start/end time
- Duration
- Maximum depth
- Average depth
- Dive site
- Entry/exit
- Shore/boat
- Dive type

## Conditions

- Water temperature
- Air temperature
- Visibility
- Current
- Swell
- Surface conditions
- Weather
- Tide
- Moon phase where available

## Gas / Cylinder

- Gas type
- Nitrox percentage
- Cylinder size
- Starting pressure
- Ending pressure
- SAC/RMV
- PPO2 where applicable
- Gas switches for future support

## Dive Computer Data

Design the data model so imported dive computer information can populate the same standard dive model later.

Raw imported computer data must remain separate from the normalised dive record.

Concept:

```text
Raw Computer Data
       ↓
Import Adapter
       ↓
Normalisation
       ↓
Standard Dive Model
```

---

# 7. Dive Site / Location Module

Each dive site should be a reusable entity.

Store:

- Name
- GPS coordinates
- Country
- Region
- Description
- Dive type
- Typical depth
- Access information
- Hazards
- Conditions
- User notes
- Photos
- Related dives

Users should be able to view:

- Their dives at the site
- Species encountered
- Photos
- Statistics
- Favourite site status

---

# 8. Maps

Maps should be a dedicated module/service.

Requirements:

- Global map
- Dived sites
- Planned sites
- Bucket-list sites
- GPS coordinates
- Site markers
- User dive history
- Personal dive map/statistics

Do not tightly couple the application to a single map provider.

Create an abstraction/provider layer so the map provider can be changed later.

---

# 9. Trip Planning Module

Trips should be first-class entities rather than simple labels attached to dives.

A trip should support:

- Name
- Start/end dates
- Destinations
- Accommodation
- Transport
- Dive operators
- Planned dives
- Bookings
- Costs
- Packing lists
- Documents
- Contacts
- Notes
- Weather/conditions
- Tides
- Completed dives
- Trip journal
- Trip media

A completed trip should produce a summary:

- Number of dives
- Bottom time
- Sites visited
- Species encountered
- Photos/videos
- Total cost
- Key memories

---

# 10. Equipment Module

Track all diving equipment.

Each equipment item should support:

- Equipment type
- Manufacturer
- Model
- Serial number
- Purchase date
- Purchase price
- Warranty
- Supplier
- Photos
- Documents
- Notes
- Number of dives
- Current status

Examples:

- Regulator
- BCD
- Dive computer
- Wetsuit
- Cylinder
- Fins
- Mask
- SMB
- Reels
- Camera
- Lights

Equipment should be linkable to individual dives.

---

# 11. Maintenance & Repairs

Maintenance should be a separate but related module.

Track:

- Service
- Repair
- Inspection
- Replacement
- Provider
- Date
- Cost
- Notes
- Documents
- Next due date
- Service interval

Dashboard should identify:

- Overdue
- Due soon
- Up to date

The system should eventually generate reminders.

Consumables should also be supported in future:

- O-rings
- Batteries
- Grease
- Straps
- Other replaceable items

---

# 12. Species / What I've Seen

Create a personal marine-life tracker.

Support:

- Animals
- Flora
- Corals
- Fish
- Sharks
- Rays
- Turtles
- Mammals
- Cephalopods
- Crustaceans
- Molluscs
- Other categories

Each species record should support:

- Common name
- Scientific name
- Category
- Description
- First sighting
- Number of encounters
- Dive locations
- Photos
- Videos
- Notes

A species encounter should be linkable to a specific dive.

Provide:

- Seen
- Not seen
- First sighting
- Number of encounters

---

# 13. Journal / Blog Module

Every dive should be capable of having a personal journal entry.

Support:

- Rich text
- Photos
- Videos
- Dive information
- Species
- Location
- Conditions
- Personal notes
- Lessons learned
- Highlights
- Rating

Users should also be able to create standalone blog/journal posts not associated with a dive.

Visibility options:

- Private
- Shared
- Public

---

# 14. Media Module

Media should be treated as a dedicated platform service.

Support:

- Photos
- Videos
- Documents

Media metadata should include:

- Owner
- Account
- Dive
- Trip
- Location
- Species
- Equipment
- Date
- File type
- Size
- Metadata

Large media files must not be stored directly in the relational database.

Use object/file storage and store metadata/references in the database.

Design for subscription-based storage limits in the future.

---

# 15. Certification Tracker

Track:

- Certification agency
- Certification
- Certification number
- Instructor
- Issue date
- Expiry date where applicable
- Certificate document/image
- Prerequisites
- Skills
- Notes

Users should be able to build a progression path.

Example:

```text
Open Water
     ↓
Advanced
     ↓
Rescue
     ↓
Divemaster
```

---

# 16. Goals & Bucket List

Users should be able to define short- and long-term goals.

Examples:

- Number of dives
- Certification
- Specific species
- Specific dive sites
- Countries
- Wrecks
- Night dives
- Deep dives
- Photography
- Trips
- Skills

Goals should support:

- Target date
- Progress
- Status
- Notes
- Related dives
- Related certifications
- Completion date

Support 1–2 year personal diving roadmaps.

---

# 17. Tides & Weather

These should be service-based integrations rather than hard-coded external APIs.

Support:

- Tide times
- High/low tide
- Weather
- Wind
- Swell
- Temperature
- Visibility where available
- Sunrise/sunset
- Moon phase

The provider layer must be replaceable.

Do not make the core application dependent on one external provider.

---

# 18. Statistics & Analytics

Build analytics from existing data rather than duplicating data into separate systems unnecessarily.

Examples:

- Total dives
- Bottom time
- Maximum depth
- Average depth
- Longest dive
- Deepest dive
- Sites visited
- Countries visited
- Species seen
- Dives per year
- Dives per location
- Equipment usage
- Average dive cost
- SAC/RMV trends
- Certification progress
- Goal progress

The system should eventually support historical trend analysis.

---

# 19. Admin / Back Office

The application must have a dedicated administrator application similar in concept to the administrative experience of platforms such as WordPress/WooCommerce.

Administrators should be able to manage:

## Users

- Search
- View
- Suspend
- Disable
- Account management
- Support access
- Activity history

## Accounts

- View accounts
- Manage members
- Roles
- Permissions
- Status

## Modules

- Enable/disable
- Version
- Configuration
- Feature flags
- Dependencies

## System

- System health
- Logs
- Background jobs
- Notifications
- Storage
- API status
- Integration status

## Content

Future support for platform-managed:

- Species catalogue
- Dive-site data
- Help content
- FAQs
- System announcements

## Audit

Record administrative actions.

Administrative changes must be auditable.

---

# 20. Feature Flags

Implement feature flags early.

Examples:

```text
ANDROID_IMPORT
NEW_DIVE_EDITOR
ADVANCED_ANALYTICS
NEW_MAP_PROVIDER
```

Support:

- Global enable/disable
- Account-level enablement
- User-level testing where appropriate
- Rollout percentage if required

This will allow controlled releases and pilots.

---

# 21. API-First Requirement

The API is a core architectural requirement.

Do NOT build:

```text
Web → Database
```

Build:

```text
Web → API → Services → Database
```

Future:

```text
Android → API → Services → Database
```

Potential future integrations:

```text
Dive Computer → Import Service → API
```

The API should be versioned and documented.

Design with future public/API access in mind.

---

# 22. Android Application — FINAL PHASE

The Android application must be implemented only after the web platform and backend are stable.

Initial purpose:

- View dive logs
- Create/edit logs
- Offline logging
- Synchronise logs
- Import dive computer data
- Bluetooth/device integration where technically supported
- Photos/media
- Basic trip access

Important:

The Android application must use the same API as the web application.

It should have an offline-first sync strategy because divers may be without internet access.

---

# 23. Dive Computer Integration — FINAL/ADVANCED PHASE

Treat each dive computer manufacturer/device as an adapter.

Concept:

```text
Device
   ↓
Device Adapter
   ↓
Raw Import
   ↓
Validation
   ↓
Normalisation
   ↓
Standard Dive Record
```

Do not allow manufacturer-specific formats to become the application's internal standard.

---

# 24. Payments / Subscription System — LAST PHASE

Payment processing is explicitly the final implementation phase.

Before implementing payments, the following must already work:

- Users
- Accounts
- Authentication
- Modules
- Permissions
- Dive logging
- Trips
- Equipment
- Species
- Journal
- Media
- Certifications
- Goals
- Maps
- Tides/weather
- Admin
- API
- Notifications
- Feature flags
- Android/import architecture

The entitlement system should already exist before payments.

Payments will then connect:

```text
Payment
   ↓
Subscription
   ↓
Plan
   ↓
Entitlements
   ↓
Modules / Limits
```

Do not embed payment logic into individual modules.

The platform should support future:

- Free plan
- Paid subscriptions
- Individual modules
- Bundles
- Storage limits
- Promotional plans
- Trials
- Upgrades/downgrades
- Cancellation
- Invoices
- Payment history

Payment provider selection should be made during this final phase based on business requirements and target markets.

---

# 25. Security Requirements

Security must be considered from the beginning.

Minimum requirements:

- Secure authentication
- Password hashing
- Session/token security
- Server-side authorisation
- Role-based permissions
- Tenant/account isolation
- Input validation
- API rate limiting
- Audit logs
- Secure file access
- Private media by default
- Encryption in transit
- Secure secrets management
- Backup strategy
- Data export
- Account deletion

Users must be able to control the visibility of their content.

---

# 26. Privacy Model

Default:

**Private**

Users should explicitly choose whether content is:

- Private
- Shared
- Public

Location information should be treated carefully.

The system should not automatically expose precise dive locations publicly.

---

# 27. Backup & Data Ownership

The platform should support:

- Database backups
- Media backups
- Disaster recovery
- User data export
- Account deletion

The user should never feel locked into the platform simply because their data is stored there.

---

# 28. Recommended Development Approach

Build vertically, but keep modules separated.

Suggested order:

### Stage 1
Platform Core

### Stage 2
Dive Logging

### Stage 3
Dive Sites + Maps

### Stage 4
Media

### Stage 5
Equipment + Maintenance

### Stage 6
Trip Planning

### Stage 7
Species

### Stage 8
Journal

### Stage 9
Certifications + Goals + Bucket List

### Stage 10
Tides + Weather

### Stage 11
Statistics / Advanced Analytics

### Stage 12
Full Admin / Operational tooling

### Stage 13
System-wide testing, security, performance and production hardening

### Stage 14
Android application + dive computer integration

### Stage 15
Payment/subscription implementation

---

# 29. Non-Functional Requirements

The developer should design for:

- Modular development
- Maintainability
- Scalability
- API-first architecture
- Mobile compatibility
- Offline capability where appropriate
- Secure multi-user operation
- Future multi-tenant support
- Replaceable external providers
- Automated testing
- CI/CD
- Logging and monitoring
- Database migrations
- Versioned APIs
- Documentation

Avoid premature optimisation, but do not create architectural dependencies that prevent future SaaS operation.

---

# 30. Definition of a Successful First Release

The first major production milestone is **not a paid SaaS product**.

It is a stable web platform where a user can:

1. Create an account
2. Create a profile
3. Record dives
4. Add dive sites
5. View dives on maps
6. Add photos/videos
7. Track species
8. Maintain a journal
9. Plan trips
10. Manage equipment
11. Track maintenance
12. Track certifications
13. Create goals and bucket-list items
14. View statistics
15. Manage personal data/settings

Administrators can:

1. Manage users
2. Manage accounts
3. Manage modules
4. Manage platform content
5. Monitor system health
6. Review audit logs
7. Configure feature flags
8. Manage integrations

Only once this platform is stable should the project move to:

**Android → Dive Computer Integration → Payments/Subscriptions**

---

# 31. Guiding Principle

The developer should keep the following principle in mind throughout the project:

> **Build the platform first. Build the modules second. Build the commercial layer last.**

The end goal is not simply a scuba diving logbook.

It is a modular digital platform capable of becoming a diver's complete long-term record of:

**dives + locations + equipment + maintenance + trips + marine life + memories + certifications + skills + goals + future adventures.**

The architecture should allow new modules and clients to be added without rewriting the existing platform.
