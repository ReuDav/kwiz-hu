<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

/**
 * Játékos szabályszegés naplózása (teljes képernyő elhagyása, vizsgálati eszköz megnyitása).
 * A hoszt a munkamenet állapotában kapja meg a pontos időpontot.
 */
Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$token = (string) ($body['token'] ?? '');
$kind = (string) ($body['kind'] ?? '');

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
if (!in_array($kind, ['fullscreen_exit', 'devtools'], true)) {
    Response::error('Ismeretlen esemény.', 422);
}

$p = Game::findParticipant($db, $token);
if ($p === null) {
    Response::error('A játékos nem található. Csatlakozz újra a kóddal.', 404);
}
if ((int) $p['is_kicked'] === 1) {
    Response::error('A hoszt kitiltott ebből a játékból.', 403, ['kicked' => true]);
}

Game::expireIfNeeded($db, $p);

if ((string) $p['status'] !== 'active') {
    Response::ok(['recorded' => false, 'message' => 'A játék nem aktív.']);
}

$participantId = (int) $p['id'];
$sessionId = (int) $p['session_id'];

// Az esemény ideje: a kliens ideje, ha ésszerű (±120 mp), különben a szerver ideje.
$serverMs = microtime(true) * 1000.0;
$occurredMs = $serverMs;
$rawAt = $body['occurred_at'] ?? null;
if (is_string($rawAt) || is_int($rawAt) || is_float($rawAt)) {
    $parsedMs = null;
    if (is_int($rawAt) || is_float($rawAt) || is_numeric($rawAt)) {
        $parsedMs = (float) $rawAt;
    } else {
        $ts = strtotime($rawAt);
        if ($ts !== false) {
            $parsedMs = $ts * 1000.0;
        }
    }
    if ($parsedMs !== null && abs($serverMs - $parsedMs) <= 120000.0) {
        $occurredMs = $parsedMs;
    }
}
$occurredAt = ms_to_utc($occurredMs);

$violationId = 0;
try {
    // Ugyanaz az esemény egy másodpercen belül ne kerüljön be kétszer.
    $dup = $db->prepare('SELECT id FROM participant_violations WHERE participant_id = ? AND kind = ? AND occurred_at >= ? ORDER BY id DESC LIMIT 1');
    $dup->execute([$participantId, $kind, ms_to_utc($occurredMs - 900.0)]);
    $existingId = $dup->fetchColumn();
    if ($existingId !== false) {
        Response::ok(['recorded' => false, 'id' => (int) $existingId]);
    }
    $stmt = $db->prepare('INSERT INTO participant_violations (session_id, participant_id, kind, occurred_at, created_at) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$sessionId, $participantId, $kind, $occurredAt, now_utc()]);
    $violationId = (int) $db->lastInsertId();
} catch (Throwable $e) {
    error_log('[violation] mentés hiba: ' . $e->getMessage());
    Response::ok(['recorded' => false]);
}

Response::ok([
    'recorded' => true,
    'id' => $violationId,
    'kind' => $kind,
    'occurred_at' => iso_utc($occurredAt),
]);
