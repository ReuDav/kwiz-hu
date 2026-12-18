<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod(['PUT', 'POST']);

$user = Auth::requireUser();
$ip = client_ip();
RateLimiter::hit('quiz_save_user', (string) $user['id'], 30, 600, 600, 'Túl sok kvízmentés.');
RateLimiter::hit('quiz_save_ip', $ip, 60, 600, 600, 'Túl sok kvízmentés.');
$db = Database::pdo();
$body = Request::body();

$id = Request::idParam('id');
if ($id <= 0) {
    Response::error('Hiányzó kvíz azonosító.', 400);
}

$existing = Quiz::findQuiz($db, $id);
if ($existing === null) {
    Response::error('A kvíz nem található.', 404);
}
if ((int) $existing['creator_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod módosítani ezt a kvízt.', 403);
}

$title = clean_text((string) ($body['title'] ?? $existing['title']), 200);
if (mb_strlen($title) < 3) {
    Response::error('A cím legalább 3 karakter legyen.', 422);
}
$description = array_key_exists('description', $body)
    ? clean_text((string) $body['description'], 2000)
    : (string) ($existing['description'] ?? '');
$category = array_key_exists('category', $body)
    ? clean_text((string) $body['category'], 100)
    : (string) ($existing['category'] ?? '');
$isPublic = array_key_exists('is_public', $body) ? (!empty($body['is_public']) ? 1 : 0) : ($existing['is_public'] ? 1 : 0);

$normalized = null;
if (array_key_exists('questions', $body)) {
    if (!is_array($body['questions'])) {
        Response::error('Hibás kérdéslista.', 422);
    }
    $normalized = [];
    foreach (array_values($body['questions']) as $i => $raw) {
        if (!is_array($raw)) {
            Response::error('Hibás kérdés a listában.', 422);
        }
        try {
            $item = Quiz::normalizeQuestion($raw, $i + 1);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }
        $item['id'] = isset($raw['id']) ? (int) $raw['id'] : null;
        $normalized[] = $item;
    }
}

$db->beginTransaction();
try {
    $stmt = $db->prepare('UPDATE quizzes SET title = ?, description = ?, category = ?, is_public = ?, updated_at = ? WHERE id = ? AND creator_id = ?');
    $stmt->execute([$title, $description !== '' ? $description : null, $category !== '' ? $category : null, $isPublic, now_utc(), $id, $user['id']]);

    if ($normalized !== null) {
        $existingIds = array_map('intval', array_column($existing['questions'], 'id'));
        $keepIds = [];

        $update = $db->prepare('UPDATE questions SET order_index = ?, question_type = ?, question_text = ?, media_url = ?, options_json = ?, correct_answers_json = ?, time_limit = ?, points = ?, explanation = ?, metadata_json = ? WHERE id = ? AND quiz_id = ?');
        $insert = $db->prepare('INSERT INTO questions (quiz_id, order_index, question_type, question_text, media_url, options_json, correct_answers_json, time_limit, points, explanation, metadata_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

        foreach ($normalized as $index => $q) {
            $params = [
                $q['type'],
                $q['question_text'],
                $q['media_url'],
                json_encode($q['options'], JSON_UNESCAPED_UNICODE),
                json_encode($q['correct_answers'], JSON_UNESCAPED_UNICODE),
                $q['time_limit'],
                $q['points'],
                $q['explanation'],
                json_encode($q['metadata'], JSON_UNESCAPED_UNICODE),
            ];
            if ($q['id'] !== null && in_array($q['id'], $existingIds, true)) {
                $update->execute(array_merge([$index], $params, [$q['id'], $id]));
                $keepIds[] = $q['id'];
            } else {
                $insert->execute(array_merge([$id, $index], $params));
                $keepIds[] = (int) $db->lastInsertId();
            }
        }

        $toDelete = array_values(array_diff($existingIds, $keepIds));
        if ($toDelete !== []) {
            $placeholders = implode(',', array_fill(0, count($toDelete), '?'));
            $del = $db->prepare("DELETE FROM questions WHERE quiz_id = ? AND id IN ($placeholders)");
            $del->execute(array_merge([$id], $toDelete));
        }
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}

Response::ok(['quiz' => Quiz::findQuiz($db, $id)]);
