<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$db = Database::pdo();

$stmt = $db->prepare('SELECT two_factor_enabled FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$row = $stmt->fetch();
if (is_array($row) && (int) $row['two_factor_enabled'] === 1) {
    Response::error('A 2FA már be van kapcsolva. Előbb kapcsold ki.', 422);
}

$secret = TotpService::generateSecret();
$db->prepare('UPDATE users SET totp_secret = ?, two_factor_enabled = 0, backup_codes_json = NULL WHERE id = ?')
    ->execute([$secret, $user['id']]);

Response::ok([
    'secret' => $secret,
    'otpauth_uri' => TotpService::provisioningUri('Kvízpad', (string) $user['email'], $secret),
]);
