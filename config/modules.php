<?php

declare(strict_types=1);

/**
 * Static module manifest (brief §5). Each module self-describes here;
 * ModuleRegistry merges this with the `modules` table (status/config
 * overrides) and `module_entitlements` (per-account access) at runtime.
 *
 * status: 'planned' (not built yet) | 'active' (built and enabled by default)
 * Built modules get flipped to 'active' as each Stage ships.
 */
return [
    'dive.logging' => [
        'name' => 'Dive Logging',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Core dive record: basic info, conditions, gas/cylinder, computer import.',
    ],
    'dive.sites' => [
        'name' => 'Dive Sites / Locations',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Reusable dive site entities.',
    ],
    'maps' => [
        'name' => 'Maps',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => ['dive.sites'],
        'description' => 'Map visualisation, provider-abstracted.',
    ],
    'trip.planning' => [
        'name' => 'Trip Planning',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Trips as first-class entities.',
    ],
    'equipment.inventory' => [
        'name' => 'Equipment Inventory',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Personal dive equipment tracking.',
    ],
    'equipment.maintenance' => [
        'name' => 'Equipment Maintenance',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => ['equipment.inventory'],
        'description' => 'Service/repair/inspection tracking and due-date dashboard.',
    ],
    'species.tracking' => [
        'name' => 'Species / Marine Life',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Personal marine-life sighting tracker.',
    ],
    'journal' => [
        'name' => 'Journal / Blog',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Dive-linked and standalone journal/blog entries.',
    ],
    'media.storage' => [
        'name' => 'Media',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Photo/video/document storage service.',
    ],
    'certifications' => [
        'name' => 'Certifications',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Certification tracker and progression path.',
    ],
    'goals' => [
        'name' => 'Goals',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Short/long-term diving goals with computed progress.',
    ],
    'bucket.list' => [
        'name' => 'Bucket List',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Aspirational diving experiences, marked done manually.',
    ],
    'tides' => [
        'name' => 'Tides',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Tide data, provider-abstracted (no free/keyless global provider yet — stub until one is configured).',
    ],
    'weather' => [
        'name' => 'Weather / Conditions',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Weather/conditions data via Open-Meteo (free, no key), provider-abstracted.',
    ],
    'statistics' => [
        'name' => 'Statistics / Analytics',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => ['dive.logging'],
        'description' => 'Computed analytics over existing platform data.',
    ],
    'divecomputer.import' => [
        'name' => 'Dive Computer Integration',
        'version' => '0.1.0',
        'status' => 'planned',
        'dependencies' => ['dive.logging'],
        'description' => 'Device adapters, raw import, normalisation to the standard dive model.',
    ],
    'notifications' => [
        'name' => 'Notifications',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'In-app notification delivery (platform core service).',
    ],
    'social.friends' => [
        'name' => 'Friends',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => [],
        'description' => 'Mutual friend requests between platform users (not in the original brief — added per explicit request, Stage 12a).',
    ],
    'social.feed' => [
        'name' => 'Social Feed',
        'version' => '0.1.0',
        'status' => 'active',
        'dependencies' => ['social.friends'],
        'description' => 'Global activity feed with a per-post friends-only option, likes and comments (not in the original brief — added per explicit request, Stage 12a).',
    ],
];
