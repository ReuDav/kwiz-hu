<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$db = Database::pdo();

$stmt = $db->prepare(
    'SELECT s.*, q.title AS quiz_title,
            (SELECT COUNT(*) FROM participants p WHERE p.session_id = s.id AND p.is_kicked = 0) AS participant_count
     FROM sessions s
     JOIN quizzes q ON q.id = s.quiz_id
     WHERE s.host_id = ?
     ORDER BY s.created_at DESC'
);
$stmt->execute([$user['id']]);

$sessions = [];
foreach ($stmt->fetchAll() as $row) {
    $session = Quiz::formatSession($row);
    $session['quiz_title'] = (string) $row['quiz_title'];
    $session['participant_count'] = (int) $row['participant_count'];
    $sessions[] = $session;
}

Response::ok(['sessions' => $sessions]);
