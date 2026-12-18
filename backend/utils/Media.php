<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Médiafeltöltések kezelése.
 * - Képek: WebP-be konvertálás TinyPNG API-val (ha van kulcs), különben GD-vel.
 * - Hang és videó: az eredeti formátumában tárolódik, a saját MIME-típusával.
 * A fájlok a backend/storage/media mappában, véletlen névvel tárolódnak.
 */
final class Media
{
    private const IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
    private const AUDIO_MIMES = [
        'audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/x-m4a',
        'audio/wav', 'audio/x-wav', 'video/webm', 'video/mp4', 'video/ogg',
    ];
    private const VIDEO_MIMES = [
        'video/webm', 'video/mp4', 'video/quicktime', 'video/ogg', 'video/x-matroska',
    ];

    /** Elfogadott MIME-típusok és a hozzájuk tartozó tárolt kiterjesztés. */
    private const EXT_BY_MIME = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'audio/webm' => 'weba', 'video/webm' => 'webm',
        'audio/ogg' => 'ogg', 'video/ogg' => 'ogv',
        'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a',
        'audio/aac' => 'aac', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav',
        'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/x-matroska' => 'mkv',
    ];

    /** @return array{filename:string,url:string,type:string,mime:string,size:int} */
    public static function storeQuestionImage(array $file): array
    {
        $tmp = self::validateUpload($file, self::limit('max_image_bytes', 10 * 1024 * 1024), 'A kép');
        $mime = self::detectMime($file, $tmp);
        if (!in_array($mime, self::IMAGE_MIMES, true)) {
            throw new InvalidArgumentException('Csak JPG, PNG vagy WebP kép tölthető fel.');
        }
        $bytes = self::optimizeImageToWebp($tmp, $mime);
        $saved = self::saveBytes($bytes, 'webp');
        return [
            'filename' => $saved['filename'],
            'url' => self::publicUrl($saved['filename']),
            'type' => 'image',
            'mime' => 'image/webp',
            'size' => $saved['size'],
        ];
    }

    /** @return array{filename:string,url:string,type:string,mime:string,size:int} */
    public static function storeQuestionVideo(array $file): array
    {
        return self::storeOriginal(
            $file,
            self::limit('max_video_bytes', 30 * 1024 * 1024),
            'A videó',
            self::VIDEO_MIMES,
            'Csak WebM, MP4, MOV, OGG vagy MKV videó tölthető fel.',
            'video'
        );
    }

    /**
     * Játékos médiaválaszának mentése (rajz, hang, videó).
     *
     * @return array{filename:string,url:string,type:string,mime:string,size:int}
     */
    public static function storeAnswerUpload(string $questionType, array $file): array
    {
        if ($questionType === 'draw') {
            $tmp = self::validateUpload($file, self::limit('max_draw_bytes', 5 * 1024 * 1024), 'A rajz');
            $mime = self::detectMime($file, $tmp);
            if (!in_array($mime, self::IMAGE_MIMES, true)) {
                throw new InvalidArgumentException('A rajz csak képként tölthető fel.');
            }
            $bytes = self::optimizeImageToWebp($tmp, $mime);
            $saved = self::saveBytes($bytes, 'webp');
            return [
                'filename' => $saved['filename'],
                'url' => self::publicUrl($saved['filename']),
                'type' => 'image',
                'mime' => 'image/webp',
                'size' => $saved['size'],
            ];
        }

        if ($questionType === 'audio_response') {
            return self::storeOriginal(
                $file,
                self::limit('max_audio_bytes', 15 * 1024 * 1024),
                'A hangfelvétel',
                self::AUDIO_MIMES,
                'Csak audio fájl (WebM, OGG, MP3, M4A, WAV) tölthető fel.',
                'audio'
            );
        }

        if ($questionType === 'video_response') {
            return self::storeOriginal(
                $file,
                self::limit('max_video_bytes', 30 * 1024 * 1024),
                'A videófelvétel',
                self::VIDEO_MIMES,
                'Csak videó fájl (WebM, MP4, MOV, OGG) tölthető fel.',
                'video'
            );
        }

        throw new InvalidArgumentException('Ehhez a kérdéstípushoz nem tölthető fel média.');
    }

    public static function publicUrl(string $filename): string
    {
        $base = rtrim((string) config('app.backend_url', 'http://127.0.0.1:8000'), '/');
        return $base . '/api/media/file.php?f=' . rawurlencode($filename);
    }

    public static function storageDir(): string
    {
        return dirname(__DIR__) . '/storage/media';
    }

    public static function deleteFile(string $filename): void
    {
        if (!self::isValidStoredName($filename)) {
            return;
        }
        $path = self::storageDir() . '/' . $filename;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function isValidStoredName(string $filename): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}\.(webp|weba|webm|ogg|ogv|mp3|m4a|aac|wav|mp4|mov|mkv)$/', $filename);
    }

    /** Tárolt fájlnévhez tartozó MIME-típus. */
    public static function mimeForStoredFile(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return self::mimeForExtension($ext) ?? 'application/octet-stream';
    }

    /**
     * Eredeti hang- vagy videófájl mentése átalakítás nélkül.
     *
     * @param list<string> $allowedMimes
     * @return array{filename:string,url:string,type:string,mime:string,size:int}
     */
    private static function storeOriginal(
        array $file,
        int $maxBytes,
        string $label,
        array $allowedMimes,
        string $invalidMessage,
        string $type
    ): array {
        $tmp = self::validateUpload($file, $maxBytes, $label);
        $mime = self::detectMime($file, $tmp);
        if (!in_array($mime, $allowedMimes, true)) {
            throw new InvalidArgumentException($invalidMessage);
        }
        $extension = self::EXT_BY_MIME[$mime] ?? null;
        if ($extension === null) {
            throw new InvalidArgumentException($invalidMessage);
        }
        $dir = self::ensureStorageDir();
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $dir . '/' . $filename;
        if (!@move_uploaded_file($tmp, $target)) {
            @unlink($target);
            throw new RuntimeException('A média mentése nem sikerült.');
        }
        $size = (int) filesize($target);
        if ($size <= 0) {
            @unlink($target);
            throw new RuntimeException('A média mentése nem sikerült.');
        }
        return [
            'filename' => $filename,
            'url' => self::publicUrl($filename),
            'type' => $type,
            'mime' => $mime,
            'size' => $size,
        ];
    }

    private static function validateUpload(array $file, int $maxBytes, string $label): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $message = match ($error) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $label . ' túl nagy. Legfeljebb ' . self::formatSize($maxBytes) . ' lehet.',
                UPLOAD_ERR_NO_FILE => 'Válassz ki egy fájlt.',
                UPLOAD_ERR_PARTIAL => 'A feltöltés nem fejeződött be, próbáld újra.',
                default => 'A feltöltés nem sikerült.',
            };
            throw new InvalidArgumentException($message);
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('Érvénytelen feltöltött fájl.');
        }

        $size = filesize($tmp);
        if ($size === false || $size <= 0) {
            throw new InvalidArgumentException('A fájl üres.');
        }
        if ($size > $maxBytes) {
            throw new InvalidArgumentException($label . ' legfeljebb ' . self::formatSize($maxBytes) . ' lehet.');
        }

        return $tmp;
    }

    private static function limit(string $key, int $default): int
    {
        $value = (int) config('media.' . $key, $default);
        return $value > 0 ? $value : $default;
    }

    private static function detectMime(array $file, string $tmpPath): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = finfo_file($finfo, $tmpPath);
                finfo_close($finfo);
                if (is_string($detected)) {
                    $mime = strtolower($detected);
                }
            }
        }
        if (($mime === '' || $mime === 'application/octet-stream') && function_exists('mime_content_type')) {
            $detected = @mime_content_type($tmpPath);
            if (is_string($detected)) {
                $mime = strtolower($detected);
            }
        }
        if ($mime === '' || $mime === 'application/octet-stream') {
            $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
            $mime = self::mimeForExtension($ext) ?? '';
        }
        return $mime;
    }

    private static function mimeForExtension(string $ext): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::EXT_BY_MIME as $mime => $extension) {
                $map[$extension] ??= $mime;
            }
            $map['jpg'] = 'image/jpeg';
            $map['jpeg'] = 'image/jpeg';
            $map['oga'] = 'audio/ogg';
        }
        return $map[$ext] ?? null;
    }

    private static function formatSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return (string) round($bytes / (1024 * 1024), 1) . ' MB';
        }
        return (string) round($bytes / 1024) . ' KB';
    }

    /** Kép konvertálása WebP-be: TinyPNG API, ha van kulcs, különben GD. */
    private static function optimizeImageToWebp(string $tmpPath, string $mime): string
    {
        $key = trim((string) config('media.tiny_key', ''));
        if ($key !== '') {
            try {
                $webp = self::tinypngToWebp($tmpPath, $mime, $key);
                self::assertWebp($webp);
                return $webp;
            } catch (Throwable $e) {
                error_log('[Media] TinyPNG hiba: ' . $e->getMessage());
            }
        }

        $webp = self::gdToWebp($tmpPath);
        if ($webp !== null) {
            self::assertWebp($webp);
            return $webp;
        }

        throw new InvalidArgumentException('A kép feldolgozása nem sikerült. Próbáld újra később.');
    }

    /** Kép konvertálása WebP-be a GD könyvtárral. */
    private static function gdToWebp(string $tmpPath): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagewebp')) {
            return null;
        }
        $source = @file_get_contents($tmpPath);
        if ($source === false) {
            return null;
        }
        $image = @imagecreatefromstring($source);
        if ($image === false) {
            return null;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);
        $maxSide = 2560;
        if ($width > $maxSide || $height > $maxSide) {
            $ratio = min($maxSide / $width, $maxSide / $height);
            $newWidth = max(1, (int) round($width * $ratio));
            $newHeight = max(1, (int) round($height * $ratio));
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            if ($resized !== false) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($image);
                $image = $resized;
            }
        }

        ob_start();
        $ok = @imagewebp($image, null, 82);
        $bytes = ob_get_clean();
        imagedestroy($image);
        if (!$ok || !is_string($bytes) || $bytes === '') {
            return null;
        }
        return $bytes;
    }

    private static function tinypngToWebp(string $tmpPath, string $mime, string $key): string
    {
        $source = file_get_contents($tmpPath);
        if ($source === false) {
            throw new RuntimeException('A feltöltött kép nem olvasható.');
        }
        $auth = 'Basic ' . base64_encode('api:' . $key);
        $apiBase = rtrim((string) config('media.tinypng_api_url', 'https://api.tinify.com'), '/');

        $ch = curl_init($apiBase . '/shrink');
        if ($ch === false) {
            throw new RuntimeException('A curl nem indítható.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $source,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: ' . $auth, 'Content-Type: ' . $mime, 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('TinyPNG kapcsolódási hiba: ' . $curlError);
        }
        $json = json_decode((string) $response, true);
        if ($status < 200 || $status >= 300 || !is_array($json)) {
            $message = is_array($json) && isset($json['message']) ? (string) $json['message'] : 'HTTP ' . $status;
            throw new RuntimeException('TinyPNG feltöltés sikertelen: ' . $message);
        }
        $outputUrl = (string) ($json['output']['url'] ?? '');
        if ($outputUrl === '') {
            throw new RuntimeException('A TinyPNG nem adott vissza kimeneti URL-t.');
        }

        $ch = curl_init($outputUrl);
        if ($ch === false) {
            throw new RuntimeException('A curl nem indítható.');
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['convert' => ['type' => 'image/webp']]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: ' . $auth, 'Content-Type: application/json', 'Accept: image/webp'],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 90,
        ]);
        $webp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($webp === false) {
            throw new RuntimeException('TinyPNG konverziós kapcsolódási hiba: ' . $curlError);
        }
        if ($status < 200 || $status >= 300) {
            $json = json_decode((string) $webp, true);
            $message = is_array($json) && isset($json['message']) ? (string) $json['message'] : 'HTTP ' . $status;
            throw new RuntimeException('TinyPNG WebP konverzió sikertelen: ' . $message);
        }
        return (string) $webp;
    }

    private static function assertWebp(string $bytes): void
    {
        if (strlen($bytes) < 12 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
            throw new InvalidArgumentException('A kép konvertálása nem WebP fájlt adott.');
        }
    }

    /** @return array{filename:string,size:int} */
    private static function saveBytes(string $bytes, string $extension): array
    {
        $dir = self::ensureStorageDir();
        for ($i = 0; $i < 5; $i++) {
            $filename = bin2hex(random_bytes(16)) . '.' . $extension;
            $path = $dir . '/' . $filename;
            if (@file_put_contents($path, $bytes, LOCK_EX) !== false) {
                return ['filename' => $filename, 'size' => strlen($bytes)];
            }
        }
        throw new RuntimeException('A fájl mentése nem sikerült.');
    }

    private static function ensureStorageDir(): string
    {
        $dir = self::storageDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('A média mappa nem hozható létre.');
        }
        return $dir;
    }
}
