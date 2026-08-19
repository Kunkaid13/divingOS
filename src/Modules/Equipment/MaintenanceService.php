<?php

declare(strict_types=1);

namespace DivingOS\Modules\Equipment;

use DivingOS\Core\Audit\AuditLogger;
use DivingOS\Core\Database\Connection;

/**
 * Maintenance & Repairs (brief §11) — related to Equipment but its own
 * table, surfaced as a section on the equipment item's own show page
 * rather than a standalone nav item (every record belongs to exactly one
 * piece of equipment).
 */
final class MaintenanceService
{
    public const TYPES = ['Service', 'Repair', 'Inspection', 'Replacement', 'Other'];
    private const DUE_SOON_DAYS = 30;

    public static function listForEquipment(int $equipmentId, int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT * FROM equipment_maintenance WHERE equipment_id = ? AND account_id = ? ORDER BY service_date DESC, id DESC'
        );
        $stmt->execute([$equipmentId, $accountId]);

        return $stmt->fetchAll();
    }

    /** Cross-equipment maintenance history for the account's own overview page (brief §11's "dashboard"), newest first. */
    public static function listForAccount(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT em.*, e.equipment_type, e.manufacturer, e.model
             FROM equipment_maintenance em
             JOIN equipment e ON e.id = em.equipment_id
             WHERE em.account_id = ?
             ORDER BY em.service_date DESC, em.id DESC'
        );
        $stmt->execute([$accountId]);

        return $stmt->fetchAll();
    }

    public static function create(int $accountId, int $userId, int $equipmentId, array $input): array
    {
        $data = self::parseInput($input);
        self::validate($data);

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO equipment_maintenance (account_id, equipment_id, maintenance_type, provider, service_date, cost, notes, next_due_date, service_interval_days, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $accountId, $equipmentId,
            $data['maintenance_type'], $data['provider'], $data['service_date'],
            $data['cost'], $data['notes'], $data['next_due_date'], $data['service_interval_days'],
        ]);
        $id = (int) $pdo->lastInsertId();

        AuditLogger::log('equipment.maintenance_added', $accountId, $userId, 'equipment_maintenance', $id, ['equipment_id' => $equipmentId]);

        return self::find($id, $accountId);
    }

    public static function find(int $id, int $accountId): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM equipment_maintenance WHERE id = ? AND account_id = ?');
        $stmt->execute([$id, $accountId]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public static function delete(int $id, int $accountId, int $userId): bool
    {
        if (self::find($id, $accountId) === null) {
            return false;
        }

        Connection::pdo()->prepare('DELETE FROM equipment_maintenance WHERE id = ? AND account_id = ?')->execute([$id, $accountId]);
        AuditLogger::log('equipment.maintenance_deleted', $accountId, $userId, 'equipment_maintenance', $id);

        return true;
    }

    /** @return array{label: string, badge: string} label for display, badge for CSS class suffix */
    public static function dueStatusFor(?string $nextDueDate): array
    {
        if ($nextDueDate === null) {
            return ['label' => 'No service record', 'badge' => 'planned'];
        }

        $due = new \DateTimeImmutable($nextDueDate);
        $today = new \DateTimeImmutable('today');
        $daysUntilDue = (int) $today->diff($due)->format('%r%a');

        if ($daysUntilDue < 0) {
            return ['label' => 'Overdue', 'badge' => 'disabled'];
        }
        if ($daysUntilDue <= self::DUE_SOON_DAYS) {
            return ['label' => 'Due soon', 'badge' => 'planned'];
        }

        return ['label' => 'Up to date', 'badge' => 'active'];
    }

    private static function parseInput(array $input): array
    {
        $str = static fn ($v) => $v === null || trim((string) $v) === '' ? null : trim((string) $v);
        $float = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (float) $v;
        $int = static fn ($v) => $v === null || trim((string) $v) === '' ? null : (int) $v;

        $serviceDate = $str($input['service_date'] ?? null);
        $nextDueDate = $str($input['next_due_date'] ?? null);
        $intervalDays = $int($input['service_interval_days'] ?? null);

        // Auto-suggest a due date from the interval if none was given explicitly.
        if ($nextDueDate === null && $serviceDate !== null && $intervalDays !== null) {
            $nextDueDate = (new \DateTimeImmutable($serviceDate))->modify("+{$intervalDays} days")->format('Y-m-d');
        }

        return [
            'maintenance_type' => $str($input['maintenance_type'] ?? null),
            'provider' => $str($input['provider'] ?? null),
            'service_date' => $serviceDate,
            'cost' => $float($input['cost'] ?? null),
            'notes' => $str($input['notes'] ?? null),
            'next_due_date' => $nextDueDate,
            'service_interval_days' => $intervalDays,
        ];
    }

    private static function validate(array $data): void
    {
        if (empty($data['maintenance_type'])) {
            throw new \InvalidArgumentException('Maintenance type is required.');
        }
        if (empty($data['service_date'])) {
            throw new \InvalidArgumentException('Service date is required.');
        }
    }
}
