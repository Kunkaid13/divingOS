<?php

declare(strict_types=1);

namespace DivingOS\Services\Import;

/**
 * DiveMate (confitek.com) export — a zip containing a SQLite `.ddb`
 * database plus loose signature/photo PNGs referenced from its `Pictures`
 * table by `LogID` (a real FK to `Logbook.ID`, not a naming convention —
 * confirmed against a real export before writing this).
 *
 * Units: DiveMate's export used to build this adapter stores depth (m),
 * pressure (bar), temperature (°C), and tank size (litres) already in
 * metric — consistent with every field's actual values (e.g. pressures in
 * the 150-200 range only make sense as bar, not psi). No unit-system flag
 * was found in the export to branch on, so metric is assumed; an export in
 * imperial units would need this adapter extended, not a new one, since
 * the format is otherwise identical.
 */
final class DiveMateImportAdapter implements ImportAdapterInterface
{
    public function supports(string $extractedDir): bool
    {
        return $this->findDdbFile($extractedDir) !== null;
    }

    public function deviceLabel(): string
    {
        return 'DiveMate';
    }

    public function parse(string $extractedDir): array
    {
        $ddbPath = $this->findDdbFile($extractedDir);
        if ($ddbPath === null) {
            throw new \InvalidArgumentException('No DiveMate (.ddb) database found in this file.');
        }

        $db = new \PDO('sqlite:' . $ddbPath);
        $db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $sites = $this->parseSites($db);
        $signaturesByLogId = $this->findSignaturesByLogId($db, $extractedDir);
        $dives = $this->parseDives($db, $signaturesByLogId);

        return ['sites' => $sites, 'dives' => $dives];
    }

    private function findDdbFile(string $dir): ?string
    {
        foreach (glob($dir . '/*.ddb') ?: [] as $path) {
            return $path;
        }

        return null;
    }

    /** @return array<string, array> keyed by Place.ID (as string) so dives can reference it */
    private function parseSites(\PDO $db): array
    {
        $sites = [];
        $stmt = $db->query('SELECT * FROM Place');
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $sites[(string) $row['ID']] = [
                'name' => trim((string) $row['Place']) !== '' ? trim((string) $row['Place']) : 'Unnamed site',
                'country' => $this->nullIfBlank($row['Country'] ?? null),
                'region' => $this->nullIfBlank($row['Region'] ?? null),
                'latitude' => $this->parseDms($row['Lat'] ?? null),
                'longitude' => $this->parseDms($row['Lon'] ?? null),
                'water_body_type' => $this->waterBodyType($row['Water'] ?? null),
                'external_uuid' => $this->nullIfBlank($row['UUID'] ?? null),
            ];
        }

