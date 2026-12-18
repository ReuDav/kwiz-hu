<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$body = Request::body();
$token = trim((string) ($body['token'] ?? ''));
$password = (string) ($body['password'] ?? '');

if ($token === '') {
    Response::error('Hiányzó visszaállító token.', 422);
}
if (mb_strlen($password) < 8) {
    Response::error('A jelszó legalább 8 karakter legyen.', 422);
}

$ip = client_ip();
RateLimiter::check('reset_ip', $ip, 10, 900, 900);

$db = Database::pdo();
$tokenHash = hash('sha256', $token);
$now = now_utc();

$stmt = $db->prepare(
    'SELECT pr.id, pr.user_id, u.email
     FROM password_resets pr
     JOIN users u ON u.id = pr.user_id
     WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > ?
     LIMIT 1'
);
$stmt->execute([$tokenHash, $now]);
$reset = $stmt->fetch();

if (!is_array($reset)) {
    RateLimiter::fail('reset_ip', $ip, 10, 900, 900);
    Response::error('A visszaállító link érvénytelen vagy lejárt. Kérj újat!', 422);
}

$userId = (int) $reset['user_id'];

$db->beginTransaction();
try {
    $db->prepare('UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?')
        ->execute([Auth::hashPassword($password), $now, $userId]);
    $db->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')
        ->execute([$now, (int) $reset['id']]);
    // A többi token is érvénytelen legyen
    $db->prepare('DELETE FROM password_resets WHERE user_id = ? AND id <> ?')
        ->execute([$userId, (int) $reset['id']]);
    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

// Ha a fiók be volt zárva sikertelen belépések miatt, oldjuk fel
RateLimiter::clear('login_email', (string) $reset['email']);

Response::ok([
    'message' => 'A jelszavad megváltozott. Most már bejelentkezhetsz az új jelszóval.',
]);
