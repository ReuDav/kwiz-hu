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
if ($session['status'] !== 'active') {
    Response::error('A munkamenet nem aktív.', 422);
}

$count = count(Quiz::fetchQuestions($db, (int) $session['quiz_id'], false));
$nextIndex = (int) $session['current_question_index'] + 1;

if ($nextIndex >= $count) {
    $db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL, paused_at = NULL, revealed_at = NULL WHERE id = ?")->execute([$sessionId]);
    Response::ok([
        'finished' => true,
        'session' => Quiz::findSession($db, $sessionId),
    ]);
}

$db->prepare('UPDATE sessions SET current_question_index = ?, question_started_at = ?, paused_at = NULL, revealed_at = NULL WHERE id = ?')
    ->execute([$nextIndex, now_utc_ms(), $sessionId]);

Response::ok([
    'finished' => false,
    'session' => Quiz::findSession($db, $sessionId),
]);
