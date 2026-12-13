<?php

declare(strict_types=1);

namespace DivingOS\Modules\Equipment;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Search\SearchService;
use PDO;

/**
 * Equipment Inventory (brief §10). Account-scoped like every other module.
 * "Number of dives" is never stored — always COUNT(*) on dive_equipment,
 * see listForAccount()/find().
 */
final class EquipmentService
{
    public const EQUIPMENT_TYPES = ['Regulator', 'BCD', 'Dive Computer', 'Wetsuit', 'Cylinder', 'Fins', 'Mask', 'SMB', 'Reel', 'Camera', 'Light', 'Other'];
    public const STATUSES = ['Active', 'Retired', 'Sold', 'Lost', 'Broken'];

    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT e.*,
                    (SELECT COUNT(*) FROM dive_equipment de WHERE de.equipment_id = e.id) AS dive_count,
                    (SELECT em.next_due_date FROM equipment_maintenance em WHERE em.equipment_id = e.id ORDER BY em.service_date DESC, em.id DESC LIMIT 1) AS latest_next_due_date,
                    (SELECT MAX(em2.service_date) FROM equipment_maintenance em2 WHERE em2.equipment_id = e.id) AS latest_service_date
             FROM equipment e
             WHERE e.account_id = ?
             ORDER BY e.equipment_type ASC, e.manufacturer ASC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function statusCounts(int $accountId): array
    {
        $counts = ['Overdue' => 0, 'Due soon' => 0, 'Up to date' => 0, 'No service record' => 0];
        foreach (self::listForAccount($accountId) as $item) {
            $status = MaintenanceService::dueStatusFor($item['latest_next_due_date'])['label'];
            $counts[$status]++;
        }

        return $counts;
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT e.*,
                    (SELECT COUNT(*) FROM dive_equipment de WHERE de.equipment_id = e.id) AS dive_count,
                    (SELECT em.next_due_date FROM equipment_maintenance em WHERE em.equipment_id = e.id ORDER BY em.service_date DESC, em.id DESC LIMIT 1) AS latest_next_due_date,
                    (SELECT MAX(em2.service_date) FROM equipment_maintenance em2 WHERE em2.equipment_id = e.id) AS latest_service_date
             FROM equipment e WHERE e.id = ? AND e.account_id = ?'
        );
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function divesForEquipment(int $equipmentId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT d.id, d.dive_number, d.dive_date, d.dive_site_name
             FROM dive_equipment de
             JOIN dives d ON d.id = de.dive_id
             WHERE de.equipment_id = ? AND d.account_id = ?
             ORDER BY d.dive_date DESC'
        );
        $stmt->execute([$equipmentId, $accountId]);

        return $stmt->fetchAll();
    }

    /** Equipment already linked to a dive — used to pre-check the dive form's checklist. */
    public static function equipmentIdsForDive(int $diveId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT equipment_id FROM dive_equipment WHERE dive_id = ?');
        $stmt->execute([$diveId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Full equipment rows linked to a dive — for the dive show page's "Equipment used" section. */
    public static function equipmentForDive(int $diveId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT e.* FROM dive_equipment de
             JOIN equipment e ON e.id = de.equipment_id
             WHERE de.dive_id = ? AND e.account_id = ?
             ORDER BY e.equipment_type ASC'
        );
        $stmt->execute([$diveId, $accountId]);

        return $stmt->fetchAll();
    }

    /** Replace-all-on-save, same semantics as everywhere else in the app that treats a save as authoritative. */
    public static function syncDiveEquipment(int $diveId, array $equipmentIds, int $accountId): void
    {
        $pdo = Connection::pdo();
        $pdo->prepare('DELETE FROM dive_equipment WHERE dive_id = ?')->execute([$diveId]);

        if ($equipmentIds === []) {
            return;
        }

        // Only link equipment that actually belongs to this account.
        $placeholders = implode(', ', array_fill(0, count($equipmentIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM equipment WHERE account_id = ? AND id IN ({$placeholders})");
        $stmt->execute([$accountId, ...$equipmentIds]);
        $validIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $insert = $pdo->prepare('INSERT INTO dive_equipment (dive_id, equipment_id, created_at) VALUES (?, ?, NOW())');
        foreach ($validIds as $equipmentId) {
            $insert->execute([$diveId, $equipmentId]);
        }
    }

    public static function create(int $accountId, int $userId, array $input): array
    {
        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $columns = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $columnList = implode(', ', array_map(static fn (string $c) => "`{$c}`", $columns));

        $stmt = $pdo->prepare("INSERT INTO equipment ({$columnList}, account_id, created_at) VALUES ({$placeholders}, ?, NOW())");
        $stmt->execute([...array_values($data), $accountId]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('equipment.created', $accountId, $userId, 'equipment', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function update(int $id, int $accountId, int $userId, array $input): ?array
    {
        if (self::find($id, $accountId) === null) {
            return null;
        }

        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $assignments = implode(', ', array_map(static fn (string $c) => "`{$c}` = ?", array_keys($data)));
        $stmt = $pdo->prepare("UPDATE equipment SET {$assignments}, updated_at = NOW() WHERE id = ? AND account_id = ?");
        $stmt->execute([...array_values($data), $id, $accountId]);

        AuditLogger::log('equipment.updated', $accountId, $userId, 'equipment', $id);
        self::reindex($id, $accountId, $data);

        return self::find($id, $accountId);
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM equipment WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('equipment.deleted', $accountId, $userId, 'equipment', $id);
        SearchService::remove('equipment', $id);

        return true;
    }

    private static function reindex(int $id, int $accountId, array $data): void
    {
        $title = trim(($data['manufacturer'] ?? '') . ' ' . ($data['model'] ?? '') . ' ' . $data['equipment_type']);
        SearchService::index('equipment', $id, $accountId, $title, $data['notes'] ?? null);
    }

    private static function parseInput(array $input): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $float = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;

        return [
            'equipment_type' => $str($input['equipment_type'] ?? null),
            'manufacturer' => $str($input['manufacturer'] ?? null),
            'model' => $str($input['model'] ?? null),
            'serial_number' => $str($input['serial_number'] ?? null),
            'purchase_date' => $str($input['purchase_date'] ?? null),
            'purchase_price' => $float($input['purchase_price'] ?? null),
            'warranty_expires' => $str($input['warranty_expires'] ?? null),
            'supplier' => $str($input['supplier'] ?? null),
            'status' => in_array($input['status'] ?? null, self::STATUSES, true) ? $input['status'] : 'Active',
            'notes' => $str($input['notes'] ?? null),
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['equipment_type'])) {
            throw new \InvalidArgumentException('Equipment type is required.');
        }
    }
}
