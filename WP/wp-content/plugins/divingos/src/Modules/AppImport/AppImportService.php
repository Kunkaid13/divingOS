<?php

declare(strict_types=1);

namespace DivingOS\Modules\AppImport;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;
use DivingOS\Modules\BucketList\BucketListService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveLog\DiveSignatureService;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\DiveSites\DiveSiteSpeciesService;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Goals\GoalService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Species\SpeciesTrackingService;
use DivingOS\Modules\Trips\TripGearService;
use DivingOS\Modules\Trips\TripService;

/**
 * Imports the export file made by the divingOS phone app. The file is JSON:
 * {format, version, exported_at, data: {table: [rows]}}. Rows use this site's
 * own column names, and links between records are "<thing>_uuid" keys.
 *
 * Each record is matched, in order: by the link saved at an earlier import,
 * then by what it obviously is (a dive at the same time, a site with the same
 * name). Otherwise it is added. Existing records follow three rules:
 *  - not changed on the phone since the last import: left alone;
 *  - changed on the phone only: the phone's values are used;
 *  - changed in both places, or matched for the first time: only empty fields
 *    are filled in, unless the user chose to let the phone win.
 * Empty values on the phone never erase anything here, and nothing is deleted.
 *
 * A row may carry `website_seen_at`: when the phone last took in this site's version (see AppExportService).
 * Edits made here before that moment have been seen on the phone, so they don't count as a change in both places.
 */
final class AppImportService
{
    public const FORMAT = 'divingos-app-export';
    public const VERSION = 1;
    /** The log requires a site name; this stands in when the app has none. */
    public const NO_SITE = 'Imported dive (site unknown)';
    public const MAX_BYTES = 30 * 1024 * 1024;

    /** Review-screen sections, in display order. */
    public const GROUPS = [
        'dives' => 'Dives',
        'sites' => 'Dive sites',
        'trips' => 'Trips',
        'species' => 'Species and sightings',
        'bucket' => 'Bucket list',
        'gear' => 'Equipment and servicing',
        'certifications' => 'Certifications',
        'goals' => 'Goals',
    ];

    /** Never taken from a file, whatever it contains. */
    public const PROTECTED = [
        'id', 'account_id', 'user_id', 'created_at', 'updated_at', 'external_uuid', 'raw_import_id', 'review_status', 'source',
        'created_by_user_id', 'promoted_from_account_id', 'promoted_by_user_id', 'promoted_at', 'media_id',
    ];

    private const TRIP = ['trip_id' => ['trip_uuid', 'trips', true]];

