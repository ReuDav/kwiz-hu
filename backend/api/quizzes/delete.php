<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod(['DELETE', 'POST']);

$user = Auth::requireUser();
$id = Request::idParam('id');
if ($id <= 0) {
    Response::error('Hiányzó kvíz azonosító.', 400);
}

$db = Database::pdo();
$stmt = $db->prepare('SELECT id, creator_id FROM quizzes WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$quiz = $stmt->fetch();
if (!is_array($quiz)) {
    Response::error('A kvíz nem található.', 404);
}
if ((int) $quiz['creator_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod törölni ezt a kvízt.', 403);
}

$db->prepare('DELETE FROM quizzes WHERE id = ? AND creator_id = ?')->execute([$id, $user['id']]);
Quiz::forget($id);
Quiz::forgetQuizLists((int) $user['id']);
Response::ok(['deleted' => true]);
