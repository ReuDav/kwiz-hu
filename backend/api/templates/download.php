<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');
Auth::requireUser();

$format = strtolower(trim((string) Request::query('format', 'txt')));
if (!in_array($format, ['txt', 'xlsx', 'docx'], true)) {
    Response::error('Érvénytelen formátum. Használható: txt, xlsx, docx.', 422);
}

$content = Cache::get('template:' . $format);
if (!is_string($content)) {
    $content = match ($format) {
        'txt' => TemplateGeneratorService::txt(),
        'xlsx' => TemplateGeneratorService::xlsx(),
        'docx' => TemplateGeneratorService::docx(),
    };
    Cache::set('template:' . $format, $content, 86400);
}

$etag = '"' . sha1($content) . '"';
header('ETag: ' . $etag);
header('Cache-Control: private, max-age=3600');
if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . TemplateGeneratorService::MIME_TYPES[$format]);
header('Content-Disposition: attachment; filename="' . TemplateGeneratorService::FILENAMES[$format] . '"');
header('Content-Length: ' . strlen($content));
echo $content;
exit;