    /**
     * Processed in this order, so everything a record links to comes first.
     *  links:    column => [key in the file, entity, required]
     *  self:     link to the same table, set once all rows exist
     *  natural:  columns that identify the same record when there is no saved link
     */
    public const ENTITIES = [
        'dive_sites' => ['group' => 'sites', 'label' => 'dive sites', 'required' => ['name'], 'natural' => ['name']],
        'species' => ['group' => 'species', 'label' => 'species', 'required' => ['common_name'], 'self' => ['parent_species_id', 'parent_species_uuid']],
        'dive_site_species' => ['group' => 'sites', 'label' => 'species at sites',
            'links' => ['dive_site_id' => ['dive_site_uuid', 'dive_sites', true], 'species_id' => ['species_uuid', 'species', true]]],
        'equipment' => ['group' => 'gear', 'label' => 'equipment items', 'required' => ['equipment_type'], 'defaults' => ['status' => 'Active'],
            'natural' => ['equipment_type', 'manufacturer', 'model', 'serial_number']],
        'equipment_maintenance' => ['group' => 'gear', 'label' => 'service records', 'required' => ['service_date'], 'defaults' => ['maintenance_type' => 'Service'],
            'natural' => ['service_date', 'maintenance_type'], 'links' => ['equipment_id' => ['equipment_uuid', 'equipment', true]]],
        'trips' => ['group' => 'trips', 'label' => 'trips', 'required' => ['name'], 'defaults' => ['status' => 'Planning'], 'natural' => ['name', 'start_date']],
        'trip_destination_options' => ['group' => 'trips', 'label' => 'destination options', 'required' => ['name'], 'natural' => ['name'], 'links' => self::TRIP],
        'trip_candidate_sites' => ['group' => 'trips', 'label' => 'sites being considered', 'required' => ['name'], 'natural' => ['name'],
            'links' => self::TRIP + ['linked_dive_site_id' => ['dive_site_uuid', 'dive_sites', false]]],
        'trip_accommodation_options' => ['group' => 'trips', 'label' => 'accommodation options', 'required' => ['name'], 'defaults' => ['type' => 'Resort'],
            'natural' => ['name'], 'links' => self::TRIP],
        'trip_planning_items' => ['group' => 'trips', 'label' => 'checklist steps', 'required' => ['section', 'item_text'], 'natural' => ['item_text'], 'links' => self::TRIP],
        'trip_packing_items' => ['group' => 'trips', 'label' => 'packing items', 'required' => ['item_name'], 'natural' => ['item_name'], 'links' => self::TRIP],
        'trip_gear_items' => ['group' => 'trips', 'label' => 'trip gear items', 'required' => ['item_name'], 'defaults' => ['status' => 'owned'], 'natural' => ['item_name'],
            'links' => self::TRIP + ['linked_equipment_id' => ['equipment_uuid', 'equipment', false]]],
        'trip_budget_categories' => ['group' => 'trips', 'label' => 'budget amounts', 'required' => ['category', 'planned_amount'], 'natural' => ['category'], 'links' => self::TRIP],
        'trip_costs' => ['group' => 'trips', 'label' => 'costs', 'required' => ['amount'], 'defaults' => ['category' => 'Other'],
            'natural' => ['cost_date', 'amount', 'description'], 'links' => self::TRIP],
        'dives' => ['group' => 'dives', 'label' => 'dives', 'required' => ['dive_date'],
            'links' => ['dive_site_id' => ['dive_site_uuid', 'dive_sites', false], 'trip_id' => ['trip_uuid', 'trips', false]]],
        'dive_equipment' => ['group' => 'dives', 'label' => 'gear used on dives',
            'links' => ['dive_id' => ['dive_uuid', 'dives', true], 'equipment_id' => ['equipment_uuid', 'equipment', true]]],
        'dive_signatures' => ['group' => 'dives', 'label' => 'signatures', 'natural' => ['role'], 'links' => ['dive_id' => ['dive_uuid', 'dives', true]]],
        'species_encounters' => ['group' => 'species', 'label' => 'sightings', 'required' => ['encounter_date'], 'natural' => ['encounter_date'],
            'links' => ['species_id' => ['species_uuid', 'species', true], 'dive_id' => ['dive_uuid', 'dives', false], 'dive_site_id' => ['dive_site_uuid', 'dive_sites', false]]],
        'certifications' => ['group' => 'certifications', 'label' => 'certifications', 'required' => ['name'], 'natural' => ['name', 'issue_date'],
            'self' => ['previous_certification_id', 'previous_certification_uuid']],
        'goals' => ['group' => 'goals', 'label' => 'goals', 'required' => ['title'], 'defaults' => ['goal_type' => 'custom', 'status' => 'active'],
            'natural' => ['title', 'goal_type'], 'links' => ['related_certification_id' => ['related_certification_uuid', 'certifications', false]]],
        'species_goals' => ['group' => 'goals', 'label' => 'species goals', 'required' => ['title', 'target_count'], 'defaults' => ['status' => 'active'], 'natural' => ['title']],
        'bucket_list_items' => ['group' => 'bucket', 'label' => 'bucket-list items', 'required' => ['title'],
            'defaults' => ['category' => 'Other', 'priority' => 'Someday', 'status' => 'not_started'], 'natural' => ['title'],
            'links' => ['linked_dive_site_id' => ['dive_site_uuid', 'dive_sites', false], 'linked_dive_id' => ['dive_uuid', 'dives', false]]],
    ];

    private int $accountId;
    private int $userId;
    private bool $dryRun;
    private bool $phoneWins;
    /** @var string[] */
    private array $groups;
    /** @var array<string, array<string, int>> entity => uuid => record id (negative while only reviewing) */
    private array $ids = [];
    private int $nextFakeId = -1;
    /** @var array<string, array<string, array>> */
    private static array $columns = [];
    /** @var array<string, true> */
    private array $warnings = [];

    private function __construct(int $accountId, int $userId, bool $dryRun, bool $phoneWins, array $groups)
    {
        $this->accountId = $accountId;
        $this->userId = $userId;
        $this->dryRun = $dryRun;
        $this->phoneWins = $phoneWins;
        $this->groups = $groups;
    }

    // --- staging -------------------------------------------------------------

