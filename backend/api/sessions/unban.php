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

$find = $db->prepare('SELECT id, is_kicked FROM participants WHERE id = ? AND session_id = ? LIMIT 1');
$find->execute([$participantId, $sessionId]);
$participant = $find->fetch();
if (!is_array($participant)) {
    Response::error('A résztvevő nem található.', 404);
}

// A név szerinti és az eszköz szerinti kitiltás is feloldódik, csak ebben a játékban.
$db->prepare('UPDATE participants SET is_kicked = 0, device_banned = 0, kicked_at = NULL, kick_reason = NULL WHERE id = ? AND session_id = ?')
    ->execute([$participantId, $sessionId]);

Response::ok(['unbanned' => true, 'participant_id' => $participantId]);
