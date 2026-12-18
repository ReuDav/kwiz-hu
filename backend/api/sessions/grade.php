<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();

$sessionId = (int) ($body['session_id'] ?? 0);
$participantId = (int) ($body['participant_id'] ?? 0);
$questionId = (int) ($body['question_id'] ?? 0);
$points = (int) ($body['points'] ?? 0);

if ($sessionId <= 0 || $participantId <= 0 || $questionId <= 0) {
    Response::error('Hiányzó azonosító.', 400);
}

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
}

$questions = Quiz::fetchQuestions($db, (int) $session['quiz_id'], true);
$question = null;
foreach ($questions as $q) {
    if ((int) $q['id'] === $questionId) {
        $question = $q;
        break;
    }
}
if ($question === null) {
    Response::error('A kérdés nem található.', 404);
}
if (!in_array($question['type'], Quiz::MANUAL_TYPES, true)) {
    Response::error('Ez a kérdéstípus nem pontozható kézzel.', 422);
}

$maxPoints = (int) $question['points'];
if ($points < 0 || $points > $maxPoints) {
    Response::error("A pontszám 0 és {$maxPoints} között lehet.", 422);
}

$db->beginTransaction();
try {
    $stmt = $db->prepare('SELECT * FROM responses WHERE session_id = ? AND participant_id = ? AND question_id = ? LIMIT 1 FOR UPDATE');
    $stmt->execute([$sessionId, $participantId, $questionId]);
    $response = $stmt->fetch();
    if (!is_array($response)) {
        $db->rollBack();
        Response::error('Ehhez a kérdéshez nem érkezett válasz.', 404);
    }
    $delta = $points - (int) $response['points_earned'];
    $isCorrect = $points > 0 ? 1 : 0;

    $db->prepare('UPDATE responses SET points_earned = ?, is_correct = ? WHERE id = ?')
        ->execute([$points, $isCorrect, (int) $response['id']]);
    $db->prepare('UPDATE participants SET score = GREATEST(0, score + ?) WHERE id = ? AND session_id = ?')
        ->execute([$delta, $participantId, $sessionId]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

$stmt = $db->prepare('SELECT score FROM participants WHERE id = ? AND session_id = ? LIMIT 1');
$stmt->execute([$participantId, $sessionId]);
$newScore = (int) ($stmt->fetchColumn() ?: 0);

Response::ok([
    'participant_id' => $participantId,
    'question_id' => $questionId,
    'points' => $points,
    'score' => $newScore,
]);
