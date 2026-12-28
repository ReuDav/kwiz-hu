<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();

$quizId = (int) ($body['quiz_id'] ?? 0);
$quiz = Quiz::findQuiz($db, $quizId);
if ($quiz === null) {
    Response::error('A kvíz nem található.', 404);
}
if ((int) $quiz['creator_id'] !== (int) $user['id']) {
    Response::error('Csak a saját kvízedből indíthatsz munkamenetet.', 403);
}
if (count($quiz['questions']) === 0) {
    Response::error('A kvízhez legalább egy kérdés kell a hosztoláshoz.', 422);
}

$mode = (string) ($body['mode'] ?? 'live') === 'assigned' ? 'assigned' : 'live';
$paceType = (string) ($body['pace_type'] ?? 'instructor') === 'player' ? 'player' : 'instructor';
if ($mode === 'assigned') {
    $paceType = 'player';
}
$gameStyle = (string) ($body['game_style'] ?? 'classic') === 'test' ? 'test' : 'classic';
// Kérdések keverése: a sorrendet a munkamenet véletlen magja dönti el, így mindenki ugyanazt látja.
$shuffleQuestions = (bool) ($body['shuffle_questions'] ?? false) && count($quiz['questions']) > 1;

$settings = [
    'game_style' => $gameStyle,
    'show_correct_after' => array_key_exists('show_correct_after', $body) ? (bool) $body['show_correct_after'] : true,
    'powerups' => $gameStyle === 'classic' && (array_key_exists('powerups', $body) ? (bool) $body['powerups'] : true),
    'shuffle_questions' => $shuffleQuestions,
    'shuffle_seed' => $shuffleQuestions ? random_int(1, 2000000000) : 0,
    // Saját osztály részére: a belépőnél osztály és tagozat választó jelenik meg.
    'own_class' => $mode === 'assigned' && (bool) ($body['own_class'] ?? false),
];

// Kiadott (aszinkron) munkamenet határideje
$expiresAt = null;
if ($mode === 'assigned') {
    $minutes = (int) ($body['expires_in_minutes'] ?? 1440);
    $minutes = max(5, min(60 * 24 * 60, $minutes)); // 5 perc .. 60 nap
    $expiresAt = gmdate('Y-m-d H:i:s', time() + $minutes * 60);
}

// Kiadott munkamenet azonnal aktív (a résztvevők bármikor kitölthetik)
$status = $mode === 'assigned' ? 'active' : 'waiting';
$now = now_utc();

$sessionId = 0;
for ($attempt = 0; $attempt < 10; $attempt++) {
    $joinCode = generate_join_code($db);
    try {
        $stmt = $db->prepare(
            'INSERT INTO sessions (quiz_id, host_id, join_code, mode, pace_type, status, current_question_index, question_started_at, settings_json, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, NULL, ?, ?, ?)'
        );
        $stmt->execute([
            $quizId,
            $user['id'],
            $joinCode,
            $mode,
            $paceType,
            $status,
            json_encode($settings, JSON_UNESCAPED_UNICODE),
            $expiresAt,
            $now,
        ]);
        $sessionId = (int) $db->lastInsertId();
        break;
    } catch (PDOException $e) {
        // 23000 = duplicate join_code, új kóddal próbáljuk újra
        if ((string) $e->getCode() !== '23000' || $attempt === 9) {
            throw $e;
        }
    }
}

Response::ok(['session' => Quiz::findSession($db, $sessionId)], 201);
