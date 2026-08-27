<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;
use DivingOS\Modules\Equipment\EquipmentService;

/**
 * Gear Requirements (planning-template section 10) — the template shows a
 * table of Equipment | Owned | Rent | Purchase-before-trip checkboxes; an
 * item logically has exactly one of those three states, so this is a
 * `status` field rather than three independent booleans (also rules out
 * the contradictory "owned AND rent" combination the checkbox table would
 * technically allow). An item can optionally link to a real item in the
 * account's Equipment inventory (Stage 5) when marked "owned".
 */
final class TripGearService
{
    public const STATUSES = ['owned', 'rent', 'purchase'];
    public const STATUS_LABELS = ['owned' => 'Owned', 'rent' => 'Rent', 'purchase' => 'Purchase before trip'];

    public static function listForTrip(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT tg.*, e.manufacturer, e.model, e.equipment_type FROM trip_gear_items tg
             LEFT JOIN equipment e ON e.id = tg.linked_equipment_id
             WHERE tg.trip_id = ? ORDER BY tg.id ASC'
        );
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    /** The account's own equipment, for the "link to owned item" select on the add-gear form. */
    public static function ownedEquipmentOptions(int $accountId): array
    {
        return EquipmentService::listForAccount($accountId);
    }

    public static function add(int $tripId, int $accountId, array $input): ?array
    {
        $itemName = trim((string) ($input['item_name'] ?? ''));
        if ($itemName === '') {
            return null;
        }
        $status = in_array($input['status'] ?? null, self::STATUSES, true) ? $input['status'] : 'owned';

        $linkedEquipmentId = null;
        $rawEquipmentId = $input['linked_equipment_id'] ?? null;
        if ($status === 'owned' && $rawEquipmentId !== null && $rawEquipmentId !== '') {
            // Confirm the equipment item actually belongs to this account before linking it.
            $check = Connection::pdo()->prepare('SELECT id FROM equipment WHERE id = ? AND account_id = ?');
            $check->execute([(int) $rawEquipmentId, $accountId]);
            if ($check->fetch()) {
                $linkedEquipmentId = (int) $rawEquipmentId;
            }
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO trip_gear_items (trip_id, item_name, status, linked_equipment_id, created_at) VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$tripId, $itemName, $status, $linkedEquipmentId]);
        $id = (int) $pdo->lastInsertId();

        $find = $pdo->prepare('SELECT * FROM trip_gear_items WHERE id = ?');
        $find->execute([$id]);

        return $find->fetch();
    }

    public static function setStatus(int $id, int $tripId, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $stmt = Connection::pdo()->prepare('UPDATE trip_gear_items SET status = ? WHERE id = ? AND trip_id = ?');
        $stmt->execute([$status, $id, $tripId]);

        return $stmt->rowCount() > 0;
    }

    public static function delete(int $id, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_gear_items WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }
}
