<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();
$token = (string) ($body['token'] ?? '');
$questionId = (int) ($body['question_id'] ?? 0);
$action = (string) ($body['action'] ?? 'list');

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
if ($questionId <= 0) {
    Response::error('Hiányzó kérdés azonosító.', 400);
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
$mode = (string) $p['mode'];
$pace = (string) $p['pace_type'];
$status = (string) $p['status'];

if ($status !== 'active') {
    Response::error('A játék nem aktív.', 422);
}

$questions = Game::sessionQuestions($p['settings'], Quiz::fetchQuestions($db, (int) $p['quiz_id'], true));
$count = count($questions);
$isHostPaced = ($mode === 'live' && $pace === 'instructor');
$activeIndex = $isHostPaced ? (int) $p['session_index'] : (int) $p['current_question_index'];
$question = ($activeIndex >= 0 && $activeIndex < $count) ? $questions[$activeIndex] : null;

if ($question === null || (int) $question['id'] !== $questionId || $question['type'] !== 'discussion_board') {
    Response::error('Ez nem az aktuális beszélgetőtábla.', 409);
}

$meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];
$allowComments = !array_key_exists('allow_comments', $meta) || !empty($meta['allow_comments']);
$allowMultiple = !array_key_exists('allow_multiple_posts', $meta) || !empty($meta['allow_multiple_posts']);

if ($action === 'post') {
    $ip = client_ip();
    $playerKey = (string) $participantId;
    RateLimiter::check('discussion_post_player', $playerKey, 10, 60, 120);
    RateLimiter::check('discussion_post_ip', $ip, 60, 60, 120);
    RateLimiter::fail('discussion_post_player', $playerKey, 10, 60, 120);
    RateLimiter::fail('discussion_post_ip', $ip, 60, 60, 120);

    $text = clean_text((string) ($body['body'] ?? ''), 500);
    if (mb_strlen($text) < 1) {
        Response::error('Írj be egy bejegyzést.', 422);
    }
    if (Profanity::containsProfanity($text)) {
        Response::error('Ez a bejegyzés nem használható. Fogalmazz meg másképp!', 422);
    }
    $mine = $db->prepare('SELECT COUNT(*) FROM discussion_posts WHERE session_id = ? AND question_id = ? AND participant_id = ?');
    $mine->execute([$sessionId, $questionId, $participantId]);
    $myCount = (int) $mine->fetchColumn();
    if (!$allowMultiple && $myCount > 0) {
        Response::error('Ebben a beszélgetésben csak egy bejegyzést írhatsz.', 422);
    }
    if ($myCount >= 20) {
        Response::error('Elérted a bejegyzések számának korlátját.', 422);
    }
    $ins = $db->prepare('INSERT INTO discussion_posts (session_id, question_id, participant_id, body, created_at) VALUES (?, ?, ?, ?, ?)');
    $ins->execute([$sessionId, $questionId, $participantId, $text, now_utc()]);
} elseif ($action === 'comment') {
    if (!$allowComments) {
        Response::error('A hozzászólások ki vannak kapcsolva.', 422);
    }
    $ip = client_ip();
    $playerKey = (string) $participantId;
    RateLimiter::check('discussion_comment_player', $playerKey, 15, 60, 120);
    RateLimiter::check('discussion_comment_ip', $ip, 90, 60, 120);
    RateLimiter::fail('discussion_comment_player', $playerKey, 15, 60, 120);
    RateLimiter::fail('discussion_comment_ip', $ip, 90, 60, 120);

    $postId = (int) ($body['post_id'] ?? 0);
    $text = clean_text((string) ($body['body'] ?? ''), 300);
    if ($postId <= 0 || $text === '') {
        Response::error('Írj be egy hozzászólást.', 422);
    }
    if (Profanity::containsProfanity($text)) {
        Response::error('Ez a hozzászólás nem használható. Fogalmazz meg másképp!', 422);
    }
    $chk = $db->prepare('SELECT id FROM discussion_posts WHERE id = ? AND session_id = ? AND question_id = ? LIMIT 1');
    $chk->execute([$postId, $sessionId, $questionId]);
    if ($chk->fetchColumn() === false) {
        Response::error('A bejegyzés nem található.', 404);
    }
    $ins = $db->prepare('INSERT INTO discussion_comments (post_id, participant_id, body, created_at) VALUES (?, ?, ?, ?)');
    $ins->execute([$postId, $participantId, $text, now_utc()]);
} elseif ($action === 'like') {
    $postId = (int) ($body['post_id'] ?? 0);
    if ($postId <= 0) {
        Response::error('Hiányzó bejegyzés azonosító.', 400);
    }
    $chk = $db->prepare('SELECT id FROM discussion_posts WHERE id = ? AND session_id = ? AND question_id = ? LIMIT 1');
    $chk->execute([$postId, $sessionId, $questionId]);
    if ($chk->fetchColumn() === false) {
        Response::error('A bejegyzés nem található.', 404);
    }
    $exists = $db->prepare('SELECT 1 FROM discussion_likes WHERE post_id = ? AND participant_id = ? LIMIT 1');
    $exists->execute([$postId, $participantId]);
    if ($exists->fetchColumn() !== false) {
        $db->prepare('DELETE FROM discussion_likes WHERE post_id = ? AND participant_id = ?')->execute([$postId, $participantId]);
    } else {
        $db->prepare('INSERT INTO discussion_likes (post_id, participant_id, created_at) VALUES (?, ?, ?)')->execute([$postId, $participantId, now_utc()]);
    }
} elseif ($action !== 'list') {
    Response::error('Ismeretlen művelet.', 422);
}

$board = Game::discussionBoard($db, $sessionId, $questionId, $participantId, $meta);
Response::ok(['board' => $board]);
