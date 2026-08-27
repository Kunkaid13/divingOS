<?php

declare(strict_types=1);

namespace DivingOS\Modules\DiveLog;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;
use DivingOS\Core\Support\MoonPhase;
use DivingOS\Core\Support\Units;

/**
 * Dive Logging module (brief §6). Every query is scoped by account_id —
 * never trust a dive id alone (see find()). Depth/temp/pressure are stored
 * in metric always; convert at the edges (toDisplay()/parseInput()) so the
 * DB stays one consistent unit regardless of the diver's preference.
 */
final class DiveService
{
    public const DIVE_TYPES = ['Recreational', 'Training', 'Technical', 'Night', 'Wreck', 'Drift', 'Deep', 'Cave', 'Ice', 'Other'];
    public const CURRENT_OPTIONS = ['None', 'Mild', 'Moderate', 'Strong'];
    public const SWELL_OPTIONS = ['None', 'Small', 'Moderate', 'Large'];
    public const TIDE_OPTIONS = ['Low', 'Rising', 'High', 'Falling'];
    public const GAS_TYPES = ['Air', 'Nitrox', 'Trimix', 'Oxygen', 'Other'];
    public const ENTRY_METHODS = ['Giant stride', 'Backward roll', 'Beach walk-in', 'Ladder', 'Seated entry'];

    public static function suggestNextDiveNumber(int $accountId): int
    {
        $stmt = Connection::pdo()->prepare('SELECT MAX(dive_number) FROM dives WHERE account_id = ?');
        $stmt->execute([$accountId]);
        $max = $stmt->fetchColumn();

        return $max !== null ? ((int) $max + 1) : 1;
    }

