<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/** Alapértelmezett avatar kód (a frontend rajzolja ki a figurát). */
const AVATAR_DEFAULT = 'v1-h1-t1-p1-g0-s1-n0-e0';

/** Avatar kód ellenőrzése: v1-h1-t1-p1-g0-s1-n0-e0 minta. */
function is_valid_avatar(string $code): bool
{
    return (bool) preg_match('/^v1-h[0-5]-t[1-5]-p[1-4]-g[0-3]-s[1-4]-n[0-3]-e[0-3]$/', $code);
}

/** UUID v4 generálás. */
function uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/** ISO vagy datetime-local bemenet -> UTC DATETIME (Y-m-d H:i:s), vagy null. */
function utc_from_input(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    try {
        $dt = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (Throwable) {
        return null;
    }
}

/** UTC DATETIME -> magyar időpont felirat (Europe/Budapest). */
function hu_datetime_label(?string $utc): ?string
{
    if ($utc === null || trim($utc) === '') {
        return null;
    }
    try {
        $dt = new DateTimeImmutable(trim($utc), new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone('Europe/Budapest'))->format('Y. m. d. H:i');
    } catch (Throwable) {
        return null;
    }
}

/** Aktuális UTC idő DATETIME formátumban. */
function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** Aktuális UTC idő milliszekundum pontossággal (DATETIME(3)). */
function now_utc_ms(): string
{
    $t = microtime(true);
    $sec = (int) floor($t);
    $ms = (int) floor(($t - $sec) * 1000);
    return gmdate('Y-m-d H:i:s', $sec) . sprintf('.%03d', $ms);
}

/** Epoch milliszekundum -> UTC DATETIME(3). */
function ms_to_utc(float $ms): string
{
    $sec = (int) floor($ms / 1000.0);
    $milli = (int) floor($ms - $sec * 1000.0);
    return gmdate('Y-m-d H:i:s', $sec) . sprintf('.%03d', $milli);
}

/** UTC DATETIME(3) -> milliszekundum (float, epoch). */
function utc_to_ms(string $datetime): float
{
    $datetime = trim($datetime);
    $parts = explode('.', $datetime, 2);
    $base = (float) strtotime($parts[0] . ' UTC') * 1000.0;
    $frac = 0.0;
    if (isset($parts[1]) && $parts[1] !== '') {
        $frac = (float) ('0.' . substr(preg_replace('/\D/', '', $parts[1]) ?? '', 0, 3)) * 1000.0;
    }
    return $base + $frac;
}

/** UTC DATETIME -> ISO 8601 (Z) a kliensnek. */
function iso_utc(?string $datetime): ?string
{
    if ($datetime === null || $datetime === '') {
        return null;
    }
    $ts = strtotime(substr(trim($datetime), 0, 19) . ' UTC');
    if ($ts === false) {
        return null;
    }
    $fraction = '';
    if (preg_match('/\.(\d{1,3})/', $datetime, $m)) {
        $fraction = '.' . str_pad($m[1], 3, '0');
    }
    return gmdate('Y-m-d\TH:i:s', $ts) . $fraction . 'Z';
}

/** Szöveg tisztítása (UTF-8, vezérlőkarakterek nélkül, levágva). */
function clean_text(string $value, int $maxLength = 255): string
{
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    $value = trim($value);
    if (mb_strlen($value) > $maxLength) {
        $value = mb_substr($value, 0, $maxLength);
    }
    return $value;
}

/** A kliens IP-címe a rate limithez. */
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($ip) && $ip !== '' ? $ip : 'unknown';
}

/** Egyedi 5 jegyű belépőkód generálása. */
function generate_join_code(PDO $db): string
{
    $stmt = $db->prepare('SELECT 1 FROM sessions WHERE join_code = ? LIMIT 1');
    for ($i = 0; $i < 50; $i++) {
        $code = random_join_code();
        $stmt->execute([$code]);
        if ($stmt->fetchColumn() === false) {
            return $code;
        }
    }
    throw new RuntimeException('Nem sikerült egyedi belépőkódot generálni.');
}

/** Osztály felirat a résztvevő osztályából és tagozatából (pl. "9. E", "Esti I"). */
function class_label(?string $grade, ?string $track): string
{
    $grade = trim((string) $grade);
    if ($grade === '') {
        return '';
    }
    $prefix = $grade === 'esti' ? 'Esti' : $grade . '.';
    $track = trim((string) $track);
    return $track !== '' ? $prefix . ' ' . $track : $prefix;
}

/** 5 jegyű kód; 70% eséllyel két szomszédos számjegye azonos a könnyebb beírás miatt. */
function random_join_code(): string
{
    if (random_int(1, 10) <= 7) {
        $digits = [random_int(1, 9)];
        for ($i = 1; $i < 5; $i++) {
            $digits[] = random_int(0, 9);
        }
        $pos = random_int(0, 3);
        $digits[$pos + 1] = $digits[$pos];
        return implode('', $digits);
    }
    return (string) random_int(10000, 99999);
}
