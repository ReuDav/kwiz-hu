<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();
$sessionId = (int) ($body['session_id'] ?? 0);
$participantId = (int) ($body['participant_id'] ?? 0);

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
}

$stmt = $db->prepare('UPDATE participants SET is_kicked = 1 WHERE id = ? AND session_id = ?');
$stmt->execute([$participantId, $sessionId]);
if ($stmt->rowCount() === 0) {
    Response::error('A résztvevő nem található.', 404);
}

// A kitiltott játékos a játék végéig nem léphet vissza ugyanazzal a névvel.
Response::ok(['kicked' => true, 'banned' => true, 'participant_id' => $participantId]);
