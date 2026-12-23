<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod(['DELETE', 'POST']);

$user = Auth::requireUser();
$id = Request::idParam('id');
if ($id <= 0) {
    Response::error('Hiányzó csoport azonosító.', 400);
}

$db = Database::pdo();
$stmt = $db->prepare('SELECT id FROM participant_groups WHERE id = ? AND user_id = ? LIMIT 1');
$stmt->execute([$id, (int) $user['id']]);
if ($stmt->fetchColumn() === false) {
    Response::error('A csoport nem található.', 404);
}

$db->prepare('DELETE FROM participant_groups WHERE id = ? AND user_id = ?')->execute([$id, (int) $user['id']]);
Response::ok(['deleted' => true]);
