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
if ($session['mode'] !== 'live' || $session['pace_type'] !== 'instructor') {
    Response::error('A helyes válasz felfedése csak hoszt vezérelt élő játékban működik.', 422);
}

$questions = Game::sessionQuestions(Quiz::sessionSettings($db, $sessionId), Quiz::fetchQuestions($db, (int) $session['quiz_id'], false));
$currentQuestion = $questions[(int) $session['current_question_index']] ?? null;
if ($currentQuestion !== null && in_array((string) $currentQuestion['type'], Quiz::UNSCORED_TYPES, true)) {
    Response::error('Ehhez a kérdéstípushoz nincs felfedhető helyes válasz.', 422);
}

if ($session['revealed_at'] === null) {
    // A felfedés egyszerre leállítja az időzítőt is (ha még nem volt szüneteltetve)
    $now = now_utc_ms();
    $db->prepare("UPDATE sessions SET revealed_at = ?, paused_at = COALESCE(paused_at, ?) WHERE id = ? AND status = 'active' AND revealed_at IS NULL")
        ->execute([$now, $now, $sessionId]);
}

Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
