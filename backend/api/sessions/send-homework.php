<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();
$body = Request::body();

$sessionId = (int) ($body['session_id'] ?? 0);
if ($sessionId <= 0) {
    Response::error('Hiányzó munkamenet azonosító.', 400);
}

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Csak a saját munkamenetedhez küldhetsz e-mailt.', 403);
}
if ((string) $session['mode'] !== 'assigned') {
    Response::error('E-mail csak kiadott (házi) munkamenethez küldhető.', 422);
}
if ((string) $session['status'] === 'finished') {
    Response::error('Ez a munkamenet már befejeződött.', 422);
}

$rawIds = $body['group_ids'] ?? [];
if (!is_array($rawIds)) {
    Response::error('Válassz legalább egy csoportot.', 422);
}
$groupIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $v): bool => $v > 0)));
if ($groupIds === []) {
    Response::error('Válassz legalább egy csoportot.', 422);
}

RateLimiter::hit('homework_mail', (string) $user['id'], 30, 600, 600, 'Túl sok e-mail kérés.');

$in = implode(',', array_fill(0, count($groupIds), '?'));
$stmt = $db->prepare(
    "SELECT m.name, m.email
     FROM participant_group_members m
     JOIN participant_groups g ON g.id = m.group_id
     WHERE g.user_id = ? AND g.id IN ($in)
     ORDER BY m.id ASC"
);
$stmt->execute(array_merge([(int) $user['id']], $groupIds));

// Címzettek összegyűjtése e-mail cím szerint (kis-nagybetűtől függetlenül, ismétlés nélkül)
$recipients = [];
foreach ($stmt->fetchAll() as $row) {
    $email = mb_strtolower(trim((string) $row['email']));
    if ($email === '' || isset($recipients[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        continue;
    }
    $recipients[$email] = clean_text((string) $row['name'], 100);
}
if ($recipients === []) {
    Response::error('A kiválasztott csoportokban nincs e-mail címmel rendelkező tag.', 422);
}
if (count($recipients) > 300) {
    Response::error('Egyszerre legfeljebb 300 címzettnek küldhetsz e-mailt.', 422);
}

$quizStmt = $db->prepare('SELECT title FROM quizzes WHERE id = ? LIMIT 1');
$quizStmt->execute([(int) $session['quiz_id']]);
$quizTitle = (string) ($quizStmt->fetchColumn() ?: 'Kvíz');

$deadlineLabel = null;
if (!empty($session['expires_at'])) {
    try {
        $dt = new DateTimeImmutable((string) $session['expires_at'], new DateTimeZone('UTC'));
        $deadlineLabel = $dt->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y. m. d. H:i');
    } catch (Throwable) {
        $deadlineLabel = null;
    }
}

$joinUrl = (string) config('app.frontend_url', 'http://127.0.0.1:5173') . '/join?code=' . (string) $session['join_code'];
$subject = 'Házi feladat: ' . $quizTitle;
$hostName = (string) $user['name'];

$sent = 0;
$failed = 0;
foreach ($recipients as $email => $name) {
    $data = [
        'recipientName' => $name,
        'quizTitle' => $quizTitle,
        'hostName' => $hostName,
        'joinUrl' => $joinUrl,
        'joinCode' => (string) $session['join_code'],
        'deadline' => $deadlineLabel,
    ];
    $html = MailTemplates::homeworkHtml($data);
    $text = MailTemplates::homeworkText($data);
    if (Mailer::sendHtml($email, $name, $subject, $html, $text)) {
        $sent++;
    } else {
        $failed++;
    }
}

$message = $failed === 0
    ? "Elküldve: {$sent} e-mail."
    : "Elküldve: {$sent} e-mail, sikertelen: {$failed}.";

Response::ok([
    'sent' => $sent,
    'failed' => $failed,
    'total' => count($recipients),
    'message' => $message,
]);
