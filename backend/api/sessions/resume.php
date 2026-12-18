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
if ($session['revealed_at'] !== null) {
    Response::error('A helyes válasz felfedve. Lépj tovább a következő kérdésre.', 422);
}

if ($session['paused_at'] !== null) {
    $pauseMs = max(0, (int) round((microtime(true) * 1000.0) - utc_to_ms((string) $session['paused_at'])));

    if ($pauseMs > 0) {
        // A kérdés kezdete eltolódik a szünet hosszával, így a hátralévő idő nem csökken a szünet alatt.
        // A MySQL INTERVAL ... MICROSECOND értéket vár, a $pauseMs ezredmásodperc.
        $pauseUs = $pauseMs * 1000;
        $db->prepare('UPDATE sessions SET paused_at = NULL, question_started_at = IF(question_started_at IS NULL, NULL, DATE_ADD(question_started_at, INTERVAL ? MICROSECOND)) WHERE id = ?')
            ->execute([$pauseUs, $sessionId]);
        if ($session['pace_type'] === 'player') {
            // Játékos tempójú mód: minden résztvevő saját kérdés-időzítőjét is eltoljuk
            $db->prepare('UPDATE participants SET question_started_at = DATE_ADD(question_started_at, INTERVAL ? MICROSECOND) WHERE session_id = ? AND question_started_at IS NOT NULL')
                ->execute([$pauseUs, $sessionId]);
        }
    } else {
        $db->prepare('UPDATE sessions SET paused_at = NULL WHERE id = ?')->execute([$sessionId]);
    }
}

Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
