<?php
declare(strict_types=1);

/**
 * Wayground API - közös belépési pont minden végponthoz.
 * Betölti a konfigurációt, a CORS kezelést, a segédosztályokat és
 * egységes JSON hibakezelést állít be.
 */

if (!defined('WAYGROUND')) {
    define('WAYGROUND', true);
}

date_default_timezone_set('UTC');
error_reporting(E_ALL & ~E_DEPRECATED);

// A konfigurációt előre betöltjük, hogy az első config() hívás is megbízható legyen.
$GLOBALS['WAYGROUND_CONFIG'] = require __DIR__ . '/config/config.php';

// Konfiguráció ellenőrzése még bármilyen kérés kiszolgálása előtt.
$configErrors = wayground_config_errors($GLOBALS['WAYGROUND_CONFIG']);
if ($configErrors !== []) {
    $configMessage = 'Konfigurációs hiba: ' . implode(' ', $configErrors);
    error_log('[Wayground API] ' . $configMessage);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $configMessage . PHP_EOL);
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'data' => null, 'error' => $configMessage], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!function_exists('config')) {
    /**
     * Konfigurációs érték lekérése ponttal elválasztott kulccsal (pl. "db.host").
     */
    function config(?string $key = null, mixed $default = null): mixed
    {
        $cfg = $GLOBALS['WAYGROUND_CONFIG'];
        if ($key === null || $key === '') {
            return $cfg;
        }
        $value = $cfg;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }
}

require_once __DIR__ . '/utils/Response.php';
require_once __DIR__ . '/utils/Cache.php';
require_once __DIR__ . '/utils/Helpers.php';
require_once __DIR__ . '/utils/Profanity.php';
require_once __DIR__ . '/utils/Media.php';
require_once __DIR__ . '/utils/Request.php';
require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/utils/Auth.php';
require_once __DIR__ . '/utils/TotpService.php';
require_once __DIR__ . '/utils/RateLimiter.php';
require_once __DIR__ . '/utils/Mailer.php';
require_once __DIR__ . '/utils/MailTemplates.php';
require_once __DIR__ . '/utils/Quiz.php';
require_once __DIR__ . '/services/OllamaService.php';
require_once __DIR__ . '/services/QuizImportService.php';
require_once __DIR__ . '/services/TemplateGeneratorService.php';
require_once __DIR__ . '/utils/Game.php';
require_once __DIR__ . '/utils/AiGenerator.php';
require_once __DIR__ . '/utils/Report.php';

// CORS + preflight
apply_cors();

// Figyelmeztetések kivételként kezelése
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Egységes JSON hibakezelés
set_exception_handler(static function (Throwable $e): void {
    if ($e instanceof InvalidArgumentException) {
        Response::error($e->getMessage(), 422);
    }
    error_log('[Wayground API] ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if ($e instanceof PDOException) {
        Response::error('Adatbázis hiba történt.', 500);
    }
    $message = config('app.debug', false)
        ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'Szerverhiba történt.';
    Response::error($message, 500);
});
