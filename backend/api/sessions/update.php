<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();

$sessionId = (int) ($body['session_id'] ?? 0);
if ($sessionId <= 0) {
    Response::error('Hiányzó munkamenet azonosító.', 400);
}

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Csak a saját munkamenetedet szerkesztheted.', 403);
}
if ((string) $session['mode'] !== 'assigned') {
    Response::error('Csak kiadott (házi) munkamenet állítható.', 422);
}

$nowTs = time();
$opensAt = utc_from_input((string) ($body['opens_at'] ?? ''));
$expiresAt = utc_from_input((string) ($body['expires_at'] ?? ''));
if ($opensAt === null || $expiresAt === null) {
    Response::error('Add meg a kezdést és a határidőt.', 422);
}
$opensTs = (int) strtotime($opensAt . ' UTC');
$expiresTs = (int) strtotime($expiresAt . ' UTC');
if ($expiresTs <= $opensTs) {
    Response::error('A határidő későbbi legyen, mint a kezdés.', 422);
}
if ($expiresTs < $nowTs) {
    Response::error('A határidő nem lehet a múltban.', 422);
}
if ($expiresTs > $nowTs + 60 * 24 * 60 * 366) {
    Response::error('A határidő legfeljebb egy év múlva lehet.', 422);
}

$retryCount = (int) ($body['retry_count'] ?? ($session['settings']['retry_count'] ?? 0));
$retryCount = max(0, min(20, $retryCount));

$settings = ($session['settings'] ?? []);
$settings['retry_count'] = $retryCount;

// Ha a munkamenet lejárt miatt lezárult, az új határidővel újra aktív lesz.
$status = (string) $session['status'] === 'finished' ? 'active' : (string) $session['status'];
$db->prepare('UPDATE sessions SET status = ?, opens_at = ?, expires_at = ?, settings_json = ? WHERE id = ? AND host_id = ?')
    ->execute([$status, $opensAt, $expiresAt, json_encode($settings, JSON_UNESCAPED_UNICODE), $sessionId, (int) $user['id']]);
Quiz::forgetSessionSettings($sessionId);

Response::ok(['session' => Quiz::findSession($db, $sessionId)]);
