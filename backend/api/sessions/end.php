<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();
$sessionId = (int) ($body['session_id'] ?? Request::query('session_id', 0));

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
}

$db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL, paused_at = NULL, revealed_at = NULL WHERE id = ?")->execute([$sessionId]);
Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
