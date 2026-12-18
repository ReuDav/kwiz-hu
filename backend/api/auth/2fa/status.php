<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$stmt = Database::pdo()->prepare('SELECT two_factor_enabled, totp_secret, backup_codes_json FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$row = $stmt->fetch() ?: [];

$hashes = json_decode((string) ($row['backup_codes_json'] ?? '[]'), true);
$hashes = is_array($hashes) ? array_values($hashes) : [];
$enabled = (int) ($row['two_factor_enabled'] ?? 0) === 1;
$pending = !$enabled && (string) ($row['totp_secret'] ?? '') !== '';

Response::ok([
    'two_factor_enabled' => $enabled,
    'pending_setup' => $pending,
    'backup_codes_remaining' => count($hashes),
]);
