<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$db = Database::pdo();
$id = (int) Request::query('id', 0);
if ($id <= 0) {
    Response::error('Hiányzó munkamenet azonosító.', 400);
}

$session = Quiz::findSession($db, $id);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod ehhez a munkamenethez.', 403);
}

// Ha a munkamenet lejárt, zárjuk le
if ($session['status'] === 'active' && $session['expires_at'] !== null) {
    $expiresTs = strtotime((string) $session['expires_at']);
    if ($expiresTs !== false && $expiresTs < time()) {
        $db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL WHERE id = ? AND status = 'active'")->execute([$id]);
        $session = Quiz::findSession($db, $id);
    }
}

$quiz = Quiz::findQuiz($db, (int) $session['quiz_id'], true);

// Résztvevők
$stmt = $db->prepare('SELECT * FROM participants WHERE session_id = ? ORDER BY score DESC, id ASC');
$stmt->execute([$id]);
$participants = [];
$activeCount = 0;
foreach ($stmt->fetchAll() as $row) {
    $powerups = json_decode((string) ($row['powerups_json'] ?? '[]'), true);
    $powerups = is_array($powerups) ? array_values(array_filter($powerups, 'is_string')) : [];
    $isKicked = (int) $row['is_kicked'] === 1;
    if (!$isKicked) {
        $activeCount++;
    }
    $participants[] = [
        'id' => (int) $row['id'],
        'nickname' => (string) $row['nickname'],
        'avatar' => (string) $row['avatar'],
        'class_grade' => isset($row['class_grade']) && $row['class_grade'] !== null && $row['class_grade'] !== '' ? (string) $row['class_grade'] : null,
        'class_track' => isset($row['class_track']) && $row['class_track'] !== null && $row['class_track'] !== '' ? (string) $row['class_track'] : null,
        'class_label' => class_label(isset($row['class_grade']) ? (string) $row['class_grade'] : null, isset($row['class_track']) ? (string) $row['class_track'] : null),
        'score' => (int) $row['score'],
        'streak' => (int) $row['streak'],
        'current_question_index' => (int) $row['current_question_index'],
        'powerups' => $powerups,
        'is_kicked' => $isKicked,
        'kicked_at' => $isKicked ? iso_utc($row['kicked_at'] !== null ? (string) $row['kicked_at'] : null) : null,
        'kick_reason' => $isKicked && $row['kick_reason'] !== null && $row['kick_reason'] !== '' ? (string) $row['kick_reason'] : null,
        'last_seen_at' => iso_utc($row['last_seen_at'] !== null ? (string) $row['last_seen_at'] : null),
    ];
}

// Statisztika az aktuális kérdésre
$questionIndex = (int) $session['current_question_index'];
$questions = Game::sessionQuestions(Quiz::sessionSettings($db, $id), $quiz['questions'] ?? []);
$currentQuestion = $questions[$questionIndex] ?? null;
$answered = 0;
$optionCounts = [];

if ($currentQuestion !== null) {
    $stmt = $db->prepare('SELECT r.selected_answer_json FROM responses r JOIN participants p ON p.id = r.participant_id WHERE r.session_id = ? AND r.question_id = ? AND p.session_id = r.session_id AND p.is_kicked = 0');
    $stmt->execute([$id, $currentQuestion['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $answer = json_decode((string) $json, true);
        $answered++;
        foreach ((array) $answer as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $key = (int) $value;
                $optionCounts[$key] = ($optionCounts[$key] ?? 0) + 1;
            }
        }
    }
}

$optionCountsOut = [];
$optionCountsOut = (object) $optionCounts;

// Szabályszegések (teljes képernyő elhagyása, vizsgálati eszköz) a játékosokhoz
$violations = [];
try {
    $vStmt = $db->prepare('SELECT v.id, v.participant_id, v.kind, v.occurred_at, p.nickname, p.avatar FROM participant_violations v JOIN participants p ON p.id = v.participant_id WHERE v.session_id = ? ORDER BY v.id DESC LIMIT 100');
    $vStmt->execute([$id]);
    foreach ($vStmt->fetchAll() as $v) {
        $violations[] = [
            'id' => (int) $v['id'],
            'participant_id' => (int) $v['participant_id'],
            'nickname' => (string) $v['nickname'],
            'avatar' => (string) $v['avatar'],
            'kind' => (string) $v['kind'],
            'occurred_at' => iso_utc($v['occurred_at'] !== null ? (string) $v['occurred_at'] : null),
        ];
    }
} catch (Throwable $e) {
    $violations = [];
}

Response::ok([
    'session' => $session,
    'quiz' => [
        'id' => (int) $quiz['id'],
        'title' => (string) $quiz['title'],
        'questions' => $questions,
    ],
    'participants' => $participants,
    'violations' => $violations,
    'stats' => [
        'question_index' => $questionIndex,
        'answered' => $answered,
        'total' => $activeCount,
        'option_counts' => $optionCountsOut,
    ],
    'server_time' => iso_utc(now_utc()),
]);
