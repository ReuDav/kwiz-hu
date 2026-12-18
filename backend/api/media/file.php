<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$filename = (string) ($_GET['f'] ?? '');
if (!Media::isValidStoredName($filename)) {
    http_response_code(404);
    exit;
}

$path = Media::storageDir() . '/' . $filename;
if (!is_file($path) || !is_readable($path)) {
    http_response_code(404);
    exit;
}

$mime = Media::mimeForStoredFile($filename);

$size = (int) filesize($path);
$start = 0;
$end = $size - 1;
$status = 200;

$range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', trim($range), $matches)) {
    $from = $matches[1];
    $to = $matches[2];
    if ($from === '' && $to !== '') {
        $suffix = (int) $to;
        if ($suffix > 0) {
            $start = max(0, $size - $suffix);
        }
    } else {
        $start = (int) $from;
        if ($to !== '') {
            $end = min($size - 1, (int) $to);
        }
    }
    if ($start > $end || $start < 0 || $start >= $size) {
        http_response_code(416);
        header('Content-Range: bytes */' . $size);
        exit;
    }
    $status = 206;
}

http_response_code($status);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . ($end - $start + 1));
if ($status === 206) {
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
}

$fp = fopen($path, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit;
}
fseek($fp, $start);
$remaining = $end - $start + 1;
while ($remaining > 0 && !feof($fp)) {
    $chunk = fread($fp, (int) min(65536, $remaining));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    $remaining -= strlen($chunk);
    if (function_exists('flush')) {
        flush();
    }
}
fclose($fp);
