<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$token = (string) ($body['token'] ?? '');
$questionId = (int) ($body['question_id'] ?? 0);
$powerup = (string) ($body['powerup'] ?? '');

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
if (!in_array($powerup, Game::POWERUPS, true)) {
    Response::error('Ismeretlen power-up.', 422);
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
if ($p['session_paused_at'] !== null) {
    Response::error('Az időzítő szünetel. Várj a folytatásra!', 422);
}
if ($p['session_revealed_at'] !== null && $mode === 'live' && $pace === 'instructor') {
    Response::error('A helyes választ már felfedték.', 422);
}

if (!Game::powerupsEnabled($p['settings'])) {
    Response::error('A power-upok ebben a játékstílusban nem elérhetők.', 422);
}

$powerups = $p['powerups'];
if (!in_array($powerup, $powerups, true)) {
    Response::error('Ezzel a power-uppal nem rendelkezel.', 422);
}

$questions = Quiz::fetchQuestions($db, (int) $p['quiz_id'], true);
$count = count($questions);
$isHostPaced = ($mode === 'live' && $pace === 'instructor');
$activeIndex = $isHostPaced ? (int) $p['session_index'] : (int) $p['current_question_index'];

if ($activeIndex < 0 || $activeIndex >= $count) {
    Response::error('Nincs aktuális kérdés.', 422);
}

$question = $questions[$activeIndex];
if ($questionId > 0 && $questionId !== (int) $question['id']) {
    Response::error('Nem az aktuális kérdésre vonatkozik. Töltsd újra az oldalt.', 409);
}
$questionId = (int) $question['id'];
if (in_array((string) $question['type'], Quiz::UNSCORED_TYPES, true)) {
    Response::error('Ezen a kérdéstípuson nem használható power-up.', 422);
}

$dup = $db->prepare('SELECT id FROM responses WHERE session_id = ? AND participant_id = ? AND question_id = ? LIMIT 1');
$dup->execute([$sessionId, $participantId, $questionId]);
if ($dup->fetchColumn() !== false) {
    Response::error('Erre a kérdésre már válaszoltál.', 409);
}

if (Game::activePowerupUse($p, $questionId) !== null) {
    Response::error('Ezen a kérdésen már használtál power-upot.', 422);
}

$use = ['question_id' => $questionId, 'powerup' => $powerup];
$hidden = [];

if ($powerup === 'fifty_fifty') {
    if (!in_array((string) $question['type'], ['multiple_choice', 'multiple_select', 'true_false'], true)) {
        Response::error('A felező (50-50) csak feleletválasztós kérdésnél használható.', 422);
    }
    $optionCount = count((array) $question['options']);
    $correct = array_map('intval', array_filter((array) $question['correct_answers'], 'is_numeric'));
    $wrong = [];
    for ($i = 0; $i < $optionCount; $i++) {
        if (!in_array($i, $correct, true)) {
            $wrong[] = $i;
        }
    }
    if (count($wrong) < 2) {
        Response::error('Ezen a kérdésen nem használható a felező.', 422);
    }
    shuffle($wrong);
    $hideCount = (int) ceil(count($wrong) / 2);
    $hidden = array_slice($wrong, 0, $hideCount);
    sort($hidden);
    $use['hidden'] = $hidden;
}

$remaining = array_values(array_diff($powerups, [$powerup]));

$db->prepare('UPDATE participants SET powerups_json = ?, powerup_use_json = ?, last_seen_at = ? WHERE id = ?')
    ->execute([json_encode($remaining, JSON_UNESCAPED_UNICODE), json_encode($use, JSON_UNESCAPED_UNICODE), now_utc(), $participantId]);

Response::ok([
    'powerups' => $remaining,
    'hidden_options' => $hidden,
    'double_points' => $powerup === 'double_points',
]);
