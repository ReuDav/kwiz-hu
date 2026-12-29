<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

$method = Request::method();
$db = Database::pdo();

if ($method === 'GET') {
    $scope = (string) Request::query('scope', 'mine');
    $select = 'SELECT q.id, q.creator_id, q.title, q.description, q.category, q.is_public,
                      q.created_at, q.updated_at, u.name AS creator_name,
                      COALESCE(qc.question_count, 0) AS question_count
               FROM quizzes q
               JOIN users u ON u.id = q.creator_id
               LEFT JOIN (SELECT quiz_id, COUNT(*) AS question_count FROM questions GROUP BY quiz_id) qc ON qc.quiz_id = q.id';

    $user = null;
    if ($scope === 'public') {
        $cacheKey = 'quiz_list:public';
    } else {
        $user = Auth::requireUser();
        $cacheKey = 'quiz_list:mine:' . (int) $user['id'];
    }

    // Rövid élettartamú lista-cache; bármely kvízírás azonnal törli.
    $quizzes = Cache::remember($cacheKey, 30, static function () use ($db, $scope, $select, $user): array {
        if ($scope === 'public') {
            $stmt = $db->prepare($select . ' WHERE q.is_public = 1 ORDER BY q.updated_at DESC');
            $stmt->execute();
        } else {
            $stmt = $db->prepare($select . ' WHERE q.creator_id = ? ORDER BY q.updated_at DESC');
            $stmt->execute([$user['id']]);
        }

        $quizzes = [];
        foreach ($stmt->fetchAll() as $row) {
            $quizzes[] = [
                'id' => (int) $row['id'],
                'creator_id' => (int) $row['creator_id'],
                'creator_name' => (string) $row['creator_name'],
                'title' => (string) $row['title'],
                'description' => $row['description'] !== null ? (string) $row['description'] : null,
                'category' => $row['category'] !== null ? (string) $row['category'] : null,
                'is_public' => (bool) $row['is_public'],
                'question_count' => (int) $row['question_count'],
                'created_at' => iso_utc((string) $row['created_at']),
                'updated_at' => iso_utc((string) $row['updated_at']),
            ];
        }
        return $quizzes;
    });
    Response::ok(['quizzes' => $quizzes]);
}

if ($method === 'POST') {
    $user = Auth::requireUser();
    $ip = client_ip();
    RateLimiter::hit('quiz_save_user', (string) $user['id'], 30, 600, 600, 'Túl sok kvízmentés.');
    RateLimiter::hit('quiz_save_ip', $ip, 60, 600, 600, 'Túl sok kvízmentés.');
    $body = Request::body();

    $title = clean_text((string) ($body['title'] ?? ''), 200);
    if (mb_strlen($title) < 3) {
        Response::error('A cím legalább 3 karakter legyen.', 422);
    }
    $description = clean_text((string) ($body['description'] ?? ''), 2000);
    $category = clean_text((string) ($body['category'] ?? ''), 100);
    $isPublic = !empty($body['is_public']) ? 1 : 0;

    $rawQuestions = $body['questions'] ?? [];
    if (!is_array($rawQuestions)) {
        Response::error('Hibás kérdéslista.', 422);
    }
    $questions = [];
    foreach (array_values($rawQuestions) as $i => $raw) {
        if (!is_array($raw)) {
            Response::error('Hibás kérdés a listában.', 422);
        }
        try {
            $questions[] = Quiz::normalizeQuestion($raw, $i + 1);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    $now = now_utc();
    $db->beginTransaction();
    try {
        $stmt = $db->prepare('INSERT INTO quizzes (creator_id, title, description, category, is_public, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$user['id'], $title, $description !== '' ? $description : null, $category !== '' ? $category : null, $isPublic, $now, $now]);
        $quizId = (int) $db->lastInsertId();

        foreach (array_chunk($questions, 100, true) as $chunk) {
            $rows = [];
            $params = [];
            foreach ($chunk as $index => $q) {
                $rows[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push(
                    $params,
                    $quizId,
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
            }
            $db->prepare('INSERT INTO questions (quiz_id, order_index, question_type, question_text, media_url, options_json, correct_answers_json, time_limit, points, explanation, metadata_json) VALUES ' . implode(',', $rows))
                ->execute($params);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
    Quiz::forgetQuizLists((int) $user['id']);

    Response::ok(['quiz' => Quiz::findQuiz($db, $quizId)], 201);
}

Response::error('Nem támogatott metódus.', 405);
