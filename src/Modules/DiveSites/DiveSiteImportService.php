<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveSites;

use DivingOS\Core\Database\Connection;

/**
 * Bulk import of dive sites from CSV (spreadsheet), GPX (GPS waypoints) or
 * KML (Google My Maps / Google Earth). Files are parsed into a staged JSON
 * file first so the diver can review rows and duplicates before anything is
 * written; commit() then creates/updates sites through DiveSiteService.
 */
final class DiveSiteImportService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS = 1000;
    /** Sites within this many metres of an existing site count as the same place. */
    private const DUPLICATE_RADIUS_M = 150;

    /** Spreadsheet column → site field. Headers are compared lower-cased with spaces/dashes as underscores. */
    private const COLUMN_ALIASES = [
        'name' => 'name', 'site' => 'name', 'site_name' => 'name', 'dive_site' => 'name', 'title' => 'name',
        'latitude' => 'latitude', 'lat' => 'latitude',
        'longitude' => 'longitude', 'lon' => 'longitude', 'lng' => 'longitude', 'long' => 'longitude',
        'coordinates' => 'coordinates', 'gps' => 'coordinates', 'location_gps' => 'coordinates',
        'country' => 'country',
        'region' => 'region', 'area' => 'region', 'location' => 'region', 'town' => 'region',
        'type' => 'site_type', 'site_type' => 'site_type',
        'water' => 'water_body_type', 'water_body' => 'water_body_type', 'water_body_type' => 'water_body_type', 'environment' => 'water_body_type',
        'depth' => 'depth_m', 'depth_m' => 'depth_m', 'typical_depth' => 'depth_m', 'typical_depth_m' => 'depth_m', 'max_depth' => 'depth_m', 'max_depth_m' => 'depth_m',
        'depth_ft' => 'depth_ft', 'typical_depth_ft' => 'depth_ft', 'max_depth_ft' => 'depth_ft',
        'description' => 'description', 'desc' => 'description', 'about' => 'description',
        'access' => 'access_info', 'access_info' => 'access_info', 'entry' => 'access_info',
        'hazards' => 'hazards', 'dangers' => 'hazards',
        'conditions' => 'conditions_notes', 'conditions_notes' => 'conditions_notes',
        'notes' => 'notes', 'comment' => 'notes', 'comments' => 'notes',
        'species' => 'species', 'marine_life' => 'species', 'species_list' => 'species', 'wildlife' => 'species',
    ];

    public const TEMPLATE_HEADERS = ['name', 'latitude', 'longitude', 'country', 'region', 'site_type', 'water_body_type', 'typical_depth_m', 'description', 'access_info', 'hazards', 'conditions_notes', 'notes', 'species'];

    public static function templateCsv(): string
    {
        $rows = [
            self::TEMPLATE_HEADERS,
            ['Anchor Reef', '', '', 'Mozambique', "Ponta do Ouro (Kev's Ledge)", 'Reef', 'Ocean', '18', 'Inshore sandstone reef with two parallel ledges.', 'Boat dive from Ponta do Ouro', 'Advanced depth (18-21 m)', 'Humpback season Jul-Nov', '', 'Emperor angelfish | Common; Crocodilefish | Rare; Humpback Whale | Seasonal'],
            ['Miracles Quarry', '-25.954600', '28.401500', 'South Africa', 'Gauteng', 'Other', 'Landlocked', '12', '', 'Shore entry', '', '', '', ''],
        ];
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * Parses an uploaded file and stages it for review.
     *
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @return string staging token
     */
    public static function upload(int $accountId, array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('The file did not upload. Try again.');
        }
        if (($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('That file is larger than 5 MB.');
        }

        $contents = (string) file_get_contents($file['tmp_name']);
        $rows = self::parse($contents, (string) $file['name']);
        if ($rows === []) {
            throw new \InvalidArgumentException('No dive sites were found in that file.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \InvalidArgumentException('That file has ' . count($rows) . ' sites. Import at most ' . self::MAX_ROWS . ' at a time.');
        }

        self::cleanupOldStages();
        $token = bin2hex(random_bytes(12));
        $dir = self::stageDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents(self::stagePath($token), json_encode([
            'account_id' => $accountId,
            'filename' => basename((string) $file['name']),
            'rows' => $rows,
        ], JSON_THROW_ON_ERROR));

        return $token;
    }

    /** @return array<int, array<string, mixed>> normalised rows, each with an 'errors' list */
    public static function parse(string $contents, string $filename): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $trimmed = ltrim($contents);

        if ($ext === 'gpx' || ($ext !== 'csv' && str_contains(substr($trimmed, 0, 500), '<gpx'))) {
            $raw = self::parseGpx($contents);
        } elseif ($ext === 'kml' || ($ext !== 'csv' && str_contains(substr($trimmed, 0, 500), '<kml'))) {
            $raw = self::parseKml($contents);
        } elseif ($ext === 'csv' || $ext === 'txt' || $ext === 'tsv' || $ext === '') {
            $raw = self::parseCsv($contents);
        } else {
            throw new \InvalidArgumentException('Unsupported file type. Use .csv, .gpx or .kml (a .kmz must be unzipped first).');
        }

        return array_map([self::class, 'normalise'], $raw);
    }

    /** @return array<int, array<string, string>> */
    private static function parseCsv(string $contents): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($contents)) ?: [];
        if (count($lines) < 2) {
            throw new \InvalidArgumentException('The spreadsheet needs a header row and at least one site.');
        }

        // Pick the delimiter that splits the header row into the most columns.
        $delimiter = ',';
        $best = 0;
        foreach ([',', ';', "\t"] as $candidate) {
            $count = count(str_getcsv($lines[0], $candidate));
            if ($count > $best) {
                $best = $count;
                $delimiter = $candidate;
            }
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, trim($contents));
        rewind($handle);

        $header = fgetcsv($handle, 0, $delimiter) ?: [];
        $fields = array_map(static fn ($h) => self::COLUMN_ALIASES[self::headerKey((string) $h)] ?? null, $header);
        if (!in_array('name', $fields, true)) {
            throw new \InvalidArgumentException('The spreadsheet needs a "name" column. Download the template to see the expected columns.');
        }

        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                continue; // blank line
            }
            $row = [];
            foreach ($fields as $i => $field) {
                if ($field !== null && isset($cells[$i]) && trim((string) $cells[$i]) !== '' && !isset($row[$field])) {
                    $row[$field] = trim((string) $cells[$i]);
                }
            }
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private static function headerKey(string $header): string
    {
        $key = strtolower(trim($header));
        $key = preg_replace('/\s*\((m|ft|metres|meters|feet)\)\s*$/', '_$1', $key) ?? $key;
        $key = str_replace(['metres', 'meters', 'feet'], ['m', 'm', 'ft'], $key);

        return trim(preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key, '_');
    }

    private static function loadXml(string $contents): \SimpleXMLElement
    {
        if (preg_match('/<!DOCTYPE/i', $contents)) {
            throw new \InvalidArgumentException('That file contains a DOCTYPE, which is not allowed.');
        }
        $previous = libxml_use_internal_errors(true);
        // Drop namespaces so GPX 1.0/1.1 and KML 2.2 (with or without prefixes) read the same way.
        $clean = preg_replace('/\sxmlns(:\w+)?="[^"]*"/', '', $contents) ?? $contents;
        $clean = preg_replace('/<(\/?)\w+:(\w+)/', '<$1$2', $clean) ?? $clean;
        $xml = simplexml_load_string($clean, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            throw new \InvalidArgumentException('That file could not be read as GPX/KML.');
        }

        return $xml;
    }

    /** @return array<int, array<string, string>> */
    private static function parseGpx(string $contents): array
    {
        $xml = self::loadXml($contents);
        $rows = [];
        foreach ($xml->xpath('//wpt') ?: [] as $wpt) {
            $row = [
                'name' => trim((string) $wpt->name),
                'latitude' => (string) $wpt['lat'],
                'longitude' => (string) $wpt['lon'],
            ];
            $desc = trim(strip_tags((string) $wpt->desc));
            $cmt = trim(strip_tags((string) $wpt->cmt));
            if ($desc !== '') {
                $row['description'] = $desc;
            }
            if ($cmt !== '' && $cmt !== $desc) {
                $row['notes'] = $cmt;
            }
            if (trim((string) $wpt->type) !== '') {
                $row['site_type'] = trim((string) $wpt->type);
            }
            $rows[] = array_filter($row, static fn ($v) => $v !== '');
        }

        return $rows;
    }

    /** @return array<int, array<string, string>> */
    private static function parseKml(string $contents): array
    {
        $xml = self::loadXml($contents);
        $rows = [];
        foreach ($xml->xpath('//Placemark') ?: [] as $placemark) {
            $coords = trim((string) ($placemark->Point->coordinates ?? ''));
            if ($coords === '') {
                continue; // lines and shapes aren't sites
            }
            $parts = array_map('trim', explode(',', preg_split('/\s+/', $coords)[0]));
            $row = [
                'name' => trim((string) $placemark->name),
                'longitude' => $parts[0] ?? '',
                'latitude' => $parts[1] ?? '',
            ];

            // Google My Maps puts spreadsheet columns into ExtendedData.
            foreach ($placemark->xpath('.//Data') ?: [] as $data) {
                $field = self::COLUMN_ALIASES[self::headerKey((string) $data['name'])] ?? null;
                $value = trim((string) $data->value);
                if ($field !== null && $value !== '' && ($row[$field] ?? '') === '') {
                    $row[$field] = $value;
                }
            }

            $description = (string) $placemark->description;
            if (!isset($row['description']) && trim($description) !== '') {
                $text = preg_replace('/<br\s*\/?>/i', "\n", $description) ?? $description;
                $text = trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($text !== '') {
                    $row['description'] = $text;
                }
            }
            $rows[] = array_filter($row, static fn ($v) => $v !== '');
        }

        return $rows;
    }

    /**
     * Cleans one raw row into site fields (depth in metres) plus a list of problems.
     *
     * @param array<string, string> $raw
     * @return array<string, mixed>
     */
    private static function normalise(array $raw): array
    {
        $errors = [];
        $row = ['name' => mb_substr(trim($raw['name'] ?? ''), 0, 150)];
        if ($row['name'] === '') {
            $errors[] = 'No name';
        }

        $lat = $raw['latitude'] ?? null;
        $lon = $raw['longitude'] ?? null;
        if (($lat === null || $lon === null) && isset($raw['coordinates'])) {
            $pair = preg_split('/[\s,;]+/', trim($raw['coordinates']));
            if (count($pair) >= 2) {
                [$lat, $lon] = [$pair[0], $pair[1]];
            }
        }
        $row['latitude'] = self::coordinate($lat);
        $row['longitude'] = self::coordinate($lon);
        if (($lat !== null && $lat !== '' && $row['latitude'] === null) || ($lon !== null && $lon !== '' && $row['longitude'] === null)) {
            $errors[] = 'Coordinates not understood';
        }
        if ($row['latitude'] !== null && abs($row['latitude']) > 90) {
            $errors[] = 'Latitude must be between -90 and 90';
        }
        if ($row['longitude'] !== null && abs($row['longitude']) > 180) {
            $errors[] = 'Longitude must be between -180 and 180';
        }
        if (($row['latitude'] === null) !== ($row['longitude'] === null)) {
            $errors[] = 'Needs both latitude and longitude';
        }

        $depth = self::number($raw['depth_m'] ?? null);
        if ($depth === null && ($ft = self::number($raw['depth_ft'] ?? null)) !== null) {
            $depth = round($ft * 0.3048, 1);
        }
        $row['typical_depth_m'] = $depth !== null && $depth >= 0 && $depth < 1000 ? $depth : null;

        $row['site_type'] = self::siteType($raw['site_type'] ?? null);
        $row['water_body_type'] = self::waterBody($raw['water_body_type'] ?? null);

        foreach (['country' => 100, 'region' => 100] as $field => $max) {
            $row[$field] = isset($raw[$field]) ? mb_substr($raw[$field], 0, $max) : null;
        }
        foreach (['description', 'access_info', 'hazards', 'conditions_notes', 'notes'] as $field) {
            $row[$field] = $raw[$field] ?? null;
        }

        $row['species'] = self::speciesList($raw['species'] ?? null);
        $row['errors'] = $errors;

        return $row;
    }

    /**
     * "Potato bass | Common; Leopard whipray (Occasional); Nudibranch"
     *
     * @return array<int, array{name: string, likelihood: ?string}>
     */
    private static function speciesList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        $list = [];
        $seen = [];
        foreach (preg_split('/\s*[;\n]\s*/', $value) ?: [] as $entry) {
            $entry = trim($entry, " \t,");
            if ($entry === '') {
                continue;
            }
            $likelihood = null;
            if (preg_match('/^(.*?)\s*(?:\|\s*(\w+)|\((\w+)\))\s*$/u', $entry, $m)) {
                $word = ucfirst(strtolower($m[2] !== '' ? $m[2] : ($m[3] ?? '')));
                if (in_array($word, DiveSiteSpeciesService::LIKELIHOODS, true)) {
                    $entry = trim($m[1]);
                    $likelihood = $word;
                }
            }
            $key = mb_strtolower($entry);
            if ($entry !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $list[] = ['name' => mb_substr($entry, 0, 150), 'likelihood' => $likelihood];
            }
        }

        return $list;
    }

    /** Decimal degrees, or degrees/minutes/seconds like 26°50'12"S. */
    private static function coordinate(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        if (is_numeric(str_replace(',', '.', $value))) {
            return round((float) str_replace(',', '.', $value), 6);
        }
        if (preg_match('/^(-)?\s*(\d+(?:\.\d+)?)\s*[°º d]\s*(?:(\d+(?:\.\d+)?)\s*[\'′m]\s*)?(?:(\d+(?:\.\d+)?)\s*["″s]\s*)?([NSEW])?$/iu', $value, $m)) {
            $deg = (float) $m[2] + (float) ($m[3] ?? 0) / 60 + (float) ($m[4] ?? 0) / 3600;
            $hemi = strtoupper($m[5] ?? '');
            $negative = ($m[1] ?? '') === '-' || $hemi === 'S' || $hemi === 'W';

            return round($negative ? -$deg : $deg, 6);
        }

        return null;
    }

    private static function number(?string $value): ?float
    {
        if ($value === null || !preg_match('/-?\d+(?:[.,]\d+)?/', $value, $m)) {
            return null;
        }

        return (float) str_replace(',', '.', $m[0]);
    }

    private static function siteType(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        foreach (DiveSiteService::SITE_TYPES as $type) {
            if (stripos($value, $type) !== false) {
                return $type;
            }
        }

        return 'Other';
    }

    private static function waterBody(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $value = strtolower($value);
        foreach (['ocean', 'sea', 'salt', 'marine', 'coast'] as $word) {
            if (str_contains($value, $word)) {
                return 'Ocean';
            }
        }
        foreach (['landlocked', 'lake', 'quarry', 'dam', 'river', 'fresh', 'inland', 'spring', 'cenote', 'sinkhole'] as $word) {
            if (str_contains($value, $word)) {
                return 'Landlocked';
            }
        }

        return null;
    }

    /**
     * Staged rows annotated with any existing site they match.
     *
     * @return array{filename: string, rows: array<int, array<string, mixed>>}|null
     */
    public static function preview(string $token, int $accountId): ?array
    {
        $stage = self::load($token, $accountId);
        if ($stage === null) {
            return null;
        }

        $existing = Connection::pdo()->prepare('SELECT id, name, latitude, longitude FROM dive_sites WHERE account_id = ?');
        $existing->execute([$accountId]);
        $sites = $existing->fetchAll();

        foreach ($stage['rows'] as $i => $row) {
            $stage['rows'][$i]['match'] = self::findMatch($row, $sites);
        }

        return $stage;
    }

    /** @param array<int, array> $sites */
    private static function findMatch(array $row, array $sites): ?array
    {
        $name = mb_strtolower(trim((string) $row['name']));
        foreach ($sites as $site) {
            if ($name !== '' && mb_strtolower(trim((string) $site['name'])) === $name) {
                return ['id' => (int) $site['id'], 'name' => $site['name'], 'reason' => 'same name'];
            }
        }
        if ($row['latitude'] !== null && $row['longitude'] !== null) {
            foreach ($sites as $site) {
                if ($site['latitude'] !== null && $site['longitude'] !== null
                    && self::distanceM((float) $row['latitude'], (float) $row['longitude'], (float) $site['latitude'], (float) $site['longitude']) <= self::DUPLICATE_RADIUS_M) {
                    return ['id' => (int) $site['id'], 'name' => $site['name'], 'reason' => 'same spot'];
                }
            }
        }

        return null;
    }

    private static function distanceM(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $r = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }

    /**
     * @param int[] $selected row indexes to import
     * @param string $duplicates 'skip' | 'fill' (fill blank fields of the matching site)
     * @return array{created: int, updated: int, skipped: int}
     */
    public static function commit(string $token, int $accountId, int $userId, array $selected, string $duplicates): array
    {
        $stage = self::preview($token, $accountId);
        if ($stage === null) {
            throw new \InvalidArgumentException('This import has expired. Upload the file again.');
        }

        $selected = array_flip(array_map('intval', $selected));
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($stage['rows'] as $i => $row) {
            if (!isset($selected[$i]) || $row['errors'] !== []) {
                $result['skipped']++;
                continue;
            }

            $input = self::toInput($row);
            if ($row['match'] === null) {
                $site = DiveSiteService::create($accountId, $userId, $input, 'metric');
                self::linkSpecies((int) $site['id'], $accountId, $userId, $row['species'] ?? []);
                $result['created']++;
                continue;
            }

            if ($duplicates !== 'fill') {
                $result['skipped']++;
                continue;
            }

            $current = DiveSiteService::find($row['match']['id'], $accountId);
            if ($current === null) {
                $result['skipped']++;
                continue;
            }
            $merged = self::toInput($current);
            $changed = false;
            foreach ($input as $field => $value) {
                if ($field === 'name' || $value === null || $value === '') {
                    continue;
                }
                if (($merged[$field] ?? null) === null || $merged[$field] === '') {
                    $merged[$field] = $value;
                    $changed = true;
                }
            }
            // Coordinates only arrive as a pair.
            if (($merged['latitude'] === null) !== ($merged['longitude'] === null)) {
                $merged['latitude'] = $merged['longitude'] = null;
            }
            if ($changed) {
                DiveSiteService::update($row['match']['id'], $accountId, $userId, $merged, 'metric');
            }
            $linked = self::linkSpecies($row['match']['id'], $accountId, $userId, $row['species'] ?? []);
            if ($changed || $linked > 0) {
                $result['updated']++;
            } else {
                $result['skipped']++;
            }
        }

        @unlink(self::stagePath($token));

        return $result;
    }

    /** @param array<int, array{name: string, likelihood: ?string}> $species @return int new links made */
    private static function linkSpecies(int $siteId, int $accountId, int $userId, array $species): int
    {
        $linked = 0;
        foreach ($species as $entry) {
            $linked += DiveSiteSpeciesService::linkByName($siteId, $accountId, $userId, $entry['name'], $entry['likelihood'])['linked'] ? 1 : 0;
        }

        return $linked;
    }

    /** Site row/record → DiveSiteService input (metric). */
    private static function toInput(array $row): array
    {
        $input = ['name' => $row['name'] ?? null, 'typical_depth' => isset($row['typical_depth_m']) ? (string) $row['typical_depth_m'] : null];
        foreach (['latitude', 'longitude', 'country', 'region', 'site_type', 'water_body_type', 'description', 'access_info', 'hazards', 'conditions_notes', 'notes'] as $field) {
            $value = $row[$field] ?? null;
            $input[$field] = $value === null ? null : (string) $value;
        }

        return $input;
    }

    public static function cancel(string $token, int $accountId): void
    {
        if (self::load($token, $accountId) !== null) {
            @unlink(self::stagePath($token));
        }
    }

    private static function load(string $token, int $accountId): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $token) || !is_file(self::stagePath($token))) {
            return null;
        }
        $stage = json_decode((string) file_get_contents(self::stagePath($token)), true);
        if (!is_array($stage) || (int) ($stage['account_id'] ?? 0) !== $accountId) {
            return null;
        }

        return $stage;
    }

    private static function stageDir(): string
    {
        return storage_path('imports/sites');
    }

    private static function stagePath(string $token): string
    {
        return self::stageDir() . '/' . $token . '.json';
    }

    private static function cleanupOldStages(): void
    {
        foreach (glob(self::stageDir() . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }
}
