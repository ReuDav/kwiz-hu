<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * CORS fejlécek beállítása és preflight (OPTIONS) kiszolgálása.
 * Az engedélyezett eredetek a config.php "cors.allowed_origins" kulcsából jönnek
 * (CORS_ALLOWED_ORIGINS környezeti változó, vesszővel elválasztva).
 * Csak pontos egyezésű eredet kap engedélyt; wildcard (*) nincs.
 */
function apply_cors(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = (array) config('cors.allowed_origins', []);

    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    header('Access-Control-Max-Age: 86400');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}
