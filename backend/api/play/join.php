<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$joinCode = preg_replace('/\D/', '', (string) ($body['join_code'] ?? '')) ?? '';
$nickname = clean_text((string) ($body['nickname'] ?? ''), 40);
$avatar = strtolower(trim((string) ($body['avatar'] ?? 'fox')));
$deviceId = substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($body['device_id'] ?? '')) ?? '', 0, 64);

if (strlen($joinCode) !== 5) {
    Response::error('Adj meg egy 5 jegyű belépőkódot.', 422);
}
if (mb_strlen($nickname) < 2 || mb_strlen($nickname) > 20) {
    Response::error('A becenév 2 és 20 karakter között legyen.', 422);
}
if (!Profanity::isNameAllowed($nickname)) {
    Response::error('Ez a becenév nem használható. Válassz másikat!', 422);
}
if (!in_array($avatar, AVATARS, true)) {
    $avatar = 'fox';
}

$ip = client_ip();
RateLimiter::check('join_ip', $ip, 20, 300, 300);

$stmt = $db->prepare(
    'SELECT s.*, q.title AS quiz_title
     FROM sessions s JOIN quizzes q ON q.id = s.quiz_id
     WHERE s.join_code = ? LIMIT 1'
);
$stmt->execute([$joinCode]);
$session = $stmt->fetch();
if (!is_array($session)) {
    RateLimiter::fail('join_ip', $ip, 20, 300, 300);
    Response::error('Érvénytelen belépőkód. Ellenőrizd a kódot!', 404);
}

$sessionId = (int) $session['id'];

// Lejárt kiadott munkamenet lezárása
if ($session['status'] === 'active' && $session['expires_at'] !== null) {
    $expiresTs = strtotime((string) $session['expires_at'] . ' UTC');
    if ($expiresTs !== false && $expiresTs < time()) {
        $db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL WHERE id = ? AND status = 'active'")->execute([$sessionId]);
        $session['status'] = 'finished';
    }
}

if ($session['status'] === 'finished') {
    Response::error('Ez a játék már véget ért.', 403);
}

// A hoszt által kitiltott játékos nem léphet vissza ugyanazzal a névvel vagy tokennel
$token = trim((string) ($body['participant_token'] ?? ''));
if ($token !== '') {
    $banTok = $db->prepare('SELECT id FROM participants WHERE session_id = ? AND participant_token = ? AND is_kicked = 1 LIMIT 1');
    $banTok->execute([$sessionId, $token]);
    if ($banTok->fetchColumn() !== false) {
        Response::error('A hoszt kitiltott ebből a játékból.', 403);
    }
}
$banName = $db->prepare('SELECT id FROM participants WHERE session_id = ? AND is_kicked = 1 AND LOWER(nickname) = LOWER(?) LIMIT 1');
$banName->execute([$sessionId, $nickname]);
if ($banName->fetchColumn() !== false) {
    RateLimiter::fail('join_ip', $ip, 20, 300, 300);
    Response::error('Ezt a becenevet a hoszt kitiltotta ebből a játékból. Válassz másikat!', 403);
}
if ($deviceId !== '') {
    $banDevice = $db->prepare("SELECT id FROM participants WHERE session_id = ? AND device_banned = 1 AND device_id = ? AND device_id <> '' LIMIT 1");
    $banDevice->execute([$sessionId, $deviceId]);
    if ($banDevice->fetchColumn() !== false) {
        RateLimiter::fail('join_ip', $ip, 20, 300, 300);
        Response::error('Erről az eszközről kitiltottak ebből a játékból.', 403);
    }
}

// Ugyanaz a becenév nem lehet kétszer ugyanabban a játékban.
// Kivétel: ugyanaz az eszköz ugyanazzal a névvel visszatér (pl. feloldott kitiltás után).
$dup = $db->prepare('SELECT id, device_id FROM participants WHERE session_id = ? AND is_kicked = 0 AND LOWER(nickname) = LOWER(?) LIMIT 1');
$dup->execute([$sessionId, $nickname]);
$dupRow = $dup->fetch();
if (is_array($dupRow)) {
    $dupDevice = trim((string) ($dupRow['device_id'] ?? ''));
    if ($deviceId !== '' && $dupDevice !== '' && hash_equals($dupDevice, $deviceId)) {
        $now = now_utc();
        $token = uuid_v4();
        $db->prepare('UPDATE participants SET participant_token = ?, avatar = ?, last_seen_at = ? WHERE id = ?')
            ->execute([$token, $avatar, $now, (int) $dupRow['id']]);
        Response::ok([
            'participant_token' => $token,
            'participant_id' => (int) $dupRow['id'],
            'session' => [
                'id' => $sessionId,
                'join_code' => (string) $session['join_code'],
                'status' => (string) $session['status'],
                'mode' => (string) $session['mode'],
                'pace_type' => (string) $session['pace_type'],
                'quiz_id' => (int) $session['quiz_id'],
                'quiz_title' => (string) $session['quiz_title'],
            ],
        ], 200);
    }
    RateLimiter::fail('join_ip', $ip, 20, 300, 300);
    Response::error('Ez a becenév már foglalt ebben a játékban. Válassz másikat!', 409);
}

$now = now_utc();
$token = uuid_v4();

$stmt = $db->prepare(
    'INSERT INTO participants (session_id, participant_token, nickname, avatar, score, streak, current_question_index, powerups_json, is_kicked, device_id, last_seen_at, created_at)
     VALUES (?, ?, ?, ?, 0, 0, 0, ?, 0, ?, ?, ?)'
);
$stmt->execute([$sessionId, $token, $nickname, $avatar, json_encode([]), $deviceId !== '' ? $deviceId : null, $now, $now]);
$participantId = (int) $db->lastInsertId();

Response::ok([
    'participant_token' => $token,
    'participant_id' => $participantId,
    'session' => [
        'id' => $sessionId,
        'join_code' => (string) $session['join_code'],
        'status' => (string) $session['status'],
        'mode' => (string) $session['mode'],
        'pace_type' => (string) $session['pace_type'],
        'quiz_id' => (int) $session['quiz_id'],
        'quiz_title' => (string) $session['quiz_title'],
    ],
], 201);
