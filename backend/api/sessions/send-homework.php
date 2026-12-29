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

// Csoportok (opcionális)
$rawIds = $body['group_ids'] ?? [];
if (!is_array($rawIds)) {
    Response::error('Hibás csoportlista.', 422);
}
$groupIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $v): bool => $v > 0)));

// Közvetlen címzettek (opcionális): lista vagy sorokra tördelt szöveg.
// Elfogadott formák: "pelda@iskola.hu" vagy "Név <pelda@iskola.hu>".
$rawEmails = $body['emails'] ?? [];
if (is_string($rawEmails)) {
    $parts = preg_split('/[\r\n,;]+/', $rawEmails);
    $rawEmails = $parts === false ? [] : $parts;
}
if (!is_array($rawEmails)) {
    Response::error('Hibás e-mail lista.', 422);
}
$direct = [];
foreach ($rawEmails as $entry) {
    if (is_array($entry)) {
        $name = clean_text((string) ($entry['name'] ?? ''), 100);
        $emailRaw = trim((string) ($entry['email'] ?? ''));
    } else {
        $line = trim((string) $entry);
        if ($line === '') {
            continue;
        }
        $name = '';
        $emailRaw = $line;
        if (preg_match('/^(.*)<([^<>]+)>$/', $line, $m)) {
            $name = clean_text(trim($m[1], " \t\"'"), 100);
            $emailRaw = trim($m[2]);
        }
    }
    $email = mb_strtolower($emailRaw);
    if ($email === '') {
        continue;
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 190) {
        Response::error("Érvénytelen e-mail cím: {$emailRaw}", 422);
    }
    if (!isset($direct[$email])) {
        $direct[$email] = $name;
    }
}

if ($groupIds === [] && $direct === []) {
    Response::error('Adj meg legalább egy csoportot vagy e-mail címet.', 422);
}

RateLimiter::hit('homework_mail', (string) $user['id'], 30, 600, 600, 'Túl sok e-mail kérés.');

// Címzettek összegyűjtése e-mail cím szerint (kis-nagybetűtől függetlenül, ismétlés nélkül)
$recipients = [];
if ($groupIds !== []) {
    $in = implode(',', array_fill(0, count($groupIds), '?'));
    $stmt = $db->prepare(
        "SELECT m.name, m.email
         FROM participant_group_members m
         JOIN participant_groups g ON g.id = m.group_id
         WHERE g.user_id = ? AND g.id IN ($in)
         ORDER BY m.id ASC"
    );
    $stmt->execute(array_merge([(int) $user['id']], $groupIds));
    foreach ($stmt->fetchAll() as $row) {
        $email = mb_strtolower(trim((string) $row['email']));
        if ($email === '' || isset($recipients[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            continue;
        }
        $recipients[$email] = clean_text((string) $row['name'], 100);
    }
}
foreach ($direct as $email => $name) {
    if (!isset($recipients[$email])) {
        $recipients[$email] = $name;
    }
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

$opensLabel = hu_datetime_label(isset($session['opens_at']) ? $session['opens_at'] : null);
$deadlineLabel = hu_datetime_label(isset($session['expires_at']) ? $session['expires_at'] : null);
$retryCount = max(0, (int) ($session['settings']['retry_count'] ?? 0));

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
        'opensAt' => $opensLabel,
        'deadline' => $deadlineLabel,
        'retryCount' => $retryCount,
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
