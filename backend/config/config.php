<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

// Opcionális .env betöltés (KEY=VALUE sorok)
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if ($key === '') {
            continue;
        }
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        if (getenv($key) === false) {
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : (string) $value;
};

$config = [
    'app' => [
        'name' => 'Wayground API',
        // Csak az APP_DEBUG=0 engedélyezett; bármilyen más értéket a validáció elutasít.
        'debug' => $env('APP_DEBUG', '0') !== '0',
        'frontend_url' => rtrim($env('FRONTEND_URL', 'http://127.0.0.1:5173'), '/'),
        'backend_url' => rtrim($env('BACKEND_URL', 'http://127.0.0.1:8000'), '/'),
    ],
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => (int) $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'wayground'),
        'user' => $env('DB_USER', 'root'),
        'pass' => (string) getenv('DB_PASS'),
        'charset' => 'utf8mb4',
    ],
    'jwt' => [
        // Saját, legalább 32 karakteres titok kötelező; alapértelmezett érték nincs.
        'secret' => $env('JWT_SECRET', ''),
        'ttl' => 60 * 60 * 24 * 7, // 7 nap
    ],
    'cors' => [
        'allowed_origins' => array_values(array_unique(array_filter(array_map(
            'trim', explode(',', $env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173'))
        )))),
    ],
    'media' => [
        'tiny_key' => $env('TINYPNG_API_KEY', ''),
        'tinypng_api_url' => rtrim($env('TINYPNG_API_URL', 'https://api.tinify.com'), '/'),
        'max_image_bytes' => 10 * 1024 * 1024,
        'max_draw_bytes' => 5 * 1024 * 1024,
        'max_audio_bytes' => 15 * 1024 * 1024,
        'max_video_bytes' => 30 * 1024 * 1024,
    ],
    'ai' => [
        'ollama_url' => $env('OLLAMA_URL', 'http://localhost:11434'),
        'model' => $env('AI_MODEL', 'qwen2.5:7b'),
    ],
    'mail' => [
        // smtp | log  (ha nincs MAIL_DRIVER, és van MAIL_HOST, akkor smtp; különben log)
        'driver' => strtolower($env('MAIL_DRIVER', $env('MAIL_HOST', '') !== '' ? 'smtp' : 'log')),
        'host' => $env('MAIL_HOST', ''),
        'port' => (int) $env('MAIL_PORT', '587'),
        'secure' => strtolower($env('MAIL_SECURE', 'tls')), // tls | ssl | none
        'user' => $env('MAIL_USER', ''),
        'pass' => (string) getenv('MAIL_PASS'),
        'from' => $env('MAIL_FROM', 'noreply@kvizpad.local'),
        'from_name' => $env('MAIL_FROM_NAME', 'Kvízpad'),
    ],
];

/**
 * Konfigurációs hibák listája. Üres tömb esetén a beállítás érvényes.
 *
 * @return list<string>
 */
function wayground_config_errors(array $config): array
{
    $errors = [];

    // JWT_SECRET: kötelező saját, erős titok
    $jwtSecret = trim((string) ($config['jwt']['secret'] ?? ''));
    $weakSecrets = [
        '',
        'valtoztasd-meg-ezt-a-titkot-produkcioban-2026',
        'secret',
        'changeme',
        'password',
    ];
    if ($jwtSecret === '') {
        $errors[] = 'JWT_SECRET: kötelező saját titkot beállítani (legalább 32 karakter).';
    } elseif (in_array(strtolower($jwtSecret), $weakSecrets, true) || str_contains(strtolower($jwtSecret), 'valtoztasd')) {
        $errors[] = 'JWT_SECRET: a mintaérték vagy gyenge titok nem használható, állíts be saját, legalább 32 karakteres véletlen titkot.';
    } elseif (strlen($jwtSecret) < 32) {
        $errors[] = 'JWT_SECRET: legalább 32 karakter hosszú saját titok szükséges.';
    }

    // APP_DEBUG: csak 0 lehet
    if (($config['app']['debug'] ?? true) !== false) {
        $errors[] = 'APP_DEBUG: csak 0 lehet (részletes hibakiírás nem engedélyezett).';
    }

    // CORS: szűk, pontos eredetlista, wildcard nélkül
    $origins = (array) ($config['cors']['allowed_origins'] ?? []);
    if ($origins === []) {
        $errors[] = 'CORS_ALLOWED_ORIGINS: legalább egy pontos kliens eredet (pl. https://kviz.hu) kötelező.';
    }
    foreach ($origins as $origin) {
        $origin = (string) $origin;
        if ($origin === '*') {
            $errors[] = 'CORS_ALLOWED_ORIGINS: a * (minden eredet) nem engedélyezett, sorolj fel pontos címeket.';
            continue;
        }
        $valid = (bool) preg_match(
            '#^https?://[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?(?::[0-9]{1,5})?$#',
            $origin
        );
        if (!$valid || str_contains($origin, '..')) {
            $errors[] = 'CORS_ALLOWED_ORIGINS: érvénytelen eredet "' . $origin . '" (pontos protokoll, hoszt és opcionális port kell, út és záró perjel nélkül).';
            continue;
        }
        $port = parse_url($origin, PHP_URL_PORT);
        if ($port !== null && ((int) $port < 1 || (int) $port > 65535)) {
            $errors[] = 'CORS_ALLOWED_ORIGINS: érvénytelen port a(z) "' . $origin . '" eredetben.';
        }
    }

    // E-mail / SMTP beállítások
    $mail = (array) ($config['mail'] ?? []);
    $driver = strtolower((string) ($mail['driver'] ?? ''));
    $from = trim((string) ($mail['from'] ?? ''));
    if (!in_array($driver, ['smtp', 'log'], true)) {
        $errors[] = 'MAIL_DRIVER: csak smtp vagy log lehet.';
    }
    if ($from === '' || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'MAIL_FROM: érvényes e-mail cím kötelező.';
    }
    if (trim((string) ($mail['from_name'] ?? '')) === '') {
        $errors[] = 'MAIL_FROM_NAME: nem lehet üres.';
    }

    if ($driver === 'smtp') {
        $host = trim((string) ($mail['host'] ?? ''));
        if ($host === '' || !preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/', $host) || str_contains($host, '..')) {
            $errors[] = 'SMTP: a MAIL_HOST hiányzik vagy érvénytelen hosztnév.';
        }
        $port = (int) ($mail['port'] ?? 0);
        if ($port < 1 || $port > 65535) {
            $errors[] = 'SMTP: a MAIL_PORT 1 és 65535 közötti szám legyen.';
        }
        $secure = strtolower(trim((string) ($mail['secure'] ?? '')));
        if (!in_array($secure, ['tls', 'ssl', 'none'], true)) {
            $errors[] = 'SMTP: a MAIL_SECURE csak tls, ssl vagy none lehet.';
        }
        $user = trim((string) ($mail['user'] ?? ''));
        $pass = (string) ($mail['pass'] ?? '');
        if ($user !== '' && $pass === '') {
            $errors[] = 'SMTP: a MAIL_USER be van állítva, de a MAIL_PASS hiányzik.';
        }
        if ($user === '' && $pass !== '') {
            $errors[] = 'SMTP: a MAIL_PASS be van állítva, de a MAIL_USER hiányzik.';
        }
    }

    return $errors;
}

return $config;
