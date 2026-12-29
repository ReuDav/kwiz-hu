<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

/**
 * Wayground – webes SSE (Server-Sent Events) végpont.
 *
 * A megosztott tárhelyen nem futhat háttérfolyamat, ezért ez a végpont
 * egy HTTP kérésen belül, korlátozott ideig (kb. 50 mp) tartja nyitva a
 * kapcsolatot, mint az sse-server.php daemon. A kliens EventSource-a
 * a kapcsolat zárása után automatikusan újracsatlakozik.
 *
 * Kapcsolat: GET /stream?role=player&token=<participant_token>
 *            GET /stream?role=host&id=<session_id>&token=<jwt>
 * A /stream útvonalat a gyökér .htaccess irányítja ide.
 *
 * Nem küld érzékeny adatot: csak egy "update" jelzés megy ki, amikor egy
 * munkamenet állapota változik. A tényleges adatot a kliens a hitelesített
 * API végpontokról tölti le.
 */

Request::requireMethod('GET');

$origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
$allowedOrigins = (array) config('cors.allowed_origins', []);
if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    Response::error('Ez az eredet nem engedélyezett.', 403);
}

$db = Database::pdo();
$role = (string) Request::query('role', '');
$token = (string) Request::query('token', '');
$sessionId = 0;
$participantId = null;

if ($role === 'player') {
    if ($token === '') {
        Response::error('Hiányzó játékos token.', 403);
    }
    $stmt = $db->prepare('SELECT id, session_id, is_kicked FROM participants WHERE participant_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        Response::error('A játékos nem található.', 403);
    }
    if ((int) $row['is_kicked'] === 1) {
        Response::error('A hoszt kitiltott ebből a játékból.', 403);
    }
    $sessionId = (int) $row['session_id'];
    $participantId = (int) $row['id'];
} elseif ($role === 'host') {
    $id = (int) Request::query('id', 0);
    $payload = $token !== '' ? Auth::decodeToken($token) : null;
    if ($id <= 0) {
        Response::error('Hiányzó munkamenet azonosító.', 403);
    }
    if ($payload === null) {
        Response::error('Bejelentkezés szükséges.', 403);
    }
    $stmt = $db->prepare('SELECT host_id FROM sessions WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!is_array($row)) {
        Response::error('A munkamenet nem található.', 403);
    }
    if ((int) $row['host_id'] !== (int) $payload['sub']) {
        Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
    }
    $sessionId = $id;
} else {
    Response::error('Ismeretlen szerepkör (role=player vagy role=host).', 403);
}

// Streamelt válasz: kikapcsoljuk a puffereket és a tömörítést.
@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering', 'off');
@ini_set('implicit_flush', '1');
while (ob_get_level() > 0) {
    @ob_end_clean();
}
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
ignore_user_abort(false);
set_time_limit(0);

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-transform');
header('X-Accel-Buffering: no');
// A tárhely proxyja ~4 KB-ig puffereli a választ; a "Content-Encoding: identity"
// és az események elé tett 4 KB-os SSE megjegyzés azonnali továbbítást ad.
header('Content-Encoding: identity');
if ($origin !== '') {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

$write = static function (string $data): bool {
    echo $data;
    @flush();
    return !connection_aborted();
};

/** 4 KB-os SSE megjegyzés (a kliens figyelmen kívül hagyja), hogy a proxy azonnal továbbítsa az eseményt. */
$pad = ':' . str_repeat('.', 4096) . "\n\n";

$hello = "retry: 2000\n"
    . "event: connected\n"
    . 'data: {"session":' . $sessionId . "}\n\n"
    . $pad;
if (!$write($hello)) {
    exit;
}

// Egy HTTP kérésben legfeljebb ~50 mp-ig figyelünk; utána az EventSource újracsatlakozik.
$deadline = microtime(true) + 50.0;
$fingerprint = '';
$lastPing = time();

while (microtime(true) < $deadline) {
    if (connection_aborted()) {
        break;
    }
    try {
        $snapshot = Game::sseSnapshot($db, $sessionId);
        $fp = $snapshot['base'];
        if ($participantId !== null) {
            $fp .= '|' . ($snapshot['parts'][$participantId] ?? '');
        }
        if ($fingerprint === '') {
            // Új kapcsolat: a kliens éppen most töltötte le az állapotot, nem kell jelzés.
            $fingerprint = $fp;
        } elseif ($fp !== $fingerprint) {
            $fingerprint = $fp;
            if (!$write($pad . "event: update\ndata: {\"session\":{$sessionId}}\n\n")) {
                break;
            }
            $lastPing = time();
            usleep(400000);
            continue;
        }
        if (time() - $lastPing >= 15) {
            if (!$write($pad . ": ping\n\n")) {
                break;
            }
            $lastPing = time();
        }
    } catch (Throwable $e) {
        error_log('[SSE web] hurok hiba: ' . $e->getMessage());
        break;
    }
    usleep(500000);
}
