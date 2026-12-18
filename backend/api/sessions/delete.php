<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod(['DELETE', 'POST']);

$user = Auth::requireUser();
$sessionId = Request::idParam('id');
if ($sessionId <= 0) {
    $sessionId = (int) Request::input('session_id', 0);
}
if ($sessionId <= 0) {
    Response::error('Hiányzó munkamenet azonosító.', 400);
}

$db = Database::pdo();
$stmt = $db->prepare('SELECT id, host_id FROM sessions WHERE id = ? LIMIT 1');
$stmt->execute([$sessionId]);
$session = $stmt->fetch();
if (!is_array($session)) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod törölni ezt a munkamenetet.', 403);
}

$db->prepare('DELETE FROM sessions WHERE id = ? AND host_id = ?')->execute([$sessionId, $user['id']]);
Response::ok(['deleted' => true]);
