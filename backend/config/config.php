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

return [
    'app' => [
        'name' => 'Wayground API',
        'debug' => $env('APP_DEBUG', '0') === '1',
        'frontend_url' => rtrim($env('FRONTEND_URL', 'http://127.0.0.1:5173'), '/'),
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
        'secret' => $env('JWT_SECRET', 'valtoztasd-meg-ezt-a-titkot-produkcioban-2026'),
        'ttl' => 60 * 60 * 24 * 7, // 7 nap
    ],
    'cors' => [
        'allowed_origins' => array_values(array_filter(array_map(
            'trim',
            explode(',', $env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173'))
        ))),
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
