<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');
Auth::requireUser();

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    Response::error('Válassz ki egy fájlt a feltöltéshez.', 422);
}

$file = $_FILES['file'];
$errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($errorCode !== UPLOAD_ERR_OK) {
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'A fájl túl nagy (szerver korlát).',
        UPLOAD_ERR_FORM_SIZE => 'A fájl túl nagy.',
        UPLOAD_ERR_PARTIAL => 'A fájl feltöltése megszakadt.',
        UPLOAD_ERR_NO_FILE => 'Nem érkezett fájl.',
    ];
    Response::error($messages[$errorCode] ?? 'A fájl feltöltése nem sikerült.', 422);
}

$tmpPath = (string) ($file['tmp_name'] ?? '');
$originalName = (string) ($file['name'] ?? '');
$size = (int) ($file['size'] ?? 0);

if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    Response::error('A feltöltött fájl nem található.', 422);
}
if ($size <= 0 || $size > 5 * 1024 * 1024) {
    Response::error('A fájl mérete legfeljebb 5 MB lehet.', 422);
}

$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if (!in_array($ext, ['txt', 'xlsx', 'docx'], true)) {
    Response::error('Csak .txt, .xlsx vagy .docx fájl importálható.', 422);
}

$result = QuizImportService::parseFile($tmpPath, $ext);

if ($result['questions'] === []) {
    $first = $result['errors'][0] ?? 'A fájlban nem található felismerhető kérdés. Használd a mintasablont.';
    Response::error($first, 422);
}

Response::ok([
    'questions' => $result['questions'],
    'count' => count($result['questions']),
    'errors' => $result['errors'],
    'filename' => $originalName,
]);
