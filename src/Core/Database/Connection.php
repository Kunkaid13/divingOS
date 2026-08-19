<?php

declare(strict_types=1);

namespace DivingOS\Core\Database;

use DivingOS\Core\Support\Config;
use PDO;
use PDOException;

/**
 * Lazily-created, process-wide PDO connection built from config/database.php.
 * Every Service talks to MySQL through here with prepared statements —
 * no query builder/ORM in Stage 1, kept deliberately simple.
 */
final class Connection
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $host = Config::get('database.host');
            $port = Config::get('database.port');
            $db = Config::get('database.database');
            $charset = Config::get('database.charset', 'utf8mb4');

            $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";

            try {
                self::$pdo = new PDO(
                    $dsn,
                    Config::get('database.username'),
                    Config::get('database.password'),
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false,
                    ]
                );
            } catch (PDOException $e) {
                throw new PDOException('Database connection failed: ' . $e->getMessage(), (int) $e->getCode());
            }
        }

        return self::$pdo;
    }
}
