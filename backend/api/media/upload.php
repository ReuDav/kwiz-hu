<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$user = Auth::requireUser();
$ip = client_ip();
RateLimiter::hit('media_upload_user', (string) $user['id'], 20, 600, 600, 'Túl sok médiafeltöltés.');
RateLimiter::hit('media_upload_day', (string) $user['id'], 100, 86400, 86400, 'Túl sok médiafeltöltés ma.');
RateLimiter::hit('media_upload_ip', $ip, 60, 600, 600, 'Túl sok médiafeltöltés.');

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    Response::error('Válassz ki egy fájlt a feltöltéshez.', 422);
}

$body = Request::body();
$kind = strtolower(trim((string) ($body['kind'] ?? 'image')));
if (!in_array($kind, ['image', 'video'], true)) {
    $kind = 'image';
}

try {
    $result = $kind === 'video'
        ? Media::storeQuestionVideo($_FILES['file'])
        : Media::storeQuestionImage($_FILES['file']);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 422);
} catch (Throwable $e) {
    error_log('[Media upload] ' . $e->getMessage());
    Response::error('A feltöltés nem sikerült. Próbáld újra később.', 500);
}

Response::ok($result, 201);
