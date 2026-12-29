<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$db = Database::pdo();
$token = (string) Request::query('token', '');
$arm = (string) Request::query('arm', '1') !== '0';

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}

$p = Game::findParticipant($db, $token);
if ($p === null) {
    Response::error('A játékos nem található. Csatlakozz újra a kóddal.', 404);
}
if ((int) $p['is_kicked'] === 1) {
    Response::error('A hoszt kitiltott ebből a játékból.', 403, ['kicked' => true]);
}

Game::expireIfNeeded($db, $p);

$participantId = (int) $p['id'];
$sessionId = (int) $p['session_id'];
$status = (string) $p['status'];
$mode = (string) $p['mode'];
$pace = (string) $p['pace_type'];
$settings = $p['settings'];
$gameStyle = (string) ($settings['game_style'] ?? 'classic');
$isOpen = Game::isSessionOpen($p);

$db->prepare('UPDATE participants SET last_seen_at = ? WHERE id = ?')->execute([now_utc(), $participantId]);

$quizRow = ['id' => (int) $p['quiz_id'], 'title' => (string) ($p['quiz_title'] ?? '')];

$questions = Game::sessionQuestions($settings, Quiz::fetchQuestions($db, (int) $p['quiz_id'], true));
$count = count($questions);

$isHostPaced = ($mode === 'live' && $pace === 'instructor');
$isPaused = $p['session_paused_at'] !== null;
$isRevealed = $isHostPaced && $p['session_revealed_at'] !== null;

$index = 0;
$startedAt = null;
$isRetryQuestion = false;

if ($isHostPaced) {
    $index = (int) $p['session_index'];
    $startedAt = $p['session_started_at'] !== null ? (string) $p['session_started_at'] : null;
} else {
    $retryQuestionId = isset($p['retry_question_id']) && $p['retry_question_id'] !== null ? (int) $p['retry_question_id'] : 0;
    if ($retryQuestionId > 0) {
        $retryIndex = null;
        foreach ($questions as $qi => $qq) {
            if ((int) $qq['id'] === $retryQuestionId) {
                $retryIndex = $qi;
                break;
            }
        }
        if ($retryIndex === null) {
            $db->prepare('UPDATE participants SET retry_question_id = NULL WHERE id = ?')->execute([$participantId]);
        } else {
            $index = $retryIndex;
            $isRetryQuestion = true;
        }
    }
    if (!$isRetryQuestion) {
        $index = (int) $p['current_question_index'];
    }
    $startedAt = $p['question_started_at'] !== null ? (string) $p['question_started_at'] : null;
    if ($isOpen && $status === 'active' && $index >= 0 && $index < $count && $startedAt === null && $arm) {
        $startedAt = now_utc_ms();
        $db->prepare('UPDATE participants SET question_started_at = ? WHERE id = ?')->execute([$startedAt, $participantId]);
    }
}

$questionOut = null;

if ($isOpen && $status === 'active' && $index >= 0 && $index < $count) {
    $question = $questions[$index];

    $stmt = $db->prepare('SELECT * FROM responses WHERE session_id = ? AND participant_id = ? AND question_id = ? LIMIT 1');
    $stmt->execute([$sessionId, $participantId, (int) $question['id']]);
    $response = $stmt->fetch();
    $hasResponse = is_array($response);

    $activeUse = Game::activePowerupUse($p, (int) $question['id']);
    $timeFrozen = $activeUse !== null && ($activeUse['powerup'] ?? '') === 'time_freeze';
    $timeLimitMs = (int) $question['time_limit'] * 1000 + ($timeFrozen ? Game::POWER_TIME_FREEZE_MS : 0);
    $remainingMs = $timeLimitMs;
    if ($startedAt !== null) {
        // Szünet alatt az időzítő áll: a szünet kezdetéig eltelt idő számít
        $refMs = $isPaused ? utc_to_ms((string) $p['session_paused_at']) : (microtime(true) * 1000.0);
        $elapsedMs = $refMs - utc_to_ms($startedAt);
        // Indításkori visszaszámlálásnál a kezdés a jövőben van: a teljes idő még hátravan.
        $remainingMs = (int) max(0.0, $timeLimitMs - $elapsedMs);
    }

    $questionOut = Game::publicQuestion($question, $index);
    // A következő kérdés képének címe előtöltéshez (a választ nem tartalmazza).
    $nextMediaUrl = null;
    if (!$isRetryQuestion && $index + 1 < $count) {
        $nextQuestion = $questions[$index + 1];
        $nextMeta = is_array($nextQuestion['metadata'] ?? null) ? $nextQuestion['metadata'] : [];
        $metaImage = $nextMeta['image_url'] ?? null;
        $candidate = is_string($metaImage) && $metaImage !== '' ? $metaImage : ($nextQuestion['media_url'] ?? null);
        if (is_string($candidate) && $candidate !== '') {
            $nextMediaUrl = $candidate;
        }
    }
    $questionOut['next_media_url'] = $nextMediaUrl;
    if ($question['type'] === 'discussion_board') {
        $qmeta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];
        $questionOut['board'] = Game::discussionBoard($db, $sessionId, (int) $question['id'], $participantId, $qmeta);
    }
    if ($question['type'] === 'poll') {
        $poll = Game::pollCounts($db, $sessionId, (int) $question['id']);
        $questionOut['poll_counts'] = (object) $poll['counts'];
        $questionOut['poll_total'] = $poll['total'];
    }
    $questionOut['hidden_options'] = ($activeUse !== null && ($activeUse['powerup'] ?? '') === 'fifty_fifty') ? array_values((array) ($activeUse['hidden'] ?? [])) : [];
    $questionOut['double_points'] = ($activeUse !== null && ($activeUse['powerup'] ?? '') === 'double_points');
    $questionOut['active_power'] = $activeUse !== null ? (string) ($activeUse['powerup'] ?? '') : null;
    $questionOut['started_at'] = iso_utc($startedAt);
    $questionOut['remaining_ms'] = $remainingMs;
    $questionOut['paused'] = $isPaused && !$isRevealed;
    $questionOut['revealed'] = $isRevealed;
    if ($isRevealed) {
        $questionOut['correct_answers'] = $question['correct_answers'] ?? [];
        $questionOut['metadata'] = $question['metadata'] ?? new stdClass();
        $questionOut['explanation'] = $question['explanation'] ?? null;
    }
    $questionOut['is_retry'] = $isRetryQuestion;
    if ($isRetryQuestion) {
        // Újrapróbálkozás: a régi válasz ellenére újra lehet válaszolni.
        $questionOut['already_answered'] = false;
        $questionOut['my_answer'] = null;
        $questionOut['my_is_correct'] = null;
        $questionOut['my_points'] = null;
    } else {
        $questionOut['already_answered'] = $hasResponse;
        $questionOut['my_answer'] = $hasResponse ? json_decode((string) $response['selected_answer_json'], true) : null;
        $questionOut['my_is_correct'] = $hasResponse && $response['is_correct'] !== null ? ((int) $response['is_correct'] === 1) : null;
        $questionOut['my_points'] = $hasResponse ? (int) $response['points_earned'] : null;
    }
}

