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
if ($session['mode'] !== 'live') {
    Response::error('Az időzítő szüneteltetése csak élő játékban működik.', 422);
}
if ($session['revealed_at'] !== null) {
    Response::error('A helyes válasz már felfedve. Lépj tovább a következő kérdésre.', 422);
}

if ($session['paused_at'] === null) {
    $db->prepare("UPDATE sessions SET paused_at = ? WHERE id = ? AND status = 'active' AND paused_at IS NULL")
        ->execute([now_utc_ms(), $sessionId]);
}

Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
