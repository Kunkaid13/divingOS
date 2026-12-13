<?php

declare(strict_types=1);

namespace DivingOS\Core\Notifications;

use DivingOS\Core\Database\Connection;

/** In-app notification list. Email/push channels are future adapters. */
final class DatabaseNotifier implements Notifier
{
    public function send(int $userId, string $type, array $payload = []): void
    {
        $stmt = Connection::pdo()->prepare(
            'INSERT INTO notifications (user_id, type, payload, created_at) VALUES (?, ?, ?, NOW())'
        );
        $stmt->execute([$userId, $type, $payload === [] ? null : json_encode($payload)]);
    }

    public static function unreadCount(int $userId): int
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL'
        );
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    public static function forUser(int $userId, int $limit = 20): array
    {
        $stmt = Connection::pdo()->prepare(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ?'
        );
        $stmt->bindValue(1, $userId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }
}
