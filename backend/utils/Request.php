<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * HTTP kérés segédek.
 */
final class Request
{
    private static ?array $bodyCache = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function requireMethod(array|string $methods): void
    {
        $allowed = array_map('strtoupper', (array) $methods);
        if (!in_array(self::method(), $allowed, true)) {
            Response::error('Nem támogatott metódus.', 405);
        }
    }

    /**
     * Kérés törzse JSON-ként (vagy application/x-www-form-urlencoded / multipart esetén $_POST).
     */
    public static function body(): array
    {
        if (self::$bodyCache !== null) {
            return self::$bodyCache;
        }

        $raw = file_get_contents('php://input');
        $raw = $raw === false ? '' : trim($raw);

        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return self::$bodyCache = $decoded;
            }
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains(strtolower($contentType), 'json')) {
                Response::error('Érvénytelen JSON törzs.', 400);
            }
            parse_str($raw, $parsed);
            if (is_array($parsed) && $parsed !== []) {
                return self::$bodyCache = $parsed;
            }
        }

        return self::$bodyCache = is_array($_POST) ? $_POST : [];
    }

    public static function input(string $key, mixed $default = null): mixed
    {
        $body = self::body();
        return array_key_exists($key, $body) ? $body[$key] : $default;
    }

    public static function query(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $_GET) ? $_GET[$key] : $default;
    }

    /**
     * Azonosító a query stringből vagy a törzsből.
     */
    public static function idParam(string $key = 'id'): int
    {
        $value = self::query($key);
        if ($value === null) {
            $value = self::input($key);
        }
        return (int) $value;
    }
}
