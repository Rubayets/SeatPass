<?php

declare(strict_types=1);

namespace SeatPass\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Manages the shared PDO database connection using prepared statements.
 */
final class Database
{
    private static ?PDO $connection = null;

    private function __construct()
    {
    }

    /**
     * Returns the active PDO instance, initializing it from config/database.php if needed.
     */
    public static function getConnection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $configPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
        if (!is_file($configPath)) {
            throw new RuntimeException(
                'Database configuration missing. Copy config/database.example.php to config/database.php.'
            );
        }

        /** @var array<string, string> $config */
        $config = require $configPath;
        $driver = $config['driver'] ?? 'mysql';
        $host = $config['host'] ?? '127.0.0.1';
        $port = $config['port'] ?? '3306';
        $dbname = $config['dbname'] ?? 'seatpass';
        $charset = $config['charset'] ?? 'utf8mb4';

        $dsn = sprintf('%s:host=%s;port=%s;dbname=%s;charset=%s', $driver, $host, $port, $dbname, $charset);

        try {
            self::$connection = new PDO(
                $dsn,
                $config['username'] ?? 'root',
                $config['password'] ?? '',
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
        } catch (PDOException $e) {
            throw new RuntimeException('Unable to connect to the database. Check config/database.php.', 0, $e);
        }

        return self::$connection;
    }

    /**
     * Injects a PDO instance (primarily for automated testing).
     */
    public static function setConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
    }
}
