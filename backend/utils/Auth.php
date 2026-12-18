<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Hoszt hitelesítés: natív HS256 JWT (hash_hmac), külső library nélkül.
 * Jelszó: password_hash / password_verify (bcrypt).
 */
final class Auth
{
    private static function b64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64UrlDecode(string $data): string|false
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    private static function encodeToken(int $userId, string $purpose, int $ttl): string
    {
        $now = time();
        $header = self::b64UrlEncode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $payload = self::b64UrlEncode((string) json_encode([
            'sub' => $userId,
            'purpose' => $purpose,
            'iat' => $now,
            'exp' => $now + $ttl,
        ]));
        $signature = self::b64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, (string) config('jwt.secret'), true));

        return $header . '.' . $payload . '.' . $signature;
    }

    public static function issueToken(int $userId): string
    {
        return self::encodeToken($userId, 'auth', (int) config('jwt.ttl', 604800));
    }

    /**
     * Ideiglenes token a 2FA második lépéséhez (5 perc érvényesség).
     */
    public static function issueTempToken(int $userId): string
    {
        return self::encodeToken($userId, '2fa', 300);
    }

    /**
     * Ideiglenes 2FA token ellenőrzése, visszaadja a felhasználó azonosítóját.
     */
    public static function decodeTempToken(string $token): ?int
    {
        $payload = self::decodeToken($token, true);
        if ($payload === null || ($payload['purpose'] ?? '') !== '2fa') {
            return null;
        }
        return $payload['sub'];
    }

    /**
     * @return array{sub:int, iat:int, exp:int}|null
     */
    public static function decodeToken(string $token, bool $allowNonAuth = false): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        [$header, $payload, $signature] = $parts;

        $expected = self::b64UrlEncode(hash_hmac('sha256', $header . '.' . $payload, (string) config('jwt.secret'), true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $decodedHeader = json_decode((string) self::b64UrlDecode($header), true);
        if (!is_array($decodedHeader) || ($decodedHeader['alg'] ?? '') !== 'HS256') {
            return null;
        }

        $decodedPayload = json_decode((string) self::b64UrlDecode($payload), true);
        if (!is_array($decodedPayload) || !isset($decodedPayload['sub'], $decodedPayload['exp'])) {
            return null;
        }
        if ((int) $decodedPayload['exp'] < time()) {
            return null;
        }
        $purpose = (string) ($decodedPayload['purpose'] ?? 'auth');
        if (!$allowNonAuth && $purpose !== 'auth') {
            return null;
        }

        $out = [
            'sub' => (int) $decodedPayload['sub'],
            'iat' => (int) ($decodedPayload['iat'] ?? 0),
            'exp' => (int) $decodedPayload['exp'],
        ];
        if ($allowNonAuth) {
            $out['purpose'] = $purpose;
        }
        return $out;
    }

    private static function bearerToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $name => $value) {
                    if (strtolower((string) $name) === 'authorization') {
                        $header = (string) $value;
                        break;
                    }
                }
            }
        }
        if ($header !== '' && preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) {
            return trim($m[1]);
        }
        // Letöltésekhez (pl. CSV export) a query stringben is elfogadható.
        $queryToken = $_GET['token'] ?? null;
        return is_string($queryToken) && $queryToken !== '' ? $queryToken : null;
    }

    /**
     * @return array{id:int, email:string, name:string}|null
     */
    public static function currentUser(): ?array
    {
        $token = self::bearerToken();
        if ($token === null) {
            return null;
        }
        $payload = self::decodeToken($token);
        if ($payload === null) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT id, email, name, two_factor_enabled, password_changed_at FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$payload['sub']]);
        $user = $stmt->fetch();
        if (!is_array($user)) {
            return null;
        }
        // Jelszócsere után a korábban kiadott tokenek érvénytelenek
        if ($user['password_changed_at'] !== null) {
            $changedAt = strtotime((string) $user['password_changed_at'] . ' UTC');
            if ($changedAt !== false && $payload['iat'] < $changedAt) {
                return null;
            }
        }

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'name' => (string) $user['name'],
            'two_factor_enabled' => (int) $user['two_factor_enabled'] === 1,
        ];
    }

    /**
     * @return array{id:int, email:string, name:string}
     */
    public static function requireUser(): array
    {
        $user = self::currentUser();
        if ($user === null) {
            Response::error('Bejelentkezés szükséges.', 401);
        }
        return $user;
    }
}
