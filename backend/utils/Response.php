<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Egységes JSON válasz: { "success": bool, "data": mixed, "error": string|null }
 */
final class Response
{
    public static function json(mixed $data, int $status = 200, ?string $error = null): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
        }

        echo json_encode(
            [
                'success' => $error === null,
                'data' => $data,
                'error' => $error,
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    public static function ok(mixed $data = null, int $status = 200): never
    {
        self::json($data, $status, null);
    }

    public static function error(string $message, int $status = 400, mixed $data = null): never
    {
        self::json($data, $status, $message);
    }
}
