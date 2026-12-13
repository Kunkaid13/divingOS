<?php

declare(strict_types=1);

namespace DivingOS\Modules\Species;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\DiveSites\DiveSiteSpeciesService;

/**
 * Bulk import of species (fish, corals, invertebrates…) from a spreadsheet.
 * Rows are staged as JSON for review first; commit() then creates the diver's
 * own species, fills blanks on species they already own, and applies the
 * "wanted" flag and dive-site links to catalogue species too.
 */
final class SpeciesImportService
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_ROWS = 2000;

    /** Spreadsheet column → field. Headers compared lower-cased with spaces/dashes as underscores. */
    private const COLUMN_ALIASES = [
        'name' => 'common_name', 'common_name' => 'common_name', 'species' => 'common_name', 'species_name' => 'common_name', 'common' => 'common_name',
        'scientific_name' => 'scientific_name', 'scientific' => 'scientific_name', 'latin_name' => 'scientific_name', 'latin' => 'scientific_name', 'binomial' => 'scientific_name',
        'category' => 'category', 'type' => 'category', 'kind' => 'category',
        'family' => 'family',
        'group' => 'group', 'parent' => 'group', 'parent_group' => 'group', 'group_name' => 'group',
        'is_group' => 'is_group',
        'description' => 'description', 'desc' => 'description', 'about' => 'description',
        'habitat' => 'habitat',
        'depth_min' => 'depth_range_min_m', 'depth_min_m' => 'depth_range_min_m', 'min_depth' => 'depth_range_min_m', 'min_depth_m' => 'depth_range_min_m', 'depth_range_min_m' => 'depth_range_min_m',
        'depth_max' => 'depth_range_max_m', 'depth_max_m' => 'depth_range_max_m', 'max_depth' => 'depth_range_max_m', 'max_depth_m' => 'depth_range_max_m', 'depth_range_max_m' => 'depth_range_max_m',
        'depth' => 'depth_range', 'depth_range' => 'depth_range', 'depth_range_m' => 'depth_range', 'depth_m' => 'depth_range',
        'distribution' => 'geographic_distribution', 'geographic_distribution' => 'geographic_distribution', 'range' => 'geographic_distribution', 'region' => 'geographic_distribution',
        'identification' => 'identification_notes', 'identification_notes' => 'identification_notes', 'id_notes' => 'identification_notes', 'what_to_look_for' => 'identification_notes', 'id_tips' => 'identification_notes',
        'similar_species' => 'similar_species', 'similar' => 'similar_species', 'lookalikes' => 'similar_species',
        'typical_encounter' => 'typical_encounter_info', 'typical_encounter_info' => 'typical_encounter_info', 'encounter' => 'typical_encounter_info', 'behaviour' => 'typical_encounter_info', 'behavior' => 'typical_encounter_info',
        'conservation' => 'conservation_status', 'conservation_status' => 'conservation_status', 'iucn' => 'conservation_status', 'iucn_status' => 'conservation_status',
        'difficulty' => 'difficulty', 'difficulty_to_spot' => 'difficulty',
        'notes' => 'notes', 'comment' => 'notes', 'comments' => 'notes',
        'aliases' => 'aliases', 'alias' => 'aliases', 'other_names' => 'aliases', 'also_known_as' => 'aliases', 'aka' => 'aliases',
        'wanted' => 'wanted', 'want_to_see' => 'wanted', 'bucket_list' => 'wanted',
        'dive_sites' => 'dive_sites', 'sites' => 'dive_sites', 'found_at' => 'dive_sites', 'dive_site' => 'dive_sites', 'where' => 'dive_sites',
    ];

    public const TEMPLATE_HEADERS = ['common_name', 'scientific_name', 'category', 'family', 'group', 'description', 'habitat', 'depth_min_m', 'depth_max_m', 'distribution', 'identification_notes', 'similar_species', 'typical_encounter_info', 'conservation_status', 'difficulty', 'aliases', 'wanted', 'dive_sites', 'notes'];

    /** Free-text category words → category. Checked after an exact category name. */
    private const CATEGORY_SYNONYMS = [
        'Coral' => ['coral', 'hard coral', 'soft coral', 'stony coral', 'sea fan', 'gorgonian', 'sea whip', 'whip coral', 'black coral', 'anemone', 'sea anemone', 'cnidarian', 'zoanthid', 'sea pen'],
        'Fish' => ['fish', 'reef fish', 'bony fish', 'eel', 'moray'],
        'Shark' => ['shark', 'sharks'],
        'Ray' => ['ray', 'rays', 'stingray', 'skate', 'manta'],
        'Turtle' => ['turtle', 'turtles', 'reptile', 'sea turtle'],
        'Mammal' => ['mammal', 'marine mammal', 'dolphin', 'whale', 'cetacean', 'seal', 'dugong'],
        'Cephalopod' => ['cephalopod', 'octopus', 'squid', 'cuttlefish'],
        'Crustacean' => ['crustacean', 'shrimp', 'crab', 'lobster', 'prawn'],
        'Mollusc' => ['mollusc', 'mollusk', 'nudibranch', 'sea slug', 'snail', 'shell', 'gastropod', 'bivalve', 'clam'],
        'Flora' => ['flora', 'plant', 'seaweed', 'algae', 'seagrass', 'kelp'],
        'Other' => ['other', 'invertebrate', 'echinoderm', 'starfish', 'sea star', 'feather star', 'urchin', 'sea cucumber', 'sponge', 'jellyfish', 'worm', 'tunicate', 'sea squirt'],
    ];

    public static function templateCsv(): string
    {
        $rows = [
            self::TEMPLATE_HEADERS,
            ['Potato bass', 'Epinephelus tukula', 'Fish', 'Serranidae', '', 'Huge grouper with dark potato-shaped blotches.', 'Caves and ledges on coastal reefs', '10', '150', 'Indo-Pacific', 'Massive spotted head in a cave mouth', 'Brown-marbled grouper', 'Often curious and approaches divers', 'Least Concern', 'Moderate', 'Potato grouper; Potato cod', 'yes', 'Doodles Reef | Common', ''],
            ['Whip coral', 'Junceella sp.', 'Coral', 'Ellisellidae', '', 'Long, unbranched coral whips growing out from the reef.', 'Reef walls and ledges', '10', '60', 'Indo-Pacific', 'Single thin stems, often red, orange or white', 'Wire coral', 'Check the stems for gobies and shrimp', '', 'Easy', 'Sea whip', '', 'Anchor Reef | Common', ''],
        ];
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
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
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'tsv', 'txt', ''], true)) {
            throw new \InvalidArgumentException('Unsupported file type. Save the spreadsheet as .csv first.');
        }

        return self::stage($accountId, basename((string) $file['name']), (string) file_get_contents($file['tmp_name']));
    }

    /** Stages already-read contents (a pasted list or an uploaded file). */
    public static function stage(int $accountId, string $filename, string $contents): string
    {
        $rows = self::parse($contents);
        if ($rows === []) {
            throw new \InvalidArgumentException('No species were found.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new \InvalidArgumentException('That file has ' . count($rows) . ' species. Import at most ' . self::MAX_ROWS . ' at a time.');
        }

        self::cleanupOldStages();
        $token = bin2hex(random_bytes(12));
        if (!is_dir(self::stageDir())) {
            mkdir(self::stageDir(), 0775, true);
        }
        file_put_contents(self::stagePath($token), json_encode([
            'account_id' => $accountId,
            'filename' => $filename,
            'rows' => $rows,
        ], JSON_THROW_ON_ERROR));

        return $token;
    }

    /**
     * A spreadsheet with a header row, or a plain list with one species name per line.
     *
     * @return array<int, array<string, mixed>> normalised rows with 'errors' and 'warnings'
     */
    public static function parse(string $contents): array
    {
        $contents = trim(preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents);
        $lines = preg_split('/\r\n|\r|\n/', $contents) ?: [];
        if ($contents === '' || $lines === []) {
            return [];
        }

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
        fwrite($handle, $contents);
        rewind($handle);
        $header = fgetcsv($handle, 0, $delimiter) ?: [];
        $fields = array_map(static fn ($h) => self::COLUMN_ALIASES[self::headerKey((string) $h)] ?? null, $header);

        $raw = [];
        if (!in_array('common_name', $fields, true)) {
            // No recognised header: treat it as a plain list, one name per line.
            if (count(array_filter($fields)) > 0 || $best > 1) {
                fclose($handle);
                throw new \InvalidArgumentException('The spreadsheet needs a "common_name" (or "name") column. Download the template to see the expected columns.');
            }
            foreach ($lines as $line) {
                $name = trim($line, " \t\"'•-*");
                if ($name !== '') {
                    $raw[] = ['common_name' => $name];
                }
            }
        } else {
            while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
                if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                    continue;
                }
                $row = [];
                foreach ($fields as $i => $field) {
                    if ($field !== null && isset($cells[$i]) && trim((string) $cells[$i]) !== '' && !isset($row[$field])) {
                        $row[$field] = trim((string) $cells[$i]);
                    }
                }
                $raw[] = $row;
            }
        }
        fclose($handle);

        return array_map([self::class, 'normalise'], $raw);
    }

    private static function headerKey(string $header): string
    {
        $key = strtolower(trim($header));
        $key = preg_replace('/\s*\((m|metres|meters)\)\s*$/', '_m', $key) ?? $key;
        $key = preg_replace('/[^a-z0-9]+/', '_', $key) ?? $key;

        return trim($key, '_');
    }

    /** @param array<string, string> $raw */
    private static function normalise(array $raw): array
    {
        $errors = [];
        $warnings = [];
        $str = static fn (?string $v, int $max = 0) => $v === null || trim($v) === '' ? null : ($max > 0 ? mb_substr(trim($v), 0, $max) : trim($v));

        $name = (string) ($str($raw['common_name'] ?? null, 150) ?? '');
        if ($name === '') {
            $errors[] = 'No name';
        }

        $category = null;
        if (isset($raw['category'])) {
            $category = self::category($raw['category']);
            if ($category === null) {
                $warnings[] = 'Unknown category "' . $raw['category'] . '", guessed instead';
            }
        }
        $categoryGuessed = false;
        if ($category === null && $name !== '') {
            $category = DiveSiteSpeciesService::guessCategory($name);
            $categoryGuessed = true;
        }

        $min = self::number($raw['depth_range_min_m'] ?? null);
        $max = self::number($raw['depth_range_max_m'] ?? null);
        if (isset($raw['depth_range']) && preg_match('/(\d+(?:[.,]\d+)?)\s*(?:-|–|to)\s*(\d+(?:[.,]\d+)?)/u', $raw['depth_range'], $m)) {
            $min ??= (float) str_replace(',', '.', $m[1]);
            $max ??= (float) str_replace(',', '.', $m[2]);
        } elseif (isset($raw['depth_range'])) {
            $max ??= self::number($raw['depth_range']);
        }
        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        $difficulty = self::pick($raw['difficulty'] ?? null, SpeciesService::DIFFICULTIES, ['hard' => 'Difficult', 'very hard' => 'Very Difficult', 'medium' => 'Moderate']);
        if (isset($raw['difficulty']) && $difficulty === null) {
            $warnings[] = 'Difficulty "' . $raw['difficulty'] . '" ignored';
        }
        $conservation = self::pick($raw['conservation_status'] ?? null, SpeciesService::CONSERVATION_STATUSES, [
            'lc' => 'Least Concern', 'nt' => 'Near Threatened', 'vu' => 'Vulnerable', 'en' => 'Endangered',
            'cr' => 'Critically Endangered', 'ew' => 'Extinct in the Wild', 'ex' => 'Extinct', 'dd' => 'Data Deficient', 'ne' => 'Not Evaluated',
        ]);
        if (isset($raw['conservation_status']) && $conservation === null) {
            $warnings[] = 'Conservation status "' . $raw['conservation_status'] . '" ignored';
        }

        $wanted = null;
        if (isset($raw['wanted'])) {
            $wanted = in_array(strtolower($raw['wanted']), ['1', 'y', 'yes', 'true', 'x', '✓', 'wanted'], true);
        }

        $sites = [];
        foreach (preg_split('/\s*;\s*|\n/', (string) ($raw['dive_sites'] ?? '')) ?: [] as $part) {
            $siteName = trim($part);
            if ($siteName === '') {
                continue;
            }
            $likelihood = null;
            if (preg_match('/^(.*?)\s*(?:\|\s*|\()\s*([a-z]+)\s*\)?$/i', $siteName, $m)) {
                $guess = ucfirst(strtolower($m[2]));
                if (in_array($guess, DiveSiteSpeciesService::LIKELIHOODS, true)) {
                    $siteName = trim($m[1]);
                    $likelihood = $guess;
                }
            }
            $sites[] = ['name' => $siteName, 'likelihood' => $likelihood];
        }

        $aliases = array_values(array_unique(array_filter(array_map('trim', preg_split('/\s*[;|]\s*/', (string) ($raw['aliases'] ?? '')) ?: []))));

        return [
            'common_name' => $name,
            'scientific_name' => $str($raw['scientific_name'] ?? null, 150),
            'category' => $category,
            'category_guessed' => $categoryGuessed,
            'family' => $str($raw['family'] ?? null, 100),
            'group' => $str($raw['group'] ?? null),
            'is_group' => isset($raw['is_group']) && in_array(strtolower($raw['is_group']), ['1', 'y', 'yes', 'true', 'x'], true),
            'description' => $str($raw['description'] ?? null),
            'habitat' => $str($raw['habitat'] ?? null, 150),
            'depth_range_min_m' => $min,
            'depth_range_max_m' => $max,
            'geographic_distribution' => $str($raw['geographic_distribution'] ?? null),
            'identification_notes' => $str($raw['identification_notes'] ?? null),
            'similar_species' => $str($raw['similar_species'] ?? null),
            'typical_encounter_info' => $str($raw['typical_encounter_info'] ?? null),
            'conservation_status' => $conservation,
            'difficulty' => $difficulty,
            'notes' => $str($raw['notes'] ?? null),
            'aliases' => $aliases,
            'wanted' => $wanted,
            'dive_sites' => $sites,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    public static function category(string $value): ?string
    {
        $v = strtolower(trim($value));
        foreach (SpeciesService::CATEGORIES as $category) {
            if ($v === strtolower($category)) {
                return $category;
            }
        }
        foreach (self::CATEGORY_SYNONYMS as $category => $words) {
            foreach ($words as $word) {
                if ($v === $word || $v === $word . 's' || $v === $word . 'es') {
                    return $category;
                }
            }
        }

        return null;
    }

    /** @param string[] $options @param array<string, string> $synonyms */
    private static function pick(?string $value, array $options, array $synonyms = []): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = strtolower(trim($value));
        foreach ($options as $option) {
            if ($v === strtolower($option)) {
                return $option;
            }
        }

        return $synonyms[$v] ?? null;
    }

    private static function number(?string $value): ?float
    {
        if ($value === null || !preg_match('/-?\d+(?:[.,]\d+)?/', $value, $m)) {
            return null;
        }

        return abs((float) str_replace(',', '.', $m[0]));
    }

    /**
     * Staged rows annotated with the species and dive sites they match.
     *
     * @return array{filename: string, rows: array<int, array<string, mixed>>}|null
     */
    public static function preview(string $token, int $accountId): ?array
    {
        $stage = self::load($token, $accountId);
        if ($stage === null) {
            return null;
        }

        $siteStmt = Connection::pdo()->prepare('SELECT id, name FROM dive_sites WHERE account_id = ?');
        $siteStmt->execute([$accountId]);
        $sitesByName = [];
        foreach ($siteStmt->fetchAll() as $site) {
            $sitesByName[mb_strtolower(trim((string) $site['name']))] = ['id' => (int) $site['id'], 'name' => $site['name']];
        }

        $seen = [];
        foreach ($stage['rows'] as $i => $row) {
            $match = null;
            if ($row['common_name'] !== '') {
                $id = DiveSiteSpeciesService::findByName($row['common_name'], $accountId);
                if ($id === null && $row['scientific_name'] !== null) {
                    $id = DiveSiteSpeciesService::findByName($row['scientific_name'], $accountId);
                }
                foreach ($row['aliases'] as $alias) {
                    $id ??= DiveSiteSpeciesService::findByName($alias, $accountId);
                }
                if ($id !== null) {
                    $species = SpeciesService::find($id, $accountId);
                    if ($species !== null) {
                        $match = [
                            'id' => $id,
                            'name' => $species['common_name'],
                            'own' => SpeciesService::isEditable($species, $accountId),
                        ];
                    }
                }
                $key = mb_strtolower($row['common_name']);
                if (isset($seen[$key]) && $row['errors'] === []) {
                    $stage['rows'][$i]['errors'][] = 'Repeated in this file (row ' . ($seen[$key] + 1) . ')';
                }
                $seen[$key] ??= $i;
            }
            $stage['rows'][$i]['match'] = $match;

            foreach ($row['dive_sites'] as $j => $site) {
                $stage['rows'][$i]['dive_sites'][$j]['site'] = $sitesByName[mb_strtolower($site['name'])] ?? null;
            }
        }

        return $stage;
    }

    /**
     * @param int[] $selected row indexes to import
     * @param string $existing 'skip' | 'fill' (fill blank fields of your own species; catalogue species get wanted/site links only)
     * @return array{created: int, updated: int, skipped: int, linked: int}
     */
    public static function commit(string $token, int $accountId, int $userId, array $selected, string $existing): array
    {
        $stage = self::preview($token, $accountId);
        if ($stage === null) {
            throw new \InvalidArgumentException('This import has expired. Upload the file again.');
        }

        $selected = array_flip(array_map('intval', $selected));
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'linked' => 0];

        // Groups first, so members later in the file can be filed under them.
        $order = array_keys($stage['rows']);
        usort($order, static fn ($a, $b) => (int) $stage['rows'][$b]['is_group'] <=> (int) $stage['rows'][$a]['is_group'] ?: $a <=> $b);

        foreach ($order as $i) {
            $row = $stage['rows'][$i];
            if (!isset($selected[$i]) || $row['errors'] !== []) {
                $result['skipped']++;
                continue;
            }

            $match = $row['match'];
            if ($match === null) {
                // A group created earlier in this import may now match.
                $existingId = DiveSiteSpeciesService::findByName($row['common_name'], $accountId);
                if ($existingId !== null) {
                    $species = SpeciesService::find($existingId, $accountId);
                    $match = ['id' => $existingId, 'name' => $species['common_name'] ?? '', 'own' => SpeciesService::isEditable($species, $accountId)];
                }
            }

            if ($match === null) {
                $input = self::toInput($row);
                $input['parent_species_id'] = self::parentId($row, $accountId);
                $species = SpeciesService::create($accountId, $userId, $input);
                $speciesId = (int) $species['id'];
                foreach ($row['aliases'] as $alias) {
                    SpeciesService::addAlias($speciesId, $accountId, $alias);
                }
                $result['created']++;
                $changed = true;
            } else {
                if ($existing !== 'fill') {
                    $result['skipped']++;
                    continue;
                }
                $speciesId = (int) $match['id'];
                $changed = false;
                if ($match['own']) {
                    $changed = self::fillBlanks($speciesId, $accountId, $userId, $row);
                }
            }

            if ($row['wanted'] !== null) {
                $before = SpeciesTrackingService::getTracking($speciesId, $accountId);
                SpeciesTrackingService::setWanted($speciesId, $accountId, $row['wanted']);
                $changed = $changed || (bool) ($before['is_wanted'] ?? false) !== $row['wanted'];
            }
            foreach ($row['dive_sites'] as $site) {
                if (($site['site'] ?? null) !== null && DiveSiteSpeciesService::link((int) $site['site']['id'], $accountId, $speciesId, $site['likelihood'])) {
                    $result['linked']++;
                    $changed = true;
                }
            }
            if ($match !== null) {
                $result[$changed ? 'updated' : 'skipped']++;
            }
        }

        @unlink(self::stagePath($token));

        return $result;
    }

    /** Fills empty fields of the diver's own species and adds new aliases. @return bool whether anything changed */
    private static function fillBlanks(int $speciesId, int $accountId, int $userId, array $row): bool
    {
        $current = SpeciesService::find($speciesId, $accountId);
        if ($current === null) {
            return false;
        }

        $merged = [];
        $changed = false;
        $incoming = self::toInput($row);
        foreach ($incoming as $field => $value) {
            $have = $current[$field] ?? null;
            $merged[$field] = $have;
            if (($have === null || $have === '') && $value !== null && $value !== '' && $field !== 'common_name') {
                $merged[$field] = $value;
                $changed = true;
            }
        }
        // Keep the guessed category only if the species had none.
        if ($row['category_guessed'] && !empty($current['category'])) {
            $merged['category'] = $current['category'];
        }
        $merged['common_name'] = $current['common_name'];
        $merged['is_group'] = (int) $current['is_group'];
        $merged['parent_species_id'] = $current['parent_species_id'] ?: self::parentId($row, $accountId);
        if ((int) ($merged['parent_species_id'] ?? 0) !== (int) ($current['parent_species_id'] ?? 0)) {
            $changed = true;
        }

        if ($changed) {
            SpeciesService::update($speciesId, $accountId, $userId, $merged);
        }

        $known = array_map('mb_strtolower', array_column(SpeciesService::listAliases($speciesId), 'common_name'));
        foreach ($row['aliases'] as $alias) {
            if (!in_array(mb_strtolower($alias), $known, true) && mb_strtolower($alias) !== mb_strtolower((string) $current['common_name'])) {
                SpeciesService::addAlias($speciesId, $accountId, $alias);
                $changed = true;
            }
        }

        return $changed;
    }

    private static function parentId(array $row, int $accountId): ?int
    {
        if ($row['is_group']) {
            return null;
        }
        if ($row['group'] !== null) {
            $id = DiveSiteSpeciesService::findByName($row['group'], $accountId);
            if ($id !== null) {
                return $id;
            }
        }

        return DiveSiteSpeciesService::guessParent($row['common_name'], $accountId);
    }

    private static function toInput(array $row): array
    {
        $input = [];
        foreach (['common_name', 'scientific_name', 'category', 'family', 'description', 'habitat', 'depth_range_min_m', 'depth_range_max_m',
                  'geographic_distribution', 'identification_notes', 'similar_species', 'typical_encounter_info', 'conservation_status', 'difficulty', 'notes'] as $field) {
            $value = $row[$field] ?? null;
            $input[$field] = $value === null ? null : (string) $value;
        }
        $input['is_group'] = !empty($row['is_group']) ? 1 : 0;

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
        return storage_path('imports/species');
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
