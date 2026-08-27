<?php

declare(strict_types=1);

namespace DivingOS\Modules\Conditions;

use DivingOS\Core\Database\Connection;

/**
 * Thin PDO-backed cache so repeated page views of the same site/date don't
 * hammer the weather/tide provider (brief §17 doesn't ask for this, but
 * calling an external API on every request is a real production concern).
 * No account scoping — the same lat/lon+date returns the same public
 * weather for every account, so the cache is deliberately shared.
 */
final class ConditionsCache
{
    public static function get(string $key): ?array
    {
        $stmt = Connection::pdo()->prepare('SELECT payload FROM conditions_cache WHERE cache_key = ? AND expires_at > NOW()');
        $stmt->execute([$key]);
        $payload = $stmt->fetchColumn();

        if ($payload === false) {
            return null;
        }

        $decoded = json_decode((string) $payload, true);

        return is_array($decoded) ? $decoded : null;
    }

    public static function put(string $key, string $type, array $payload, int $ttlSeconds): void
    {
        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO conditions_cache (cache_key, type, payload, fetched_at, expires_at)
             VALUES (?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? SECOND))
             ON DUPLICATE KEY UPDATE payload = VALUES(payload), fetched_at = VALUES(fetched_at), expires_at = VALUES(expires_at)'
        );
        $stmt->execute([$key, $type, json_encode($payload), $ttlSeconds]);
    }
}
