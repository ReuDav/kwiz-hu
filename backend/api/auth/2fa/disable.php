<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$body = Request::body();
$password = (string) ($body['password'] ?? '');

if ($password === '') {
    Response::error('Add meg a jelszavadat a 2FA kikapcsolásához.', 422);
}

RateLimiter::check('2fa_disable', (string) $user['id'], 5, 900, 900);

$db = Database::pdo();
$stmt = $db->prepare('SELECT password_hash, two_factor_enabled FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$row = $stmt->fetch();
if (!is_array($row) || !Auth::verifyPassword($password, (string) $row['password_hash'])) {
    RateLimiter::fail('2fa_disable', (string) $user['id'], 5, 900, 900);
    Response::error('Hibás jelszó.', 401);
}
if ((int) $row['two_factor_enabled'] !== 1) {
    Response::error('A 2FA nincs bekapcsolva.', 422);
}

RateLimiter::clear('2fa_disable', (string) $user['id']);

$db->prepare('UPDATE users SET two_factor_enabled = 0, totp_secret = NULL, backup_codes_json = NULL WHERE id = ?')
    ->execute([$user['id']]);

Response::ok(['two_factor_enabled' => false]);
