<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$code = preg_replace('/\D/', '', (string) Request::query('code', '')) ?? '';
if (strlen($code) !== 5) {
    Response::error('Adj meg egy 5 jegyű belépőkódot.', 422);
}

RateLimiter::hit('session_info_ip', client_ip(), 120, 300, 300, 'Túl sok lekérdezés.');

$db = Database::pdo();
$stmt = $db->prepare(
    'SELECT s.*, q.title AS quiz_title
     FROM sessions s JOIN quizzes q ON q.id = s.quiz_id
     WHERE s.join_code = ? LIMIT 1'
);
$stmt->execute([$code]);
$session = $stmt->fetch();
if (!is_array($session)) {
    Response::error('Érvénytelen belépőkód. Ellenőrizd a kódot!', 404);
}

$status = (string) $session['status'];
if ($status === 'active' && $session['expires_at'] !== null) {
    $expiresTs = strtotime((string) $session['expires_at'] . ' UTC');
    if ($expiresTs !== false && $expiresTs < time()) {
        $db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL WHERE id = ? AND status = 'active'")
            ->execute([(int) $session['id']]);
        $status = 'finished';
    }
}

$settings = json_decode((string) ($session['settings_json'] ?? '{}'), true);
$settings = is_array($settings) ? $settings : [];

Response::ok([
    'join_code' => (string) $session['join_code'],
    'quiz_title' => (string) $session['quiz_title'],
    'mode' => (string) $session['mode'],
    'status' => $status,
    'own_class' => (bool) ($settings['own_class'] ?? false),
    'opens_at' => isset($session['opens_at']) && $session['opens_at'] !== null ? iso_utc((string) $session['opens_at']) : null,
    'expires_at' => isset($session['expires_at']) && $session['expires_at'] !== null ? iso_utc((string) $session['expires_at']) : null,
    'retry_count' => max(0, (int) ($settings['retry_count'] ?? 0)),
]);
