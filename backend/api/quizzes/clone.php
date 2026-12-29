<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();
$id = (int) ($body['id'] ?? Request::query('id', 0));

if ($id <= 0) {
    Response::error('Hiányzó kvíz azonosító.', 400);
}

$quiz = Quiz::findQuiz($db, $id);
if ($quiz === null) {
    Response::error('A kvíz nem található.', 404);
}
$isOwner = (int) $quiz['creator_id'] === (int) $user['id'];
if (!$quiz['is_public'] && !$isOwner) {
    Response::error('A kvíz nem található.', 404);
}

$baseTitle = mb_substr(trim((string) $quiz['title']), 0, 188);
$title = $baseTitle . ' (másolat)';
$customTitle = clean_text((string) ($body['title'] ?? ''), 200);
if ($customTitle !== '' && mb_strlen($customTitle) >= 3) {
    $title = $customTitle;
}
$now = now_utc();

$db->beginTransaction();
try {
    $stmt = $db->prepare(
        'INSERT INTO quizzes (creator_id, title, description, category, is_public, created_at, updated_at)
         VALUES (?, ?, ?, ?, 0, ?, ?)'
    );
    $stmt->execute([
        $user['id'],
        $title,
        $quiz['description'],
        $quiz['category'],
        $now,
        $now,
    ]);
    $newId = (int) $db->lastInsertId();

    $copy = $db->prepare(
        'INSERT INTO questions (quiz_id, order_index, question_type, question_text, media_url, options_json, correct_answers_json, time_limit, points, explanation, metadata_json)
         SELECT ?, order_index, question_type, question_text, media_url, options_json, correct_answers_json, time_limit, points, explanation, metadata_json
         FROM questions WHERE quiz_id = ? ORDER BY order_index ASC, id ASC'
    );
    $copy->execute([$newId, $id]);

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

Quiz::forgetQuizLists((int) $user['id']);

Response::ok(['quiz' => Quiz::findQuiz($db, $newId)], 201);
