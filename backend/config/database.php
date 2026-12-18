<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * PDO alapú adatbázis-kapcsolat (szingleton).
 * Prepared statements kötelezőek, az emulált prepare ki van kapcsolva.
 */
final class Database
{
    private static ?PDO $pdo = null;

    private function __construct()
    {
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = (array) config('db', []);
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $c['host'] ?? '127.0.0.1',
                (int) ($c['port'] ?? 3306),
                $c['name'] ?? 'wayground',
                $c['charset'] ?? 'utf8mb4'
            );

            try {
                self::$pdo = new PDO($dsn, (string) ($c['user'] ?? 'root'), (string) ($c['pass'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ]);
                self::$pdo->exec("SET time_zone = '+00:00'");
            } catch (PDOException $e) {
                error_log('DB connection error: ' . $e->getMessage());
                Response::error('Nem sikerült kapcsolódni az adatbázishoz.', 500);
            }
        }

        return self::$pdo;
    }
}