        return $sites;
    }

    /** @return array<int, array{path: string, buddy: ?string, dive_master: ?string}> keyed by Logbook.ID */
    private function findSignaturesByLogId(\PDO $db, string $extractedDir): array
    {
        $stmt = $db->query(
            "SELECT p.LogID, p.Path, l.Buddy, l.Divemaster
             FROM Pictures p JOIN Logbook l ON l.ID = p.LogID
             WHERE p.LogID IS NOT NULL AND p.Path LIKE '%Signature%'"
        );

        $byLogId = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $filename = basename((string) $row['Path']);
            if (!is_file($extractedDir . '/' . $filename)) {
                continue; // referenced in the export but the actual image wasn't included in this zip
            }
            $byLogId[(int) $row['LogID']] = [
                'path' => $filename,
                'buddy' => $this->nullIfBlank($row['Buddy'] ?? null),
                'dive_master' => $this->nullIfBlank($row['Divemaster'] ?? null),
            ];
        }

        return $byLogId;
    }

    private function parseDives(\PDO $db, array $signaturesByLogId): array
    {
        $dives = [];
        $stmt = $db->query('SELECT * FROM Logbook ORDER BY Divedate ASC, Entrytime ASC');
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $logId = (int) $row['ID'];
            $sig = $signaturesByLogId[$logId] ?? null;

            $dives[] = [
                'external_uuid' => (string) $row['UUID'],
                'dive_number' => $this->nullIfEmptyInt($row['Number'] ?? null),
                'dive_date' => (string) $row['Divedate'],
                'start_time' => $this->nullIfBlank($row['Entrytime'] ?? null),
                'duration_minutes' => $this->nullIfEmptyFloat($row['Divetime'] ?? null) !== null ? (int) round((float) $row['Divetime']) : null,
                'max_depth_m' => $this->nullIfEmptyFloat($row['Depth'] ?? null),
                'avg_depth_m' => $this->nullIfEmptyFloat($row['DepthAvg'] ?? null),
                'water_temp_c' => $this->nullIfEmptyFloat($row['Watertemp'] ?? null),
                'air_temp_c' => $this->nullIfEmptyFloat($row['Airtemp'] ?? null),
                'start_pressure_bar' => $this->nullIfEmptyFloat($row['PresS'] ?? null),
                'end_pressure_bar' => $this->nullIfEmptyFloat($row['PresE'] ?? null),
                'cylinder_size' => $this->nullIfEmptyFloat($row['Tanksize'] ?? null),
                'cylinder_unit' => $this->nullIfEmptyFloat($row['Tanksize'] ?? null) !== null ? 'liters' : null,
                'buddy' => $this->nullIfBlank($row['Buddy'] ?? null),
                'dive_master' => $this->nullIfBlank($row['Divemaster'] ?? null),
                'notes' => $this->nullIfBlank($row['Comments'] ?? null),
                'computer' => $this->nullIfBlank($row['Computer'] ?? null),
                'site_key' => (int) ($row['PlaceID'] ?? 0) > 0 ? (string) $row['PlaceID'] : null,
                'signature_file' => $sig['path'] ?? null,
                'signature_role' => $this->signatureRole($sig),
                'signature_signer_name' => $this->signatureSignerName($sig),
            ];
        }

        return $dives;
    }

    /**
     * DiveMate attaches one signature image per dive, not one per role —
     * inferred here from whichever of Buddy/Divemaster is actually filled
     * in on that dive. When both are filled (an ambiguous case, seen on a
     * handful of real dives), it's attributed to the dive master as the
     * more likely official sign-off; when neither is filled, no role can
     * be inferred and the image is imported as a plain dive photo instead
     * of a mis-attributed signature (see DiveImportService).
     */
    private function signatureRole(?array $sig): ?string
    {
        if ($sig === null) {
            return null;
        }
        if ($sig['dive_master'] !== null) {
            return 'dive_master';
        }
        if ($sig['buddy'] !== null) {
            return 'buddy';
        }

        return null;
    }

    private function signatureSignerName(?array $sig): ?string
    {
        if ($sig === null) {
            return null;
        }

        return $sig['dive_master'] ?? $sig['buddy'];
    }

    private function waterBodyType(mixed $code): ?string
    {
        return match ((int) $code) {
            1 => 'Ocean',
            2 => 'Landlocked',
            default => null,
        };
    }

    /** "27°33'16.04"S" -> -27.554455... (decimal degrees) */
    private function parseDms(mixed $value): ?float
    {
        $value = trim((string) $value);
        if ($value === '' || !preg_match('/^(\d+)\D+(\d+)\D+([\d.]+)\D*([NSEW])$/u', $value, $m)) {
            return null;
        }

        [, $degrees, $minutes, $seconds, $hemisphere] = $m;
        $decimal = (float) $degrees + ((float) $minutes / 60) + ((float) $seconds / 3600);

        return in_array($hemisphere, ['S', 'W'], true) ? -$decimal : $decimal;
    }

    private function nullIfBlank(mixed $value): ?string
    {
        $str = trim((string) $value);

        return $str !== '' ? $str : null;
    }

    private function nullIfEmptyFloat(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $float = (float) $value;

        return $float !== 0.0 ? $float : null;
    }

    private function nullIfEmptyInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $int = (int) $value;

        return $int !== 0 ? $int : null;
    }
}
