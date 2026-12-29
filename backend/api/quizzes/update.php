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
        $existingSet = array_flip($existingIds);
        $keepIds = [];

        // Meglévő kérdés frissítése és új kérdés beszúrása egyetlen, több soros
        // INSERT ... ON DUPLICATE KEY UPDATE lekérdezéssel (100 kérdésenként).
        foreach (array_chunk($normalized, 100, true) as $chunk) {
            $rows = [];
            $params = [];
            foreach ($chunk as $index => $q) {
                $isExisting = $q['id'] !== null && isset($existingSet[$q['id']]);
                $rows[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push(
                    $params,
                    $isExisting ? $q['id'] : null,
                    $id,
                    $index,
                    $q['type'],
                    $q['question_text'],
                    $q['media_url'],
                    json_encode($q['options'], JSON_UNESCAPED_UNICODE),
                    json_encode($q['correct_answers'], JSON_UNESCAPED_UNICODE),
                    $q['time_limit'],
                    $q['points'],
                    $q['explanation'],
                    json_encode($q['metadata'], JSON_UNESCAPED_UNICODE)
                );
                if ($isExisting) {
                    $keepIds[] = (int) $q['id'];
                }
            }
            $sql = 'INSERT INTO questions (id, quiz_id, order_index, question_type, question_text, media_url, options_json, correct_answers_json, time_limit, points, explanation, metadata_json) VALUES '
                . implode(',', $rows)
                . ' ON DUPLICATE KEY UPDATE order_index = VALUES(order_index), question_type = VALUES(question_type), question_text = VALUES(question_text), media_url = VALUES(media_url), options_json = VALUES(options_json), correct_answers_json = VALUES(correct_answers_json), time_limit = VALUES(time_limit), points = VALUES(points), explanation = VALUES(explanation), metadata_json = VALUES(metadata_json)';
            $db->prepare($sql)->execute($params);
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
Quiz::forget($id);
Quiz::forgetQuizLists((int) $user['id']);

Response::ok(['quiz' => Quiz::findQuiz($db, $id)]);
