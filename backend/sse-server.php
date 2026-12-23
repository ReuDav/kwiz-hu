<?php
declare(strict_types=1);

/**
 * Wayground – valós idejű SSE (Server-Sent Events) kiszolgáló.
 *
 * Indítás:  php backend/sse-server.php
 * Alapértelmezés: http://127.0.0.1:8001/stream (SSE_HOST, SSE_PORT env változókkal állítható)
 *
 * Nem küld érzékeny adatot: csak egy "update" jelzés megy ki, amikor egy munkamenet
 * állapota változik (csatlakozás, válasz, pontszám, kérdésváltás, kirúgás stb.).
 * A tényleges adatot a kliens a megszokott, hitelesített API végpontokról tölti le.
 *
 * Kapcsolat: GET /stream?role=player&token=<participant_token>
 *            GET /stream?role=host&id=<session_id>&token=<jwt>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('WAYGROUND', true);
require __DIR__ . '/bootstrap.php';

set_time_limit(0);

/* ---------------------------------------------------------------------
 * Segédfüggvények
 * ------------------------------------------------------------------- */

function sse_write($sock, string $data): bool
{
    $len = strlen($data);
    $total = 0;
    while ($total < $len) {
        $written = @fwrite($sock, substr($data, $total));
        if ($written === false || $written === 0) {
            return false;
        }
        $total += $written;
    }
    return true;
}

function sse_http_error($sock, int $code, string $message, string $origin = ''): void
{
    $body = (string) json_encode(['success' => false, 'data' => null, 'error' => $message], JSON_UNESCAPED_UNICODE);
    $headers = "HTTP/1.1 {$code} Error\r\n"
        . "Content-Type: application/json; charset=utf-8\r\n"
        . "Content-Length: " . strlen($body) . "\r\n"
        . "Connection: close\r\n";
    if ($origin !== '' && sse_origin_allowed($origin)) {
        $headers .= 'Access-Control-Allow-Origin: ' . $origin . "\r\nVary: Origin\r\n";
    }
    sse_write($sock, $headers . "\r\n" . $body);
}

function sse_origin_allowed(string $origin): bool
{
    if ($origin === '') {
        return false;
    }
    $allowed = (array) config('cors.allowed_origins', []);
    return in_array($origin, $allowed, true);
}

/** Munkamenet-szintű ujjlenyomat: bármely változás (csatlakozás, válasz, pont, kérdés) módosítja. */
function sse_session_base(PDO $db, int $sessionId): string
{
    $stmt = $db->prepare('SELECT status, current_question_index, question_started_at, paused_at, revealed_at, expires_at FROM sessions WHERE id = ?');
    $stmt->execute([$sessionId]);
    $session = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $stmt = $db->prepare('SELECT COUNT(*), COALESCE(SUM(score),0), COALESCE(SUM(streak),0), COALESCE(SUM(current_question_index),0), COALESCE(SUM(is_kicked),0), COALESCE(MAX(id),0) FROM participants WHERE session_id = ?');
    $stmt->execute([$sessionId]);
    $participants = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $stmt = $db->prepare('SELECT COUNT(*), COALESCE(SUM(points_earned),0) FROM responses WHERE session_id = ?');
    $stmt->execute([$sessionId]);
    $responses = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $stmt = $db->prepare('SELECT COUNT(*), COALESCE(SUM(id),0) FROM discussion_posts WHERE session_id = ?');
    $stmt->execute([$sessionId]);
    $posts = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $stmt = $db->prepare('SELECT COUNT(*), COALESCE(SUM(dc.id),0) FROM discussion_comments dc JOIN discussion_posts dp ON dp.id = dc.post_id WHERE dp.session_id = ?');
    $stmt->execute([$sessionId]);
    $comments = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $stmt = $db->prepare('SELECT COUNT(*) FROM discussion_likes dl JOIN discussion_posts dp ON dp.id = dl.post_id WHERE dp.session_id = ?');
    $stmt->execute([$sessionId]);
    $likes = $stmt->fetch(PDO::FETCH_NUM) ?: [];

    $violations = [];
    try {
        $stmt = $db->prepare('SELECT COUNT(*), COALESCE(MAX(id),0), COALESCE(SUM(participant_id),0) FROM participant_violations WHERE session_id = ?');
        $stmt->execute([$sessionId]);
        $violations = $stmt->fetch(PDO::FETCH_NUM) ?: [];
    } catch (Throwable $e) {
        $violations = [];
    }

    return sha1(implode('|', array_map('strval', array_merge($session, $participants, $responses, $posts, $comments, $likes, $violations))));
}

