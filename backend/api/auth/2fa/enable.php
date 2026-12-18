<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$body = Request::body();
$code = trim((string) ($body['code'] ?? ''));

if ($code === '') {
    Response::error('Add meg a 6 jegyű kódot az authenticator alkalmazásból.', 422);
}

RateLimiter::check('2fa_enable', (string) $user['id'], 5, 300, 300);

$db = Database::pdo();
$stmt = $db->prepare('SELECT totp_secret, two_factor_enabled FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$row = $stmt->fetch();
if (!is_array($row) || (string) ($row['totp_secret'] ?? '') === '') {
    Response::error('Először indítsd el a 2FA beállítását.', 422);
}
if ((int) $row['two_factor_enabled'] === 1) {
    Response::error('A 2FA már be van kapcsolva.', 422);
}

if (!TotpService::verify((string) $row['totp_secret'], $code)) {
    RateLimiter::fail('2fa_enable', (string) $user['id'], 5, 300, 300);
    Response::error('A kód nem megfelelő. Ellenőrizd az órát és a kulcsot, majd próbáld újra.', 422);
}

RateLimiter::clear('2fa_enable', (string) $user['id']);

$backupCodes = TotpService::generateBackupCodes(8);
$hashes = TotpService::hashBackupCodes($backupCodes);

$db->prepare('UPDATE users SET two_factor_enabled = 1, backup_codes_json = ? WHERE id = ?')
    ->execute([json_encode($hashes), $user['id']]);

Response::ok([
    'two_factor_enabled' => true,
    'backup_codes' => $backupCodes,
]);
