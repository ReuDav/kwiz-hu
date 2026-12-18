<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Függőségmentes TOTP (RFC 6238) szolgáltatás 2FA-hoz.
 * Base32 kulcs, SHA-1 HMAC, 6 jegyű kód, 30 másodperces időablak.
 */
final class TotpService
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;
    private const DIGITS = 6;

    /** Véletlen titkos kulcs generálása Base32 formában (160 bit). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    private static function base32Encode(string $data): string
    {
        $bits = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $out .= self::ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    private static function base32Decode(string $encoded): string
    {
        $encoded = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $encoded) ?? '');
        if ($encoded === '') {
            return '';
        }
        $bits = '';
        $len = strlen($encoded);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::ALPHABET, $encoded[$i]);
            if ($pos === false) {
                return '';
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    /** 6 jegyű TOTP kód adott időablakra. */
    public static function code(string $secret, ?int $timeSlice = null): string
    {
        $key = self::base32Decode($secret);
        if ($key === '') {
            return '';
        }
        $slice = $timeSlice ?? (int) floor(time() / self::PERIOD);
        $counter = pack('N*', 0) . pack('N*', $slice);
        $hash = hash_hmac('sha1', $counter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);
        return str_pad((string) ($binary % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /** Kód ellenőrzése ±1 időablak toleranciával. */
    public static function verify(string $secret, string $code, int $window = 1): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== self::DIGITS || $secret === '') {
            return false;
        }
        $slice = (int) floor(time() / self::PERIOD);
        for ($i = -$window; $i <= $window; $i++) {
            $expected = self::code($secret, $slice + $i);
            if ($expected !== '' && hash_equals($expected, $code)) {
                return true;
            }
        }
        return false;
    }

    /** otpauth:// URI QR-kód generáláshoz. */
    public static function provisioningUri(string $issuer, string $account, string $secret): string
    {
        $label = rawurlencode($issuer . ':' . $account);
        return 'otpauth://totp/' . $label . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer);
    }

    /**
     * Biztonsági tartalék kódok generálása (plain szöveg, egyszer mutatva).
     *
     * @return list<string>
     */
    public static function generateBackupCodes(int $count = 8): array
    {
        $codes = [];
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($i = 0; $i < $count; $i++) {
            $code = '';
            for ($j = 0; $j < 8; $j++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $codes[] = substr($code, 0, 4) . '-' . substr($code, 4, 4);
        }
        return $codes;
    }

    /**
     * Tartalék kódok tárolása hash-elve (JSON).
     *
     * @param list<string> $codes
     * @return list<string>
     */
    public static function hashBackupCodes(array $codes): array
    {
        return array_map(static fn (string $c): string => password_hash(self::normalizeBackupCode($c), PASSWORD_BCRYPT), $codes);
    }

    /**
     * Tartalék kód ellenőrzése és elfogyasztása a hash listából.
     *
     * @param list<string> $hashes
     * @return array{ok:bool, remaining:list<string>}
     */
    public static function consumeBackupCode(array $hashes, string $code): array
    {
        $normalized = self::normalizeBackupCode($code);
        foreach ($hashes as $i => $hash) {
            if (is_string($hash) && password_verify($normalized, $hash)) {
                array_splice($hashes, $i, 1);
                return ['ok' => true, 'remaining' => array_values($hashes)];
            }
        }
        return ['ok' => false, 'remaining' => array_values($hashes)];
    }

    public static function normalizeBackupCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }
}