/** Játékos saját állapotának ujjlenyomata (power-up használat, saját időzítő, sorozat stb.). */
function sse_participant_part(PDO $db, int $participantId): string
{
    $stmt = $db->prepare('SELECT score, streak, current_question_index, question_started_at, powerups_json, powerup_use_json, is_kicked FROM participants WHERE id = ?');
    $stmt->execute([$participantId]);
    $row = $stmt->fetch(PDO::FETCH_NUM) ?: [];
    return sha1(implode('|', array_map('strval', $row)));
}

/**
 * HTTP kérés feldolgozása, hitelesítés és SSE kapcsolat felállítása.
 * Siker esetén true, hiba esetén (a kliens lezárása után) false.
 */
function sse_handle_request($sock, string $headerBlock, PDO $db, string $host): array
{
    $lines = preg_split('/\r\n/', trim($headerBlock)) ?: [];
    $requestLine = $lines[0] ?? '';
    if (!preg_match('#^GET\s+(\S+)\s+HTTP/#', $requestLine, $m)) {
        sse_http_error($sock, 400, 'Hibás kérés.');
        return [];
    }
    $url = parse_url($m[1]);
    $query = [];
    parse_str($url['query'] ?? '', $query);

    $origin = '';
    foreach ($lines as $line) {
        if (stripos($line, 'origin:') === 0) {
            $origin = trim(substr($line, 7));
        }
    }

    if ($origin !== '' && !sse_origin_allowed($origin)) {
        sse_http_error($sock, 403, 'Ez az eredet nem engedélyezett.');
        return [];
    }

    $role = (string) ($query['role'] ?? '');
    $token = (string) ($query['token'] ?? '');
    $sessionId = 0;
    $participantId = null;
    $error = null;

    if ($role === 'player') {
        if ($token === '') {
            $error = 'Hiányzó játékos token.';
        } else {
            $stmt = $db->prepare('SELECT id, session_id, is_kicked FROM participants WHERE participant_token = ? LIMIT 1');
            $stmt->execute([$token]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                $error = 'A játékos nem található.';
            } elseif ((int) $row['is_kicked'] === 1) {
                $error = 'A hoszt kitiltott ebből a játékból.';
            } else {
                $sessionId = (int) $row['session_id'];
                $participantId = (int) $row['id'];
            }
        }
    } elseif ($role === 'host') {
        $id = (int) ($query['id'] ?? 0);
        $payload = $token !== '' ? Auth::decodeToken($token) : null;
        if ($id <= 0) {
            $error = 'Hiányzó munkamenet azonosító.';
        } elseif ($payload === null) {
            $error = 'Bejelentkezés szükséges.';
        } else {
            $stmt = $db->prepare('SELECT host_id FROM sessions WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                $error = 'A munkamenet nem található.';
            } elseif ((int) $row['host_id'] !== $payload['sub']) {
                $error = 'Nincs jogosultságod ehhez a munkamenethez.';
            } else {
                $sessionId = $id;
            }
        }
    } else {
        $error = 'Ismeretlen szerepkör (role=player vagy role=host).';
    }

    if ($error !== null) {
        sse_http_error($sock, 403, $error, $origin);
        return [];
    }

    $headers = "HTTP/1.1 200 OK\r\n"
        . "Content-Type: text/event-stream; charset=utf-8\r\n"
        . "Cache-Control: no-cache, no-transform\r\n"
        . "Connection: keep-alive\r\n"
        . "X-Accel-Buffering: no\r\n";
    if ($origin !== '' && sse_origin_allowed($origin)) {
        $headers .= 'Access-Control-Allow-Origin: ' . $origin . "\r\nVary: Origin\r\n";
    }
    $hello = "retry: 2000\n"
        . "event: connected\n"
        . 'data: {"session":' . $sessionId . "}\n\n";
    if (!sse_write($sock, $headers . "\r\n" . $hello)) {
        return [];
    }

    return [
        'session_id' => $sessionId,
        'participant_id' => $participantId,
        'fingerprint' => '',
    ];
}

/* ---------------------------------------------------------------------
 * Fő ciklus
 * ------------------------------------------------------------------- */

$host = getenv('SSE_HOST') ?: '127.0.0.1';
$port = (int) (getenv('SSE_PORT') ?: 8001);

$server = @stream_socket_server("tcp://{$host}:{$port}", $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "SSE szerver nem indítható ({$host}:{$port}): {$errstr} ({$errno})\n");
    exit(1);
}
stream_set_blocking($server, false);
fwrite(STDOUT, "Wayground SSE szerver fut: http://{$host}:{$port}/stream\n");
fflush(STDOUT);

