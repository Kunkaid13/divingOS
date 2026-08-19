<?php

declare(strict_types=1);

namespace DivingOS\Core\Audit;

use DivingOS\Core\Database\Connection;

final class AuditLogger
{
    public static function log(
        string $action,
        ?int $accountId,
        ?int $userId,
        ?string $entityType = null,
        ?int $entityId = null,
        array $meta = [],
    ): void {
        $stmt = Connection::pdo()->prepare(
            'INSERT INTO audit_log (account_id, user_id, action, entity_type, entity_id, meta, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $accountId,
            $userId,
            $action,
            $entityType,
            $entityId,
            $meta === [] ? null : json_encode($meta),
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    }

    public static function recent(int $limit = 25): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT al.*, u.name AS user_name
             FROM audit_log al
             LEFT JOIN users u ON u.id = al.user_id
             ORDER BY al.id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
