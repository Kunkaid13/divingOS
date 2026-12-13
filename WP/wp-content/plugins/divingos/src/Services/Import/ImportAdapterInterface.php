<?php

declare(strict_types=1);

namespace DivingOS\Services\Import;

/**
 * Abstraction over a dive-computer/logbook-app export format (brief §23:
 * "device adapters, raw import, normalisation to the standard dive
 * model"). A new source format is a new adapter class, never a change to
 * DiveImportService or the standard dive model itself.
 */
interface ImportAdapterInterface
{
    /** True if $extractedDir looks like this adapter's export format. */
    public function supports(string $extractedDir): bool;

    public function deviceLabel(): string;

    /**
     * @return array{
     *   sites: array<string, array{name: string, country: ?string, region: ?string, latitude: ?float, longitude: ?float, water_body_type: ?string, external_uuid: ?string}>,
     *   dives: array<int, array{external_uuid: string, dive_number: ?int, dive_date: string, start_time: ?string, duration_minutes: ?int, max_depth_m: ?float, avg_depth_m: ?float, water_temp_c: ?float, air_temp_c: ?float, start_pressure_bar: ?float, end_pressure_bar: ?float, cylinder_size: ?float, cylinder_unit: ?string, buddy: ?string, dive_master: ?string, notes: ?string, computer: ?string, site_key: ?string, signature_file: ?string, signature_role: ?string, signature_signer_name: ?string}>
     * }
     */
    public function parse(string $extractedDir): array;
}