/** @var array<int, array{sock:resource, buf:string, ready:bool, session_id:int, participant_id:?int, fingerprint:string, last_ping:int}> $clients */
$clients = [];
$nextClientId = 1;
$lastTick = 0.0;
$db = Database::pdo();

while (true) {
    $read = [$server];
    foreach ($clients as $c) {
        $read[] = $c['sock'];
    }
    $write = null;
    $except = null;
    $changed = @stream_select($read, $write, $except, 0, 200000);
    if ($changed === false) {
        usleep(100000);
        continue;
    }

    foreach ($read as $sock) {
        if ($sock === $server) {
            while (($conn = @stream_socket_accept($server, 0)) !== false) {
                stream_set_blocking($conn, false);
                $clients[$nextClientId++] = [
                    'sock' => $conn,
                    'buf' => '',
                    'ready' => false,
                    'session_id' => 0,
                    'participant_id' => null,
                    'fingerprint' => '',
                    'last_ping' => time(),
                ];
            }
            continue;
        }

        $clientId = null;
        foreach ($clients as $id => $c) {
            if ($c['sock'] === $sock) {
                $clientId = $id;
                break;
            }
        }
        if ($clientId === null) {
            continue;
        }

        $chunk = @fread($sock, 8192);
        if ($chunk === false || $chunk === '') {
            if (feof($sock)) {
                @fclose($sock);
                unset($clients[$clientId]);
            }
            continue;
        }

        if ($clients[$clientId]['ready']) {
            // A kliens csak a kapcsolatot tartja; a bejövő adatot figyelmen kívül hagyjuk
            continue;
        }

        $clients[$clientId]['buf'] .= $chunk;
        if (strlen($clients[$clientId]['buf']) > 16384) {
            @fclose($sock);
            unset($clients[$clientId]);
            continue;
        }
        $headerEnd = strpos($clients[$clientId]['buf'], "\r\n\r\n");
        if ($headerEnd === false) {
            continue;
        }
        $headerBlock = substr($clients[$clientId]['buf'], 0, $headerEnd);
        try {
            $info = sse_handle_request($sock, $headerBlock, $db, $host);
        } catch (Throwable $e) {
            error_log('[SSE] kapcsolat hiba: ' . $e->getMessage());
            $info = [];
        }
        if ($info === []) {
            @fclose($sock);
            unset($clients[$clientId]);
            continue;
        }
        $clients[$clientId]['ready'] = true;
        $clients[$clientId]['session_id'] = $info['session_id'];
        $clients[$clientId]['participant_id'] = $info['participant_id'];
        $clients[$clientId]['fingerprint'] = '';
        $clients[$clientId]['last_ping'] = time();
        $clients[$clientId]['buf'] = '';
    }

    // Változások ellenőrzése ~250 ms-onként
    $now = microtime(true);
    if ($now - $lastTick < 0.25) {
        continue;
    }
    $lastTick = $now;

    $baseCache = [];
    foreach ($clients as $id => $c) {
        if (!$c['ready']) {
            continue;
        }
        try {
            $sessionId = $c['session_id'];
            if (!isset($baseCache[$sessionId])) {
                $baseCache[$sessionId] = sse_session_base($db, $sessionId);
            }
            $fp = $baseCache[$sessionId];
            if ($c['participant_id'] !== null) {
                $fp .= '|' . sse_participant_part($db, $c['participant_id']);
            }
            if ($c['fingerprint'] === '') {
                // Új kapcsolat: a kliens éppen most töltötte le az állapotot, nem kell jelzés
                $clients[$id]['fingerprint'] = $fp;
            } elseif ($fp !== $c['fingerprint']) {
                $clients[$id]['fingerprint'] = $fp;
                $ok = sse_write($c['sock'], "event: update\ndata: {\"session\":{$sessionId}}\n\n");
                if (!$ok) {
                    @fclose($c['sock']);
                    unset($clients[$id]);
                    continue;
                }
                $clients[$id]['last_ping'] = time();
                continue;
            }

            if (time() - $c['last_ping'] >= 15) {
                if (!sse_write($c['sock'], ": ping\n\n")) {
                    @fclose($c['sock']);
                    unset($clients[$id]);
                    continue;
                }
                $clients[$id]['last_ping'] = time();
            }
        } catch (Throwable $e) {
            error_log('[SSE] hurok hiba: ' . $e->getMessage());
        }
    }
}
