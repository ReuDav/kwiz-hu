<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');
$user = Auth::requireUser();
$ip = client_ip();
RateLimiter::hit('ai_generate_user', (string) $user['id'], 10, 600, 600, 'Túl sok AI generálás.');
RateLimiter::hit('ai_generate_ip', $ip, 20, 600, 600, 'Túl sok AI generálás.');

$body = Request::body();
$topic = clean_text((string) ($body['topic'] ?? ''), 500);
$text = (string) ($body['text'] ?? '');
$count = max(1, min(20, (int) ($body['count'] ?? 5)));
$language = clean_text((string) ($body['language'] ?? 'magyar'), 30);
$difficulty = clean_text((string) ($body['difficulty'] ?? 'medium'), 20);

if ($topic === '' && trim($text) === '') {
    Response::error('Adj meg egy témát vagy másolj be szöveget.', 422);
}
if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
    $difficulty = 'medium';
}

$questions = AiGenerator::generate($topic, $text, $count, $language, $difficulty);
Response::ok(['questions' => $questions]);