// Utólagos áttekintés a játék végén, vagy ha a játékos már minden kérdésre válaszolt
$review = null;
$completed = ($status === 'finished')
    || (!$isHostPaced && $status === 'active' && $isOpen && !$isRetryQuestion && $index >= $count);
if ($completed) {
    $stmt = $db->prepare('SELECT * FROM responses WHERE session_id = ? AND participant_id = ?');
    $stmt->execute([$sessionId, $participantId]);
    $myResponses = [];
    foreach ($stmt->fetchAll() as $r) {
        $myResponses[(int) $r['question_id']] = $r;
    }

    $review = [];
    foreach ($questions as $i => $q) {
        $r = $myResponses[(int) $q['id']] ?? null;
        $firstTry = $r !== null && isset($r['first_try_correct']) && $r['first_try_correct'] !== null
            ? ((int) $r['first_try_correct'] === 1)
            : ($r !== null && $r['is_correct'] !== null ? ((int) $r['is_correct'] === 1) : null);
        $review[] = [
            'id' => (int) $q['id'],
            'index' => $i,
            'type' => (string) $q['type'],
            'question_text' => (string) $q['question_text'],
            'media_url' => $q['media_url'] ?? null,
            'options' => $q['options'] ?? [],
            'correct_answers' => $q['correct_answers'] ?? [],
            'explanation' => $q['explanation'] ?? null,
            'metadata' => $q['metadata'] ?? new stdClass(),
            'points' => (int) $q['points'],
            'answered' => $r !== null,
            'my_answer' => $r !== null ? json_decode((string) $r['selected_answer_json'], true) : null,
            'my_is_correct' => $r !== null && $r['is_correct'] !== null ? ((int) $r['is_correct'] === 1) : null,
            'my_points' => $r !== null ? (int) $r['points_earned'] : 0,
            'my_time_ms' => $r !== null ? (int) $r['response_time_ms'] : null,
            'attempt_count' => $r !== null ? (int) ($r['attempt_count'] ?? 1) : 0,
            'first_try_failed' => $firstTry === false,
        ];
    }
}

$boardInfo = Game::board($db, $sessionId, $participantId);

Response::ok([
    'participant' => [
        'id' => $participantId,
        'nickname' => (string) $p['nickname'],
        'avatar' => (string) $p['avatar'],
        'score' => (int) $p['score'],
        'streak' => (int) $p['streak'],
        'powerups' => $p['powerups'],
        'bonus' => $p['bonus'],
        'current_question_index' => (int) $p['current_question_index'],
    ],
    'session' => [
        'id' => $sessionId,
        'join_code' => (string) $p['join_code'],
        'status' => $status,
        'mode' => $mode,
        'pace_type' => $pace,
        'game_style' => $gameStyle,
        'powerups_enabled' => Game::powerupsEnabled($settings),
        'show_correct_after' => (bool) ($settings['show_correct_after'] ?? true),
        'question_index' => $index,
        'question_count' => $count,
        'paused' => $isPaused,
        'revealed' => $isRevealed,
        'opens_at' => isset($p['opens_at']) && $p['opens_at'] !== null ? iso_utc((string) $p['opens_at']) : null,
        'not_open' => $status === 'active' && !$isOpen,
        'expires_at' => iso_utc($p['expires_at'] !== null ? (string) $p['expires_at'] : null),
        'retry_count' => max(0, (int) ($settings['retry_count'] ?? 0)),
    ],
    'quiz' => [
        'id' => (int) $quizRow['id'],
        'title' => (string) $quizRow['title'],
    ],
    'question' => $questionOut,
    'leaderboard' => $boardInfo['leaderboard'],
    'players' => $boardInfo['players'],
    'rank' => $boardInfo['rank'],
    'total_participants' => $boardInfo['total'],
    'review' => $review,
    'server_time' => iso_utc(now_utc()),
]);