    public static function stage(int $accountId, string $filename, string $contents): string
    {
        if (strlen($contents) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('That file is larger than 30 MB.');
        }
        self::decode($contents);

        foreach (glob(self::dir() . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
        if (!is_dir(self::dir())) {
            mkdir(self::dir(), 0775, true);
        }
        $token = bin2hex(random_bytes(12));
        file_put_contents(self::dir() . "/{$token}.json", json_encode(
            ['account_id' => $accountId, 'filename' => $filename, 'contents' => $contents],
            JSON_THROW_ON_ERROR
        ));

        return $token;
    }

    /** What an import would do: nothing is written. */
    public static function preview(string $token, int $accountId, int $userId): ?array
    {
        $stage = self::load($token, $accountId);
        if ($stage === null) {
            return null;
        }
        $file = self::decode($stage['contents']);
        $result = (new self($accountId, $userId, true, false, array_keys(self::GROUPS)))->run($file['data']);

        return ['filename' => $stage['filename'], 'exported_at' => $file['exported_at'] ?? null] + $result;
    }

    /** @param string[] $groups keys of GROUPS to import */
    public static function commit(string $token, int $accountId, int $userId, array $groups, bool $phoneWins): array
    {
        $stage = self::load($token, $accountId);
        if ($stage === null) {
            throw new \InvalidArgumentException('That import has expired. Upload the file again.');
        }
        $groups = array_values(array_intersect(array_keys(self::GROUPS), $groups));
        if ($groups === []) {
            throw new \InvalidArgumentException('Choose at least one thing to import.');
        }
        $file = self::decode($stage['contents']);

        $pdo = Connection::pdo();
        $pdo->beginTransaction();
        try {
            $result = (new self($accountId, $userId, false, $phoneWins, $groups))->run($file['data']);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AuditLogger::log('app_import.committed', $accountId, $userId, 'app_import', null, $result['totals']);
        self::cancel($token, $accountId);

        return $result;
    }

    public static function cancel(string $token, int $accountId): void
    {
        if (self::load($token, $accountId) !== null) {
            @unlink(self::dir() . "/{$token}.json");
        }
    }

    private static function decode(string $contents): array
    {
        $file = json_decode((string) preg_replace('/^\xEF\xBB\xBF/', '', $contents), true);
        if (is_array($file) && ($file['format'] ?? null) === AppExportService::FORMAT) {
            throw new \InvalidArgumentException('That file was made by this website, for the phone. In the app, open the menu (⋮) and choose "Import from the website".');
        }
        if (!is_array($file) || ($file['format'] ?? null) !== self::FORMAT || !is_array($file['data'] ?? null)) {
            throw new \InvalidArgumentException("That isn't a divingOS app export. In the app, open the menu (⋮) and choose \"Export for the website\".");
        }
        if ((int) ($file['version'] ?? 0) > self::VERSION) {
            throw new \InvalidArgumentException('That file was made by a newer version of the app. Update divingOS on this site first.');
        }

        return $file;
    }

    private static function load(string $token, int $accountId): ?array
    {
        $path = self::dir() . "/{$token}.json";
        if (!preg_match('/^[a-f0-9]{24}$/', $token) || !is_file($path)) {
            return null;
        }
        $stage = json_decode((string) file_get_contents($path), true);

        return is_array($stage) && (int) ($stage['account_id'] ?? 0) === $accountId ? $stage : null;
    }

    private static function dir(): string
    {
        return storage_path('imports/app');
    }

    // --- import ----------------------------------------------------------------

    /** @return array{groups: array, totals: array{new: int, updated: int, unchanged: int, skipped: int}, warnings: string[]} */
    private function run(array $data): array
    {
        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        $totals = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];

        foreach (self::ENTITIES as $entity => $def) {
            $rows = array_values(array_filter((array) ($data[$entity] ?? []), 'is_array'));
            if ($rows === []) {
                continue;
            }
            $write = in_array($def['group'], $this->groups, true);
            $counts = ['label' => $def['label'], 'new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'names' => []];
            foreach ($rows as $row) {
                $outcome = $this->row($entity, $def, $row, $write);
                if (!$write) {
                    continue;
                }
                $counts[$outcome]++;
                $totals[$outcome]++;
                if ($outcome === 'new' && count($counts['names']) < 12 && ($name = self::describe($entity, $row)) !== null) {
                    $counts['names'][] = $name;
                }
            }
            if ($write) {
                if (isset($def['self'])) {
                    $this->linkWithin($entity, $def['self'], $rows);
                }
                $groups[$def['group']][$entity] = $counts;
            }
        }

        return ['groups' => $groups, 'totals' => $totals, 'warnings' => array_keys($this->warnings)];
    }

    /** @return string new, updated, unchanged or skipped */
    private function row(string $entity, array $def, array $row, bool $write): string
    {
        $uuid = is_string($row['uuid'] ?? null) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $row['uuid']) ? $row['uuid'] : null;

        $links = [];
        foreach ($def['links'] ?? [] as $column => [$key, $target, $required]) {
            $links[$column] = is_string($row[$key] ?? null) ? ($this->ids[$target][$row[$key]] ?? null) : null;
            if ($required && $links[$column] === null) {
                return 'skipped'; // what it belongs to wasn't imported
            }
        }

        $values = $this->values($entity, $row, $write);
        $saved = $uuid !== null ? $this->savedLink($entity, $uuid) : null;
        $existing = $saved['record'] ?? $this->findSame($entity, $def, $values + $links, $row);

        if ($existing !== null && $uuid !== null) {
            $this->ids[$entity][$uuid] = (int) $existing['id'];
        }
        if (!$write) {
            return 'unchanged'; // only looked up, so ticked sections can still link to it
        }

        // Includes which links could be made, so a dive imported without its trip is completed once the trip is.
        // Leaves out the dive number: the app renumbers by date, so one older dive would make every later one look changed.
        $hash = sha1((string) json_encode([array_diff_key($row, ['dive_number' => 1, 'website_seen_at' => 1]), array_map('is_null', $links)]));
        if ($existing !== null) {
            $changed = $this->update($entity, $existing, $values, $links, $saved, $hash, $row);
            $this->remember($entity, $uuid, (int) $existing['id'], $hash, $row);

            return $changed ? 'updated' : 'unchanged';
        }

        foreach ($def['required'] ?? [] as $column) {
            if (!isset($values[$column]) || $values[$column] === '') {
                $this->warn(self::describe($entity, $row), 'left out, because it has no ' . str_replace('_', ' ', $column));

                return 'skipped';
            }
        }
        $id = $this->insert($entity, $def, $values, $links, $row);
        if ($id === null) {
            return 'skipped';
        }
        if ($uuid !== null) {
            $this->ids[$entity][$uuid] = $id;
            $this->remember($entity, $uuid, $id, $hash, $row);
        }

        return 'new';
    }

    private function insert(string $entity, array $def, array $values, array $links, array $row): ?int
    {
        if ($entity === 'dive_signatures') {
            return $this->sign($row, $links);
        }
        if ($entity === 'dives' && isset($values['dive_number'])
            && $this->record('SELECT id FROM dives WHERE account_id = ? AND dive_number = ?', [$this->accountId, $values['dive_number']]) !== null) {
            unset($values['dive_number']); // numbers are unique per logbook: keep the dive, leave the number to the diver
            $this->warn(self::describe($entity, $row), 'that number is already used in your log, so this dive has no number');
        }
        if ($this->dryRun) {
            return $this->nextFakeId--;
        }

        $values += $links + ($def['defaults'] ?? []);
        if ($entity === 'dives') {
            $values += ['dive_site_name' => self::NO_SITE];
            $values['source'] = ($row['source'] ?? '') === 'computer_import' ? 'computer_import' : 'manual';
        }
        if (!empty($values['is_selected'])
            && $this->record("SELECT id FROM `{$entity}` WHERE trip_id = ? AND is_selected = 1", [$values['trip_id']]) !== null) {
            $values['is_selected'] = 0; // this site keeps one choice per trip: the first one wins
        }

        $columns = self::columns($entity);
        if (isset($columns['account_id'])) {
            $values['account_id'] = $this->accountId;
        }
        if (isset($columns['user_id'])) {
            $values['user_id'] = $this->userId;
        }
        if ($entity === 'species') {
            $values['created_by_user_id'] = $this->userId;
            $values['review_status'] = 'pending';
        }
        $values['created_at'] = date('Y-m-d H:i:s');

        $names = array_keys($values);
        Connection::pdo()->prepare(
            "INSERT INTO `{$entity}` (`" . implode('`, `', $names) . '`) VALUES (' . implode(', ', array_fill(0, count($names), '?')) . ')'
        )->execute(array_values($values));
        $id = (int) Connection::pdo()->lastInsertId();

        if ($entity === 'species') {
            $this->track($id, $row, false);
            foreach (preg_split('/\s*;\s*/', (string) ($row['aliases'] ?? '')) ?: [] as $alias) {
                SpeciesService::addAlias($id, $this->accountId, mb_substr($alias, 0, 150));
            }
        }
        $this->reindex($entity, $id);

        return $id;
    }

    /** @return bool true when something changed (or would) */
    private function update(string $entity, array $existing, array $values, array $links, ?array $saved, string $hash, array $row): bool
    {
        if ($entity === 'dive_signatures') {
            return false; // a signature already on the site is never replaced
        }
        if ($saved !== null && $saved['row_hash'] === $hash && !$this->phoneWins) {
            return false; // nothing changed on the phone since the last import
        }
        $synced = self::lastSynced($saved, $row);
        $editedHere = $synced === null || (($existing['updated_at'] ?? null) !== null && $existing['updated_at'] > $synced);
        $replace = $this->phoneWins || !$editedHere;

        $tracked = $entity === 'species' && $this->track((int) $existing['id'], $row, $replace);
        if ($entity === 'species' && $existing['account_id'] === null) {
            return $tracked; // the official catalogue isn't edited from a phone, only your own wanted flag and notes
        }

        $columns = self::columns($entity);
        $changes = [];
        foreach ($values + $links as $column => $value) {
            if ($value === null) {
                continue;
            }
            $have = $existing[$column] ?? null;
            $blank = $have === null || $have === '' || ($columns[$column]['type'] === 'bool' && !(int) $have);
            $keep = !$replace || $column === 'dive_number'; // the number a dive has on the website stays
            if (($keep && !$blank) || self::same($have, $value, $columns[$column]['type'])) {
                continue;
            }
            $changes[$column] = $value;
        }
        if (isset($changes['dive_number'])
            && $this->record('SELECT id FROM dives WHERE account_id = ? AND dive_number = ?', [$this->accountId, $changes['dive_number']]) !== null) {
            unset($changes['dive_number']);
        }
        if (!empty($changes['is_selected'])
            && $this->record("SELECT id FROM `{$entity}` WHERE trip_id = ? AND is_selected = 1", [$existing['trip_id']]) !== null) {
            unset($changes['is_selected']);
        }
        if ($changes === []) {
            return $tracked;
        }
        if ($this->dryRun) {
            return true;
        }

        $set = implode(', ', array_map(static fn ($c) => "`{$c}` = ?", array_keys($changes)));
        if (isset($columns['updated_at'])) {
            $set .= ', updated_at = NOW()';
        }
        Connection::pdo()->prepare("UPDATE `{$entity}` SET {$set} WHERE id = ?")->execute([...array_values($changes), $existing['id']]);
        $this->reindex($entity, (int) $existing['id']);

        return true;
    }

    /** When both sides last agreed on this record, or null if they never have (an empty hash is a link made by an export). */
    private static function lastSynced(?array $saved, array $row): ?string
    {
        $seen = $row['website_seen_at'] ?? null;
        $times = [];
        if ($saved !== null && $saved['row_hash'] !== '') {
            $times[] = $saved['imported_at'];
        }
        if ($saved !== null && is_string($seen) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $seen)) {
            $times[] = $seen;
        }

        return $times === [] ? null : max($times);
    }

    /** "Builds on" / "belongs to" links between rows of one table, once they all exist. */
    private function linkWithin(string $entity, array $self, array $rows): void
    {
        if ($this->dryRun) {
            return;
        }
        [$column, $key] = $self;
        foreach ($rows as $row) {
            $id = $this->ids[$entity][(string) ($row['uuid'] ?? '')] ?? null;
            $target = $this->ids[$entity][(string) ($row[$key] ?? '')] ?? null;
            if ($id === null || $target === null || $id === $target) {
                continue;
            }
            Connection::pdo()->prepare("UPDATE `{$entity}` SET `{$column}` = ? WHERE id = ? AND account_id = ? AND `{$column}` IS NULL")
                ->execute([$target, $id, $this->accountId]);
        }
    }

    // --- matching --------------------------------------------------------------

    /** @return array{record: array, row_hash: string, imported_at: string}|null */
    private function savedLink(string $entity, string $uuid): ?array
    {
        $link = $this->record(
            'SELECT record_id, row_hash, imported_at FROM app_import_links WHERE account_id = ? AND entity = ? AND app_uuid = ?',
            [$this->accountId, $entity, $uuid]
        );
        if ($link === null) {
            return null;
        }
        $record = $this->record("SELECT * FROM `{$entity}` WHERE id = ?", [$link['record_id']]);
        // A record deleted here is simply imported again; another account's is never touched.
        if ($record === null || (isset($record['account_id']) && (int) $record['account_id'] !== $this->accountId)) {
            return null;
        }

        return ['record' => $record, 'row_hash' => $link['row_hash'], 'imported_at' => $link['imported_at']];
    }

    private function findSame(string $entity, array $def, array $values, array $row): ?array
    {
        if ($entity === 'species') {
            foreach (['scientific_name', 'common_name'] as $column) {
                $id = isset($values[$column]) ? DiveSiteSpeciesService::findByName((string) $values[$column], $this->accountId) : null;
                if ($id !== null) {
                    return $this->record('SELECT * FROM species WHERE id = ?', [$id]);
                }
            }

            return null;
        }
        if ($entity === 'dives') {
            return $this->sameDive($values);
        }
        if ($entity === 'equipment' && isset($values['serial_number'])) {
            $match = $this->record('SELECT * FROM equipment WHERE account_id = ? AND serial_number = ? LIMIT 1', [$this->accountId, $values['serial_number']]);
            if ($match !== null) {
                return $match;
            }
        }

        $where = [];
        $params = [];
        if (isset(self::columns($entity)['account_id'])) {
            $where[] = 'account_id = ?';
            $params[] = $this->accountId;
        }
        foreach ($def['links'] ?? [] as $column => [, , $required]) {
            if (!$required) {
                continue;
            }
            if ($values[$column] < 0) {
                return null; // its parent is new too, so this can't exist yet
            }
            $where[] = "`{$column}` = ?";
            $params[] = $values[$column];
        }
        if ($entity === 'species_encounters') {
            $where[] = 'dive_id <=> ?';
            $params[] = $values['dive_id'] ?? null;
        }
        foreach ($def['natural'] ?? [] as $column) {
            $where[] = "`{$column}` <=> ?";
            $params[] = $values[$column] ?? null;
        }

        return $this->record("SELECT * FROM `{$entity}` WHERE " . implode(' AND ', $where) . ' ORDER BY id LIMIT 1', $params);
    }

    /** Same day and a start within 10 minutes; without start times, the same depth and length. */
    private function sameDive(array $v): ?array
    {
        if (!isset($v['dive_date'])) {
            return null;
        }
        if (isset($v['start_time'])) {
            $match = $this->record(
                'SELECT * FROM dives WHERE account_id = ? AND dive_date = ? AND start_time IS NOT NULL
                    AND ABS(TIME_TO_SEC(start_time) - TIME_TO_SEC(?)) <= 600
                  ORDER BY ABS(TIME_TO_SEC(start_time) - TIME_TO_SEC(?)) LIMIT 1',
                [$this->accountId, $v['dive_date'], $v['start_time'], $v['start_time']]
            );
            if ($match !== null) {
                return $match;
            }
        }
        if (!isset($v['max_depth_m'], $v['duration_minutes'])) {
            return null;
        }

        return $this->record(
            'SELECT * FROM dives WHERE account_id = ? AND dive_date = ? AND (start_time IS NULL OR ? IS NULL)
                AND ABS(max_depth_m - ?) <= 0.2 AND ABS(CAST(duration_minutes AS SIGNED) - ?) <= 1 LIMIT 1',
            [$this->accountId, $v['dive_date'], $v['start_time'] ?? null, $v['max_depth_m'], $v['duration_minutes']]
        );
    }

    private function remember(string $entity, ?string $uuid, int $id, string $hash, array $row): void
    {
        if ($this->dryRun || $uuid === null) {
            return;
        }
        unset($row['png_base64'], $row['website_seen_at']);
        Connection::pdo()->prepare(
            'INSERT INTO app_import_links (account_id, entity, app_uuid, record_id, row_hash, row_values, imported_at) VALUES (?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE record_id = VALUES(record_id), row_hash = VALUES(row_hash), row_values = VALUES(row_values), imported_at = NOW()'
        )->execute([$this->accountId, $entity, $uuid, $id, $hash, json_encode($row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION)]);
    }

    // --- species, signatures, search -------------------------------------------

    /** The account's own wanted flag and notes. Returns true when something changed (or would). */
    private function track(int $speciesId, array $row, bool $replace): bool
    {
        $have = SpeciesTrackingService::getTracking($speciesId, $this->accountId);
        $wanted = !empty($row['is_wanted']);
        $setWanted = array_key_exists('is_wanted', $row) && $wanted !== (bool) ($have['is_wanted'] ?? false) && ($wanted || $replace);
        $notes = trim((string) ($row['tracking_notes'] ?? ''));
        $oldNotes = (string) ($have['notes'] ?? '');
        $setNotes = $notes !== '' && $notes !== $oldNotes && ($oldNotes === '' || $replace);

        if (!$this->dryRun && $setWanted) {
            SpeciesTrackingService::setWanted($speciesId, $this->accountId, $wanted);
        }
        if (!$this->dryRun && $setNotes) {
            SpeciesTrackingService::updateNotes($speciesId, $this->accountId, $notes);
        }

        return $setWanted || $setNotes;
    }

    private function sign(array $row, array $links): ?int
    {
        $role = (string) ($row['role'] ?? '');
        $name = mb_substr(trim((string) ($row['signer_name'] ?? '')), 0, 150);
        $png = base64_decode((string) ($row['png_base64'] ?? ''), true);
        $info = $png !== false && $png !== '' ? @getimagesizefromstring($png) : false;
        if (!in_array($role, DiveSignatureService::ROLES, true) || $name === '' || $info === false || $info[2] !== IMAGETYPE_PNG) {
            $this->warn('A signature', 'left out, because the name or the image is missing');

            return null;
        }
        if ($this->dryRun) {
            return $this->nextFakeId--;
        }
        $signature = DiveSignatureService::save($links['dive_id'], $this->accountId, $this->userId, $role, $name, 'data:image/png;base64,' . base64_encode($png));

        return (int) $signature['id'];
    }

    /** Keeps the site search in step, with the same titles the module services use. */
    private function reindex(string $entity, int $id): void
    {
        if (!in_array($entity, ['dives', 'dive_sites', 'species', 'equipment', 'trips', 'certifications'], true)) {
            return;
        }
        $r = $this->record("SELECT * FROM `{$entity}` WHERE id = ?", [$id]);
        [$type, $title, $body] = match ($entity) {
            'dives' => ['dive', 'Dive' . ($r['dive_number'] ? " #{$r['dive_number']}" : '') . " — {$r['dive_site_name']}", "{$r['buddy']} {$r['dive_master']}\n{$r['notes']}"],
            'dive_sites' => ['dive_site', $r['name'], "{$r['description']}\n{$r['notes']}"],
            'species' => ['species', $r['common_name'] . ($r['scientific_name'] ? " ({$r['scientific_name']})" : ''),
                $r['description'] . ' ' . implode(' ', array_column(SpeciesService::listAliases($id), 'common_name'))],
            'equipment' => ['equipment', trim("{$r['manufacturer']} {$r['model']} {$r['equipment_type']}"), (string) $r['notes']],
            'trips' => ['trip', trim("{$r['name']} — {$r['destination']}"), "{$r['notes']} {$r['destination']}"],
            'certifications' => ['certification', trim("{$r['agency']} {$r['name']}"), (string) $r['notes']],
        };
        SearchService::index($type, $id, $this->accountId, $title, trim($body) !== '' ? trim($body) : null);
    }

    // --- values ------------------------------------------------------------------

    /** The row's values that belong in this table, converted to what its columns can hold. */
    private function values(string $entity, array $row, bool $warn): array
    {
        $out = [];
        foreach (self::columns($entity) as $column => $info) {
            if (in_array($column, self::PROTECTED, true) || $info['link'] || !array_key_exists($column, $row)) {
                continue;
            }
            $value = $row[$column];
            if ($value === null || is_array($value) || ($value !== false && trim((string) $value) === '')) {
                continue;
            }
            $fitted = self::fit($value, $info);
            $allowed = self::allowed($entity, $column);
            if ($fitted === null || ($allowed !== null && !in_array($fitted, $allowed, true))) {
                if ($warn) {
                    $this->warn(self::describe($entity, $row), str_replace('_', ' ', $column) . ' "' . mb_strimwidth((string) $value, 0, 40, '…') . '" isn\'t valid, so it was ignored');
                }
                continue;
            }
            if ($warn && $info['type'] === 'string' && mb_strlen(trim((string) $value)) > $info['limit']) {
                $this->warn(self::describe($entity, $row), str_replace('_', ' ', $column) . " was shortened to {$info['limit']} characters");
            }
            $out[$column] = $fitted;
        }

        return $out;
    }

    public static function fit(mixed $value, array $info): string|int|float|null
    {
        if (is_bool($value)) {
            $value = $value ? 1 : 0;
        }
        $text = trim((string) $value);
        switch ($info['type']) {
            case 'string':
                return mb_substr($text, 0, $info['limit']);
            case 'text':
                return mb_strcut($text, 0, 65000);
            case 'enum':
                return in_array($text, $info['options'], true) ? $text : null;
            case 'bool':
                return in_array(strtolower($text), ['1', 'true', 'yes'], true) ? 1 : 0;
            case 'int':
                return is_numeric($text) && (float) $text >= $info['min'] && (float) $text <= $info['max'] ? (int) round((float) $text) : null;
            case 'decimal':
                return is_numeric($text) && abs((float) $text) < $info['max'] ? round((float) $text, $info['scale']) : null;
            case 'date':
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($text, 0, 10));

                return $d !== false && $d->format('Y-m-d') === substr($text, 0, 10) ? $d->format('Y-m-d') : null;
            case 'time':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $text) ? (strlen($text) === 5 ? $text . ':00' : $text) : null;
            case 'datetime':
                $t = strtotime($text);

                return $t !== false ? date('Y-m-d H:i:s', $t) : null;
        }

