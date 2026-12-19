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

$stmt = $db->prepare('UPDATE participants SET is_kicked = 1' . ($banDevice ? ', device_banned = 1' : '') . ' WHERE id = ? AND session_id = ?');
$stmt->execute([$participantId, $sessionId]);

if ($banDevice) {
    // Az eszköz csak ebből a játékból tiltódik ki: más munkamenetben a résztvevő sorai nem érintettek.
    Response::ok(['kicked' => true, 'banned' => true, 'device_banned' => true, 'participant_id' => $participantId]);
}

// A kitiltott játékos a játék végéig nem léphet vissza ugyanazzal a névvel.
Response::ok(['kicked' => true, 'banned' => true, 'participant_id' => $participantId]);
