<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveSites;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;
use DivingOS\Core\Support\Units;
use PDO;

/**
 * Dive Sites module (brief §7). Account-scoped, same shape as
 * DivingOS\Modules\DiveLog\DiveService — every query filters by
 * account_id, never trusts an id alone.
 */
final class DiveSiteService
{
    public const SITE_TYPES = ['Reef', 'Wreck', 'Wall', 'Cave', 'Muck', 'Drift', 'Pinnacle', 'Other'];
    public const WATER_BODY_TYPES = ['Ocean', 'Landlocked'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT s.*, COUNT(d.id) AS dive_count
             FROM dive_sites s
             LEFT JOIN dives d ON d.dive_site_id = s.id
             WHERE s.account_id = ?
             GROUP BY s.id
             ORDER BY s.is_favourite DESC, s.name ASC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    /** Sites with coordinates for the map, plus whether the account has dived there. */
    public static function sitesForMap(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT s.id, s.name, s.latitude, s.longitude, s.country, s.site_type, COUNT(d.id) AS dive_count
             FROM dive_sites s
             LEFT JOIN dives d ON d.dive_site_id = s.id
             WHERE s.account_id = ? AND s.latitude IS NOT NULL AND s.longitude IS NOT NULL
             GROUP BY s.id
             ORDER BY s.name ASC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function statsForAccount(int $accountId): array
    {
        $pdo = Connection::pdo();

        $sites = $pdo->prepare('SELECT COUNT(*) FROM dive_sites WHERE account_id = ?');
        $sites->execute([$accountId]);

        $countries = $pdo->prepare('SELECT COUNT(DISTINCT country) FROM dive_sites WHERE account_id = ? AND country IS NOT NULL AND country != \'\'');
        $countries->execute([$accountId]);

        $dives = $pdo->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
        $dives->execute([$accountId]);

        return [
            'sites' => (int) $sites->fetchColumn(),
            'countries' => (int) $countries->fetchColumn(),
            'dives' => (int) $dives->fetchColumn(),
        ];
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM dive_sites WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function divesAtSite(int $siteId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT id, dive_number, dive_date, max_depth_m, duration_minutes
             FROM dives WHERE dive_site_id = ? AND account_id = ? ORDER BY dive_date DESC'
        );
        $stmt->execute([$siteId, $accountId]);

        return $stmt->fetchAll();
    }

    public static function create(int $accountId, int $userId, array $input, string $measurementSystem): array
    {
        $data = self::parseInput($input, $measurementSystem);
        self::validate($data);

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare("INSERT INTO dive_sites ({$columnList}, account_id, created_at) VALUES ({$placeholders}, ?, NOW())");
        $stmt->execute([...array_values($data), $accountId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('dive_site.created', $accountId, $userId, 'dive_site', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    /** Minimal site creation from the dive form's inline "new site" field — just a name. */
    public static function quickCreate(int $accountId, int $userId, string $name): array
    {
        return self::create($accountId, $userId, ['name' => $name], 'metric');
    }

    public static function update(int $id, int $accountId, int $userId, array $input, string $measurementSystem): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input, $measurementSystem);
        self::validate($data);

        $pdo = Connection::pdo();
        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE dive_sites SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('dive_site.updated', $accountId, $userId, 'dive_site', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function toggleFavourite(int $id, int $accountId, int $userId): ?array
    {
        $site = self::find($id, $accountId);
        if ($site === null) {
            return null;
        }

        $newValue = $site['is_favourite'] ? 0 : 1;
        Connection::pdo()
            ->prepare('UPDATE dive_sites SET is_favourite = ?, updated_at = NOW() WHERE id = ? AND account_id = ?')
            ->execute([$newValue, $id, $accountId]);

        AuditLogger::log('dive_site.favourite_toggled', $accountId, $userId, 'dive_site', $id, ['is_favourite' => (bool) $newValue]);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        // Dives referencing this site fall back to their existing free-text
        // dive_site_name (dives.dive_site_id ON DELETE SET NULL) — deleting
        // a site never deletes a diver's log entries.
        Connection::pdo()->prepare('DELETE FROM dive_sites WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('dive_site.deleted', $accountId, $userId, 'dive_site', $id);
        SearchService::remove('dive_site', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $body = trim(($data['description'] ?? '') . "\n" . ($data['notes'] ?? ''));
        SearchService::index('dive_site', $id, $accountId, $data['name'], $body !== '' ? $body : null);
    }

    private static function parseInput(array $input, string $measurementSystem): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $float = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;

        return [
            'name' => $str($input['name'] ?? null),
            'latitude' => $float($input['latitude'] ?? null),
            'longitude' => $float($input['longitude'] ?? null),
            'country' => $str($input['country'] ?? null),
            'region' => $str($input['region'] ?? null),
            'description' => $str($input['description'] ?? null),
            'site_type' => $str($input['site_type'] ?? null),
            'water_body_type' => in_array($input['water_body_type'] ?? null, self::WATER_BODY_TYPES, true) ? $input['water_body_type'] : null,
            'typical_depth_m' => Units::depthToStorage($float($input['typical_depth'] ?? null), $measurementSystem),
            'access_info' => $str($input['access_info'] ?? null),
            'hazards' => $str($input['hazards'] ?? null),
            'conditions_notes' => $str($input['conditions_notes'] ?? null),
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['name'])) {
            throw new \InvalidArgumentException('Site name is required.');
        }
        if ($data['latitude'] !== null && ($data['latitude'] < -90 || $data['latitude'] > 90)) {
            throw new \InvalidArgumentException('Latitude must be between -90 and 90.');
        }
        if ($data['longitude'] !== null && ($data['longitude'] < -180 || $data['longitude'] > 180)) {
            throw new \InvalidArgumentException('Longitude must be between -180 and 180.');
        }
    }

    public static function toDisplay(array $site, string $measurementSystem): array
    {
        $site['typical_depth_display'] = Units::depthToDisplay(
            $site['typical_depth_m'] !== null ? (float) $site['typical_depth_m'] : null,
            $measurementSystem
        );
        $site['depth_label'] = Units::depthLabel($measurementSystem);

        return $site;
    }

    public static function toFormValues(array $displaySite): array
    {
        return [
            'name' => $displaySite['name'],
            'latitude' => $displaySite['latitude'],
            'longitude' => $displaySite['longitude'],
            'country' => $displaySite['country'],
            'region' => $displaySite['region'],
            'description' => $displaySite['description'],
            'site_type' => $displaySite['site_type'],
            'water_body_type' => $displaySite['water_body_type'],
            'typical_depth' => $displaySite['typical_depth_display'],
            'access_info' => $displaySite['access_info'],
            'hazards' => $displaySite['hazards'],
            'conditions_notes' => $displaySite['conditions_notes'],
            'notes' => $displaySite['notes'],
        ];
    }
}