        return null;
    }

    public static function same(mixed $have, mixed $value, string $type): bool
    {
        if ($have === null) {
            return false;
        }

        return in_array($type, ['int', 'decimal', 'bool'], true) ? abs((float) $have - (float) $value) < 0.0000001 : self::unixLines($have) === self::unixLines($value);
    }

    /** Browsers send line breaks as CR LF, phones as LF. */
    private static function unixLines(mixed $text): string
    {
        return str_replace("\r\n", "\n", (string) $text);
    }

    /** Fixed choices the module services enforce themselves. */
    private static function allowed(string $entity, string $column): ?array
    {
        return [
            'dive_sites.water_body_type' => DiveSiteService::WATER_BODY_TYPES,
            'dive_site_species.likelihood' => DiveSiteSpeciesService::LIKELIHOODS,
            'species.category' => SpeciesService::CATEGORIES,
            'species.difficulty' => SpeciesService::DIFFICULTIES,
            'equipment.status' => EquipmentService::STATUSES,
            'trips.status' => TripService::STATUSES,
            'trip_planning_items.section' => TripService::PLANNING_SECTIONS,
            'trip_gear_items.status' => TripGearService::STATUSES,
            'trip_budget_categories.category' => TripService::COST_CATEGORIES,
            'trip_costs.category' => TripService::COST_CATEGORIES,
            'dives.cylinder_unit' => ['liters', 'cuft'],
            'goals.goal_type' => GoalService::TYPES,
            'goals.status' => GoalService::STATUSES,
            'goals.dive_type_filter' => DiveService::DIVE_TYPES,
            'species_goals.status' => GoalService::STATUSES,
            'species_goals.category_filter' => SpeciesService::CATEGORIES,
            'bucket_list_items.category' => BucketListService::CATEGORIES,
            'bucket_list_items.priority' => BucketListService::PRIORITIES,
            'bucket_list_items.status' => BucketListService::STATUSES,
        ]["{$entity}.{$column}"] ?? null;
    }

    /** Column types read from the database itself, so a new column needs no change here. */
    public static function columns(string $table): array
    {
        if (isset(self::$columns[$table])) {
            return self::$columns[$table];
        }
        $links = array_keys(self::ENTITIES[$table]['links'] ?? []);
        if (isset(self::ENTITIES[$table]['self'])) {
            $links[] = self::ENTITIES[$table]['self'][0];
        }
        $out = [];
        foreach (Connection::pdo()->query("SHOW COLUMNS FROM `{$table}`")->fetchAll() as $c) {
            $type = strtolower((string) $c['Type']);
            $info = ['type' => 'text'];
            if (preg_match('/^(?:var)?char\((\d+)\)/', $type, $m)) {
                $info = ['type' => 'string', 'limit' => (int) $m[1]];
            } elseif (preg_match('/^enum\((.+)\)/i', (string) $c['Type'], $m)) {
                $info = ['type' => 'enum', 'options' => str_getcsv($m[1], ',', "'")];
            } elseif (str_starts_with($type, 'tinyint(1)')) {
                $info = ['type' => 'bool'];
            } elseif (preg_match('/^(tiny|small|medium|big)?int/', $type, $m)) {
                $max = ['tiny' => 127, 'small' => 32767, 'medium' => 8388607][$m[1] ?? ''] ?? 2147483647;
                $unsigned = str_contains($type, 'unsigned');
                $info = ['type' => 'int', 'min' => $unsigned ? 0 : -$max, 'max' => $unsigned ? $max * 2 : $max];
            } elseif (preg_match('/^decimal\((\d+),(\d+)\)/', $type, $m)) {
                $info = ['type' => 'decimal', 'scale' => (int) $m[2], 'max' => 10 ** ((int) $m[1] - (int) $m[2])];
            } elseif (in_array($type, ['date', 'time', 'datetime'], true)) {
                $info = ['type' => $type];
            }
            $out[$c['Field']] = $info + ['link' => in_array($c['Field'], $links, true)];
        }

        return self::$columns[$table] = $out;
    }

    private static function describe(string $entity, array $row): ?string
    {
        $text = static fn (string $key) => isset($row[$key]) && is_scalar($row[$key]) ? trim((string) $row[$key]) : '';
        if ($entity === 'dives') {
            return trim('Dive' . ($text('dive_number') !== '' ? ' #' . $text('dive_number') : '') . ' ' . $text('dive_date') . ' ' . $text('dive_site_name'));
        }
        if ($entity === 'equipment') {
            return trim($text('manufacturer') . ' ' . $text('model')) ?: $text('equipment_type');
        }
        foreach (['name', 'common_name', 'title', 'item_name', 'item_text', 'description', 'service_date', 'encounter_date', 'category', 'signer_name'] as $key) {
            if ($text($key) !== '') {
                return mb_strimwidth($text($key), 0, 80, '…');
            }
        }

        return null;
    }

    private function warn(?string $what, string $message): void
    {
        $this->warnings[(($what ?? '') !== '' ? $what : 'One record') . ': ' . $message] = true;
    }

    private function record(string $sql, array $params): ?array
    {
        $stmt = Connection::pdo()->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row ?: null;
    }
}