    public static function listForAccount(int $accountId, int $limit = 50, int $offset = 0): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT * FROM dives WHERE account_id = ? ORDER BY dive_date DESC, id DESC LIMIT ? OFFSET ?'
        );
        $stmt->bindValue(1, $accountId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, \PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    public static function countForAccount(int $accountId): int
    {
        $stmt = Connection::pdo()->prepare('SELECT COUNT(*) FROM dives WHERE account_id = ?');
        $stmt->execute([$accountId]);

        return (int) $stmt->fetchColumn();
    }

    /** Returns null (never someone else's dive) if not owned by this account. */
    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM dives WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function create(int $accountId, int $userId, array $input, string $measurementSystem): array
    {
        $data = self::parseInput($input, $measurementSystem);
        self::validate($data, $accountId);

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare(
            "INSERT INTO dives ({$columnList}, account_id, user_id, created_at) VALUES ({$placeholders}, ?, ?, NOW())"
        );
        $stmt->execute([...array_values($data), $accountId, $userId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('dive.created', $accountId, $userId, 'dive', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input, string $measurementSystem): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input, $measurementSystem);
        self::validate($data, $accountId, $id);

        $pdo = Connection::pdo();
        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE dives SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('dive.updated', $accountId, $userId, 'dive', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM dives WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('dive.deleted', $accountId, $userId, 'dive', $id);
        SearchService::remove('dive', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $title = 'Dive' . (isset($data['dive_number']) ? " #{$data['dive_number']}" : '') . " — {$data['dive_site_name']}";
        $body = trim(($data['buddy'] ?? '') . ' ' . ($data['dive_master'] ?? '') . "\n" . ($data['notes'] ?? ''));
        SearchService::index('dive', $id, $accountId, $title, $body !== '' ? $body : null);
    }

    /** Converts display-unit form input into canonical-metric storage values. */
    private static function parseInput(array $input, string $measurementSystem): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $float = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        return [
            'dive_number' => $int($input['dive_number'] ?? null),
            'dive_date' => $str($input['dive_date'] ?? null),
            'start_time' => $str($input['start_time'] ?? null),
            'end_time' => $str($input['end_time'] ?? null),
            'duration_minutes' => $int($input['duration_minutes'] ?? null),
            'max_depth_m' => Units::depthToStorage($float($input['max_depth'] ?? null), $measurementSystem),
            'avg_depth_m' => Units::depthToStorage($float($input['avg_depth'] ?? null), $measurementSystem),
            'dive_site_id' => $int($input['dive_site_id'] ?? null),
            'trip_id' => $int($input['trip_id'] ?? null),
            'dive_site_name' => $str($input['dive_site_name'] ?? null),
            'access_type' => in_array($input['access_type'] ?? null, ['shore', 'boat'], true) ? $input['access_type'] : null,
            'entry_method' => $str($input['entry_method'] ?? null),
            'buddy' => $str($input['buddy'] ?? null),
            'dive_master' => $str($input['dive_master'] ?? null),
            'dive_type' => $str($input['dive_type'] ?? null),
            'water_temp_c' => Units::tempToStorage($float($input['water_temp'] ?? null), $measurementSystem),
            'air_temp_c' => Units::tempToStorage($float($input['air_temp'] ?? null), $measurementSystem),
            'visibility_m' => Units::depthToStorage($float($input['visibility'] ?? null), $measurementSystem),
            'current' => $str($input['current'] ?? null),
            'swell' => $str($input['swell'] ?? null),
            'surface_conditions' => $str($input['surface_conditions'] ?? null),
            'weather' => $str($input['weather'] ?? null),
            'tide' => $str($input['tide'] ?? null),
            'gas_type' => $str($input['gas_type'] ?? null),
            'nitrox_percentage' => $int($input['nitrox_percentage'] ?? null),
            'cylinder_size' => $float($input['cylinder_size'] ?? null),
            'cylinder_unit' => in_array($input['cylinder_unit'] ?? null, ['liters', 'cuft'], true) ? $input['cylinder_unit'] : null,
            'start_pressure_bar' => Units::pressureToStorage($float($input['start_pressure'] ?? null), $measurementSystem),
            'end_pressure_bar' => Units::pressureToStorage($float($input['end_pressure'] ?? null), $measurementSystem),
            'ppo2' => $float($input['ppo2'] ?? null),
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    /** $excludeId is the dive's own id on an update, so it doesn't collide with itself when re-saving the same number. */
    private static function validate(array $data, int $accountId, ?int $excludeId = null): void
    {
        if (empty($data['dive_date'])) {
            throw new \InvalidArgumentException('Dive date is required.');
        }
        if (\DateTime::createFromFormat('Y-m-d', $data['dive_date']) === false) {
            throw new \InvalidArgumentException('Dive date is invalid.');
        }
        if (empty($data['dive_site_name'])) {
            throw new \InvalidArgumentException('Dive site is required.');
        }
        if ($data['nitrox_percentage'] !== null && ($data['nitrox_percentage'] < 0 || $data['nitrox_percentage'] > 100)) {
            throw new \InvalidArgumentException('Nitrox percentage must be between 0 and 100.');
        }
        if ($data['dive_number'] !== null && self::diveNumberTaken($accountId, $data['dive_number'], $excludeId)) {
            throw new \InvalidArgumentException("Dive #{$data['dive_number']} is already used by another dive in your log.");
        }
    }

    /** Converts a stored (metric) dive row to display units + adds computed fields. */
    public static function toDisplay(array $dive, string $measurementSystem): array
    {
        $dive['max_depth_display'] = Units::depthToDisplay(self::nf($dive['max_depth_m']), $measurementSystem);
        $dive['avg_depth_display'] = Units::depthToDisplay(self::nf($dive['avg_depth_m']), $measurementSystem);
        $dive['visibility_display'] = Units::depthToDisplay(self::nf($dive['visibility_m']), $measurementSystem);
        $dive['water_temp_display'] = Units::tempToDisplay(self::nf($dive['water_temp_c']), $measurementSystem);
        $dive['air_temp_display'] = Units::tempToDisplay(self::nf($dive['air_temp_c']), $measurementSystem);
        $dive['start_pressure_display'] = Units::pressureToDisplay(self::nf($dive['start_pressure_bar']), $measurementSystem);
        $dive['end_pressure_display'] = Units::pressureToDisplay(self::nf($dive['end_pressure_bar']), $measurementSystem);
        $dive['depth_label'] = Units::depthLabel($measurementSystem);
        $dive['temp_label'] = Units::tempLabel($measurementSystem);
        $dive['pressure_label'] = Units::pressureLabel($measurementSystem);

        $dive['sac_lpm'] = self::calculateSac($dive);

        if (!empty($dive['dive_date'])) {
            $dive['moon'] = MoonPhase::forDate(new \DateTimeImmutable($dive['dive_date']));
        } else {
            $dive['moon'] = null;
        }

        return $dive;
    }

    /** Maps a toDisplay() row back to the flat field names the create/edit form (and parseInput()) use. */
    public static function toFormValues(array $displayDive): array
    {
        return [
            'dive_number' => $displayDive['dive_number'],
            'dive_date' => $displayDive['dive_date'],
            'start_time' => $displayDive['start_time'],
            'end_time' => $displayDive['end_time'],
            'duration_minutes' => $displayDive['duration_minutes'],
            'max_depth' => $displayDive['max_depth_display'],
            'avg_depth' => $displayDive['avg_depth_display'],
            'dive_site_id' => $displayDive['dive_site_id'],
            'dive_site_name' => $displayDive['dive_site_name'],
            'trip_id' => $displayDive['trip_id'],
            'access_type' => $displayDive['access_type'],
            'entry_method' => $displayDive['entry_method'],
            'buddy' => $displayDive['buddy'],
            'dive_master' => $displayDive['dive_master'],
            'dive_type' => $displayDive['dive_type'],
            'water_temp' => $displayDive['water_temp_display'],
            'air_temp' => $displayDive['air_temp_display'],
            'visibility' => $displayDive['visibility_display'],
            'current' => $displayDive['current'],
            'swell' => $displayDive['swell'],
            'surface_conditions' => $displayDive['surface_conditions'],
            'weather' => $displayDive['weather'],
            'tide' => $displayDive['tide'],
            'gas_type' => $displayDive['gas_type'],
            'nitrox_percentage' => $displayDive['nitrox_percentage'],
            'cylinder_size' => $displayDive['cylinder_size'],
            'cylinder_unit' => $displayDive['cylinder_unit'],
            'start_pressure' => $displayDive['start_pressure_display'],
            'end_pressure' => $displayDive['end_pressure_display'],
            'ppo2' => $displayDive['ppo2'],
            'notes' => $displayDive['notes'],
        ];
    }

    /**
     * SAC/RMV in litres/min (brief §6). Only computable for metric-sized
     * cylinders — a "cuft" tank rating isn't a literal volume, so a real
     * gas-used figure can't be derived from it without also knowing the
     * tank's rated working pressure, which isn't collected. Returns null
     * rather than guess.
     */
    public static function calculateSac(array $dive): ?float
    {
        if (($dive['cylinder_unit'] ?? null) === 'cuft') {
            return null;
        }

        $cylinderSize = self::nf($dive['cylinder_size'] ?? null);
        $startPressure = self::nf($dive['start_pressure_bar'] ?? null);
        $endPressure = self::nf($dive['end_pressure_bar'] ?? null);
        $avgDepth = self::nf($dive['avg_depth_m'] ?? null);
        $duration = $dive['duration_minutes'] ?? null;

        if ($cylinderSize === null || $startPressure === null || $endPressure === null || $avgDepth === null || !$duration) {
            return null;
        }
        if ($startPressure <= $endPressure || $duration <= 0) {
            return null;
        }

        $gasUsedLiters = ($startPressure - $endPressure) * $cylinderSize;
        $atmospheresAbsolute = ($avgDepth / 10) + 1;

        return round($gasUsedLiters / $atmospheresAbsolute / $duration, 2);
    }

    private static function diveNumberTaken(int $accountId, int $diveNumber, ?int $excludeId): bool
    {
        $sql = 'SELECT 1 FROM dives WHERE account_id = ? AND dive_number = ?';
        $params = [$accountId, $diveNumber];
        if ($excludeId !== null) {
            $sql .= ' AND id != ?';
            $params[] = $excludeId;
        }

        $stmt = Connection::pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchColumn() !== false;
    }

    private static function nf(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
