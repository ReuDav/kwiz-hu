<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Egyszerű szerveroldali cache statikus olvasáshoz.
 *
 * APCu-t használ, ha elérhető; különben fájl-cache a rendszer temp mappájában.
 * Csak rövid élettartamú, olvasott adatokhoz való (kérdések, beállítások, listák).
 * Élő játékállapot NEM cache-elhető ezzel.
 */
final class Cache
{
    private const PREFIX = 'kwiz:';
    private static ?string $dir = null;
    private static ?bool $useApcu = null;

    /** Igaz, ha az APCu kiterjesztés használható ebben a folyamatban. */
    private static function apcuAvailable(): bool
    {
        if (self::$useApcu === null) {
            self::$useApcu = function_exists('apcu_fetch')
                && function_exists('apcu_enabled')
                && apcu_enabled();
        }
        return self::$useApcu;
    }

    /** Cache mappa (fájl módban), vagy null, ha nem írható. */
    private static function dir(): ?string
    {
        if (self::$dir !== null) {
            return self::$dir === '' ? null : self::$dir;
        }
        $dir = rtrim(sys_get_temp_dir(), '/\\') . '/kwiz-api-cache-' . substr(sha1(__DIR__), 0, 10);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        self::$dir = (is_dir($dir) && is_writable($dir)) ? $dir : '';
        return self::$dir === '' ? null : self::$dir;
    }

    /**
     * @return array{0:bool, 1:mixed} [találat, érték]
     */
    private static function fetch(string $key): array
    {
        if (self::apcuAvailable()) {
            $ok = false;
            $item = @apcu_fetch(self::PREFIX . $key, $ok);
            if (!$ok || !is_array($item) || !array_key_exists('e', $item)) {
                return [false, null];
            }
            if ((int) $item['e'] < time()) {
                @apcu_delete(self::PREFIX . $key);
                return [false, null];
            }
            return [true, $item['v'] ?? null];
        }

        $dir = self::dir();
        if ($dir === null) {
            return [false, null];
        }
        $path = $dir . '/' . sha1($key) . '.cache';
        $raw = @file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            return [false, null];
        }
        $item = @unserialize($raw, ['allowed_classes' => false]);
        if (!is_array($item) || !array_key_exists('e', $item)) {
            @unlink($path);
            return [false, null];
        }
        if ((int) $item['e'] < time()) {
            @unlink($path);
            return [false, null];
        }
        return [true, $item['v'] ?? null];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        [$found, $value] = self::fetch($key);
        return $found ? $value : $default;
    }

    public static function set(string $key, mixed $value, int $ttl = 60): void
    {
        if ($ttl <= 0) {
            return;
        }
        if (self::apcuAvailable()) {
            @apcu_store(self::PREFIX . $key, ['e' => time() + $ttl, 'v' => $value], $ttl);
            return;
        }

        $dir = self::dir();
        if ($dir === null) {
            return;
        }
        $path = $dir . '/' . sha1($key) . '.cache';
        $payload = serialize(['e' => time() + $ttl, 'v' => $value]);
        $tmp = @tempnam($dir, 'tmp');
        if ($tmp === false) {
            return;
        }
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            @unlink($tmp);
            return;
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return;
        }
        // Ritkán takarítjuk a lejárt fájlokat.
        if (random_int(1, 200) === 1) {
            foreach ((array) @glob($dir . '/*.cache') as $file) {
                if (@filemtime($file) < time() - 172800) {
                    @unlink($file);
                }
            }
        }
    }

    public static function delete(string $key): void
    {
        if (self::apcuAvailable()) {
            @apcu_delete(self::PREFIX . $key);
            return;
        }
        $dir = self::dir();
        if ($dir !== null) {
            @unlink($dir . '/' . sha1($key) . '.cache');
        }
    }

    /**
     * Érték lekérése vagy előállítása és eltárolása.
     */
    public static function remember(string $key, int $ttl, callable $factory): mixed
    {
        [$found, $value] = self::fetch($key);
        if ($found) {
            return $value;
        }
        $value = $factory();
        self::set($key, $value, $ttl);
        return $value;
    }

    /** Minden cache bejegyzés törlése (teszthez, karbantartáshoz). */
    public static function flush(): void
    {
        if (self::apcuAvailable()) {
            if (function_exists('apcu_delete')) {
                $iter = new APCUIterator('/^' . preg_quote(self::PREFIX, '/') . '/');
                @apcu_delete($iter);
            }
            return;
        }
        $dir = self::dir();
        if ($dir === null) {
            return;
        }
        foreach ((array) @glob($dir . '/*') as $file) {
            @unlink($file);
        }
    }
}
