<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();
$sessionId = (int) ($body['session_id'] ?? 0);
$participantId = (int) ($body['participant_id'] ?? 0);
$banDevice = !empty($body['ban_device']);
$reason = clean_text((string) ($body['reason'] ?? ''), 120);
if (mb_strlen($reason) > 100) {
    $reason = mb_substr($reason, 0, 100);
}

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
}

$find = $db->prepare('SELECT id, device_id FROM participants WHERE id = ? AND session_id = ? LIMIT 1');
$find->execute([$participantId, $sessionId]);
$participant = $find->fetch();
if (!is_array($participant)) {
    Response::error('A résztvevő nem található.', 404);
}

if ($banDevice) {
    $deviceId = trim((string) ($participant['device_id'] ?? ''));
    if ($deviceId === '') {
        Response::error('Ehhez a játékoshoz nincs eszköz-azonosító. Csak név szerint tiltható.', 422);
    }
}

// A kitiltás időpontja és oka csak az első kitiltáskor kerül be; ismételt kitiltás nem írja felül.
$stmt = $db->prepare(
    'UPDATE participants SET is_kicked = 1, kicked_at = COALESCE(kicked_at, ?), kick_reason = COALESCE(kick_reason, ?)'
    . ($banDevice ? ', device_banned = 1' : '')
    . ' WHERE id = ? AND session_id = ?'
);
$stmt->execute([now_utc(), $reason !== '' ? $reason : null, $participantId, $sessionId]);

if ($banDevice) {
    // Az eszköz csak ebből a játékból tiltódik ki: más munkamenetben a résztvevő sorai nem érintettek.
    Response::ok(['kicked' => true, 'banned' => true, 'device_banned' => true, 'participant_id' => $participantId]);
}

// A kitiltott játékos a játék végéig nem léphet vissza ugyanazzal a névvel.
Response::ok(['kicked' => true, 'banned' => true, 'participant_id' => $participantId]);
