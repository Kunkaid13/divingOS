<?php

declare(strict_types=1);

namespace DivingOS\Modules\AppImport;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Media\StorageService;

/**
 * Makes the file the phone app reads under "Import from the website". It has the
 * same shape as the app's own export (see AppImportService), so each record keeps
 * one uuid on both sides and can travel back and forth without being duplicated.
 *
 * When a record came from the phone and a value has changed here since, the row also
 * carries `was` (the phone's values at that import) and `was_at`. The app uses them
 * to tell "edited on the website" from "edited on the phone".
 */
final class AppExportService
{
    public const FORMAT = 'divingos-website-export';

    private int $accountId;
    private string $now;
    /** @var array<string, array<int, string>> entity => record id => uuid */
    private array $uuids = [];

    private function __construct(int $accountId)
    {
        $this->accountId = $accountId;
        // The database's clock, because it is compared with updated_at. One second back, so an edit made
        // during this very second counts as newer than the file.
        $this->now = (string) Connection::pdo()->query('SELECT NOW() - INTERVAL 1 SECOND')->fetchColumn();
    }

    /** @return array{json: string, counts: array<string, int>} */
    public static function build(int $accountId, int $userId): array
    {
        $pdo = Connection::pdo();
        $pdo->beginTransaction();
        try {
            $result = (new self($accountId))->run();
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        AuditLogger::log('app_export.created', $accountId, $userId, 'app_export', null, $result['counts']);

        return $result;
    }

    /** What a file made now would hold. @return array<string, int> */
    public static function counts(int $accountId): array
    {
        $self = new self($accountId);
        $counts = array_fill_keys(array_values(AppImportService::GROUPS), 0);
        foreach (['dives' => 'dives', 'dive_sites' => 'sites', 'trips' => 'trips', 'species' => 'species', 'bucket_list_items' => 'bucket',
            'equipment' => 'gear', 'certifications' => 'certifications', 'goals' => 'goals', 'species_goals' => 'goals'] as $entity => $group) {
            $counts[AppImportService::GROUPS[$group]] += count($self->records($entity));
        }
        unset($counts[AppImportService::GROUPS['species']]);

        return $counts + ['Species' => count($self->records('species'))];
    }

    private function run(): array
    {
        $data = [];
        $counts = [];
        foreach (AppImportService::ENTITIES as $entity => $def) {
            $records = $this->records($entity);
            if ($records === []) {
                continue;
            }
            $links = $this->links($entity, array_map('intval', array_column($records, 'id')));
            $rows = [];
            foreach ($records as $record) {
                $row = $this->row($entity, $def, $record, $links[(int) $record['id']]);
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
            $data[$entity] = $rows;
            $counts[$entity] = count($rows);
        }

        return [
            'json' => json_encode(
                ['format' => self::FORMAT, 'version' => AppImportService::VERSION, 'exported_at' => $this->now, 'data' => (object) $data],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
            ),
            'counts' => $counts,
        ];
    }

    private function row(string $entity, array $def, array $record, array $link): ?array
    {
        $row = ['uuid' => $link['app_uuid']];
        $sent = $link['row_values'] !== null ? (array) json_decode($link['row_values'], true) : null;
        $was = [];

        foreach (AppImportService::columns($entity) as $column => $info) {
            if ($info['link'] || in_array($column, AppImportService::PROTECTED, true)) {
                continue;
            }
            $value = self::plain($record[$column] ?? null, $info['type']);
            if ($sent !== null) {
                $before = $sent[$column] ?? null;
                $stored = $before === null || is_array($before) || ($before !== false && trim((string) $before) === '') ? null : AppImportService::fit($before, $info);
                if ($value !== null && $stored !== null && AppImportService::same($record[$column], $stored, $info['type'])) {
                    $value = $before; // unchanged here: hand back the phone's own value, not this column's rounding of it
                } elseif ($value !== null && !($before === null && $info['type'] === 'bool' && $value === 0)) {
                    $was[$column] = $before;
                }
            }
            if ($value !== null) {
                $row[$column] = $value;
            }
        }

        $linked = $def['links'] ?? [];
        if (isset($def['self'])) {
            $linked[$def['self'][0]] = [$def['self'][1], $entity, false];
        }
        foreach ($linked as $column => [$key, $target, $required]) {
            $uuid = $record[$column] !== null ? ($this->uuids[$target][(int) $record[$column]] ?? null) : null;
            if ($uuid !== null) {
                $row[$key] = $uuid;
                if ($sent !== null && ($sent[$key] ?? null) !== $uuid) {
                    $was[$key] = $sent[$key] ?? null;
                }
            } elseif ($required) {
                return null;
            }
        }

        if ($entity === 'dives') {
            if (($row['dive_site_name'] ?? null) === AppImportService::NO_SITE) {
                unset($row['dive_site_name'], $was['dive_site_name']);
            }
            $row['source'] = $record['source'] === 'manual' ? 'manual' : 'computer_import';
        }
        if ($entity === 'species') {
            foreach (['aliases' => $record['alias_names'], 'is_wanted' => (int) $record['is_wanted'], 'tracking_notes' => $record['tracking_notes']] as $key => $value) {
                if ($value !== null && $value !== '') {
                    $row[$key] = $value;
                    if ($sent !== null && (string) (($sent[$key] ?? null) ?: '') !== (string) ($value ?: '')) {
                        $was[$key] = $sent[$key] ?? null;
                    }
                }
            }
        }
        if ($entity === 'dive_signatures') {
            $storage = new StorageService();
            if ($record['path'] === null || !$storage->exists($record['path'])) {
                return null;
            }
            $row['png_base64'] = base64_encode($storage->get($record['path']));
        }
        if ($was !== [] && $entity !== 'dive_signatures') { // a signature never changes
            $row['was'] = $was;
        }
        if ($sent !== null) {
            $row['was_at'] = $link['imported_at'];
        }

        return $row;
    }

    private function records(string $entity): array
    {
        $a = $this->accountId;
        // The phone has its own copy of the official catalogue, so only the entries this account uses are sent.
        $sql = match (true) {
            $entity === 'species' => "SELECT s.*, t.is_wanted, t.notes AS tracking_notes,
                    (SELECT GROUP_CONCAT(al.common_name ORDER BY al.id SEPARATOR '; ') FROM species_aliases al WHERE al.species_id = s.id) AS alias_names
                FROM species s LEFT JOIN species_tracking t ON t.species_id = s.id AND t.account_id = {$a}
                WHERE s.account_id = {$a} OR (s.account_id IS NULL AND (t.is_wanted = 1 OR t.notes IS NOT NULL
                    OR EXISTS (SELECT 1 FROM species_encounters e WHERE e.species_id = s.id AND e.account_id = {$a})
                    OR EXISTS (SELECT 1 FROM dive_site_species l WHERE l.species_id = s.id AND l.account_id = {$a})
                    OR EXISTS (SELECT 1 FROM species c WHERE c.parent_species_id = s.id AND c.account_id = {$a})))
                ORDER BY s.is_group DESC, s.id",
            $entity === 'dive_signatures' => "SELECT ds.*, m.path FROM dive_signatures ds LEFT JOIN media m ON m.id = ds.media_id AND m.account_id = ds.account_id
                WHERE ds.account_id = {$a} ORDER BY ds.id",
            $entity === 'dive_equipment' => "SELECT de.* FROM dive_equipment de JOIN dives d ON d.id = de.dive_id WHERE d.account_id = {$a} ORDER BY de.id",
            isset(AppImportService::columns($entity)['account_id']) => "SELECT * FROM `{$entity}` WHERE account_id = {$a} ORDER BY id",
            default => "SELECT x.* FROM `{$entity}` x JOIN trips t ON t.id = x.trip_id WHERE t.account_id = {$a} ORDER BY x.id",
        };

        return Connection::pdo()->query($sql)->fetchAll();
    }

    /** Each record's link to the app; records the phone has never seen get a uuid now. @return array<int, array> */
    private function links(string $entity, array $ids): array
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare('SELECT record_id, app_uuid, row_values, imported_at FROM app_import_links WHERE account_id = ? AND entity = ? ORDER BY id DESC');
        $stmt->execute([$this->accountId, $entity]);
        $links = array_column($stmt->fetchAll(), null, 'record_id'); // the oldest link wins, so a record keeps one uuid for good

        $insert = $pdo->prepare("INSERT INTO app_import_links (account_id, entity, app_uuid, record_id, row_hash, imported_at) VALUES (?, ?, ?, ?, '', ?)");
        foreach ($ids as $id) {
            if (!isset($links[$id])) {
                $uuid = bin2hex(random_bytes(16));
                $insert->execute([$this->accountId, $entity, $uuid, $id, $this->now]);
                $links[$id] = ['app_uuid' => $uuid, 'row_values' => null, 'imported_at' => $this->now];
            }
            $this->uuids[$entity][$id] = $links[$id]['app_uuid'];
        }

        return $links;
    }

    private static function plain(mixed $value, string $type): string|int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            'int', 'bool' => (int) $value,
            'decimal' => (float) $value,
            'time' => substr((string) $value, 0, 5),
            default => (string) $value,
        };
    }
}
