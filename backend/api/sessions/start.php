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
if ($session['status'] !== 'waiting') {
    Response::error('A munkamenet már elindult vagy befejeződött.', 422);
}

$count = count(Quiz::fetchQuestions($db, (int) $session['quiz_id'], false));
if ($count === 0) {
    Response::error('A kvízhez legalább egy kérdés kell.', 422);
}

// A játék 3 másodperc múlva indul: addig a kliens 3-2-1 visszaszámlálást mutat, és az időzítő még nem telik.
$startAt = ms_to_utc(microtime(true) * 1000.0 + 3000.0);
$db->prepare("UPDATE sessions SET status = 'active', current_question_index = 0, question_started_at = ?, paused_at = NULL, revealed_at = NULL WHERE id = ? AND status = 'waiting'")
    ->execute([$startAt, $sessionId]);

Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
