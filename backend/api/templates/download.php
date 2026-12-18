<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');
Auth::requireUser();

$format = strtolower(trim((string) Request::query('format', 'txt')));
if (!in_array($format, ['txt', 'xlsx', 'docx'], true)) {
    Response::error('Érvénytelen formátum. Használható: txt, xlsx, docx.', 422);
}

$content = match ($format) {
    'txt' => TemplateGeneratorService::txt(),
    'xlsx' => TemplateGeneratorService::xlsx(),
    'docx' => TemplateGeneratorService::docx(),
};

header('Content-Type: ' . TemplateGeneratorService::MIME_TYPES[$format]);
header('Content-Disposition: attachment; filename="' . TemplateGeneratorService::FILENAMES[$format] . '"');
header('Content-Length: ' . strlen($content));
header('Cache-Control: no-store');
echo $content;
exit;
