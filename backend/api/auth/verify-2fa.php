<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$body = Request::body();
$tempToken = (string) ($body['temp_2fa_token'] ?? '');
$code = trim((string) ($body['code'] ?? ''));

if ($tempToken === '' || $code === '') {
    Response::error('Add meg a 6 jegyű kódot.', 422);
}

$userId = Auth::decodeTempToken($tempToken);
if ($userId === null) {
    Response::error('A bejelentkezési munkamenet lejárt. Jelentkezz be újra.', 401);
}

$ip = client_ip();
RateLimiter::check('2fa_user', (string) $userId, 5, 300, 300);
RateLimiter::check('2fa_ip', $ip, 20, 900, 900);

$db = Database::pdo();
$stmt = $db->prepare('SELECT id, email, name, two_factor_enabled, totp_secret, backup_codes_json FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$userId]);
$user = $stmt->fetch();
if (!is_array($user) || (int) $user['two_factor_enabled'] !== 1 || (string) ($user['totp_secret'] ?? '') === '') {
    Response::error('A 2FA nincs bekapcsolva ehhez a fiókhoz.', 422);
}

$secret = (string) $user['totp_secret'];
$ok = TotpService::verify($secret, $code);

if (!$ok) {
    // Tartalék kód próbája
    $hashes = json_decode((string) ($user['backup_codes_json'] ?? '[]'), true);
    $hashes = is_array($hashes) ? array_values($hashes) : [];
    $result = TotpService::consumeBackupCode($hashes, $code);
    if ($result['ok']) {
        $upd = $db->prepare('UPDATE users SET backup_codes_json = ? WHERE id = ?');
        $upd->execute([json_encode($result['remaining']), $userId]);
        $ok = true;
    }
}

if (!$ok) {
    RateLimiter::fail('2fa_user', (string) $userId, 5, 300, 300);
    RateLimiter::fail('2fa_ip', $ip, 20, 900, 900);
    Response::error('Hibás vagy lejárt kód. Próbáld újra.', 401);
}

RateLimiter::clear('2fa_user', (string) $userId);

Response::ok([
    'requires_2fa' => false,
    'token' => Auth::issueToken($userId),
    'user' => [
        'id' => (int) $user['id'],
        'email' => (string) $user['email'],
        'name' => (string) $user['name'],
        'two_factor_enabled' => true,
    ],
]);
