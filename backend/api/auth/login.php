<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$body = Request::body();
$email = mb_strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');

if ($email === '' || $password === '') {
    Response::error('Add meg az e-mail címet és a jelszót.', 422);
}

$ip = client_ip();
RateLimiter::check('login_email', $email, 5, 900, 900);
RateLimiter::check('login_ip', $ip, 20, 900, 900);

$stmt = Database::pdo()->prepare('SELECT id, email, name, password_hash, two_factor_enabled, totp_secret FROM users WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$user = $stmt->fetch();

if (!is_array($user) || !Auth::verifyPassword($password, (string) $user['password_hash'])) {
    RateLimiter::fail('login_email', $email, 5, 900, 900);
    RateLimiter::fail('login_ip', $ip, 20, 900, 900);
    Response::error('Hibás e-mail cím vagy jelszó.', 401);
}

RateLimiter::clear('login_email', $email);

if ((int) $user['two_factor_enabled'] === 1) {
    if ((string) ($user['totp_secret'] ?? '') === '') {
        Response::error('A 2FA be van kapcsolva, de a kulcs hiányzik. Vedd fel a kapcsolatot az adminnal.', 500);
    }
    Response::ok([
        'requires_2fa' => true,
        'temp_2fa_token' => Auth::issueTempToken((int) $user['id']),
    ]);
}

Response::ok([
    'requires_2fa' => false,
    'token' => Auth::issueToken((int) $user['id']),
    'user' => [
        'id' => (int) $user['id'],
        'email' => (string) $user['email'],
        'name' => (string) $user['name'],
        'two_factor_enabled' => false,
    ],
]);
