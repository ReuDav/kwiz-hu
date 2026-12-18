<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Belépési korlát (rate limit) adatbázis-alapú számlálóval.
 * Minden sikertelen próbálkozás számít; a blokk lejárta után új ablak indul.
 */
final class RateLimiter
{
    /**
     * Ha az adott művelet + azonosító még blokkolva van, 429-es hibát ad.
     * A kérés elején kell hívni.
     */
    public static function check(string $action, string $identifier, int $maxAttempts, int $windowSeconds, int $blockSeconds, string $message = ''): void
    {
        $db = Database::pdo();
        $stmt = $db->prepare('SELECT blocked_until FROM rate_limits WHERE action = ? AND identifier = ? LIMIT 1');
        $stmt->execute([$action, $identifier]);
        $row = $stmt->fetch();
        if (!is_array($row) || $row['blocked_until'] === null) {
            return;
        }
        $until = strtotime((string) $row['blocked_until'] . ' UTC');
        if ($until !== false && $until > time()) {
            self::deny($until - time(), $message);
        }
    }

    /**
     * Minden kérés számít (sikeres és sikertelen is). Ha az ablakban eléri a
     * maximumot, a következő kérést 429-cel elutasítja a blokk végéig.
     */
    public static function hit(string $action, string $identifier, int $maxAttempts, int $windowSeconds, int $blockSeconds, string $message = ''): void
    {
        self::check($action, $identifier, $maxAttempts, $windowSeconds, $blockSeconds, $message);
        self::fail($action, $identifier, $maxAttempts, $windowSeconds, $blockSeconds);
    }

    /**
     * Sikertelen próbálkozás rögzítése. Ha eléri a maximumot, blokkol.
     */
    public static function fail(string $action, string $identifier, int $maxAttempts, int $windowSeconds, int $blockSeconds): void
    {
        $db = Database::pdo();
        $now = time();
        $nowStr = gmdate('Y-m-d H:i:s', $now);

        $db->beginTransaction();
        try {
            $stmt = $db->prepare('SELECT id, attempts, window_started_at, blocked_until FROM rate_limits WHERE action = ? AND identifier = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$action, $identifier]);
            $row = $stmt->fetch();

            if (!is_array($row)) {
                $ins = $db->prepare('INSERT INTO rate_limits (action, identifier, attempts, window_started_at, blocked_until, updated_at) VALUES (?, ?, 1, ?, NULL, ?)');
                $ins->execute([$action, $identifier, $nowStr, $nowStr]);
                if ($maxAttempts <= 1) {
                    $db->prepare('UPDATE rate_limits SET blocked_until = ?, attempts = 0 WHERE action = ? AND identifier = ?')
                        ->execute([gmdate('Y-m-d H:i:s', $now + $blockSeconds), $action, $identifier]);
                }
            } else {
                $blockedUntil = $row['blocked_until'] !== null ? strtotime((string) $row['blocked_until'] . ' UTC') : false;
                if ($blockedUntil !== false && $blockedUntil > $now) {
                    // már blokkolva van, nincs teendő
                } else {
                    $windowStart = strtotime((string) $row['window_started_at'] . ' UTC');
                    $windowExpired = $windowStart === false || ($now - $windowStart) >= $windowSeconds;
                    if ($windowExpired) {
                        $db->prepare('UPDATE rate_limits SET attempts = 1, window_started_at = ?, blocked_until = NULL, updated_at = ? WHERE id = ?')
                            ->execute([$nowStr, $nowStr, (int) $row['id']]);
                        if ($maxAttempts <= 1) {
                            $db->prepare('UPDATE rate_limits SET blocked_until = ?, attempts = 0 WHERE id = ?')
                                ->execute([gmdate('Y-m-d H:i:s', $now + $blockSeconds), (int) $row['id']]);
                        }
                    } else {
                        $attempts = (int) $row['attempts'] + 1;
                        if ($attempts >= $maxAttempts) {
                            $db->prepare('UPDATE rate_limits SET attempts = 0, window_started_at = ?, blocked_until = ?, updated_at = ? WHERE id = ?')
                                ->execute([$nowStr, gmdate('Y-m-d H:i:s', $now + $blockSeconds), $nowStr, (int) $row['id']]);
                        } else {
                            $db->prepare('UPDATE rate_limits SET attempts = ?, updated_at = ? WHERE id = ?')
                                ->execute([$attempts, $nowStr, (int) $row['id']]);
                        }
                    }
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Sikeres művelet után a számláló törlése. */
    public static function clear(string $action, string $identifier): void
    {
        Database::pdo()->prepare('DELETE FROM rate_limits WHERE action = ? AND identifier = ?')->execute([$action, $identifier]);
    }

    private static function deny(int $retryAfterSeconds, string $message = ''): never
    {
        $retryAfter = max(1, $retryAfterSeconds);
        $minutes = (int) ceil($retryAfter / 60);
        if (!headers_sent()) {
            header('Retry-After: ' . $retryAfter);
        }
        if ($minutes <= 1) {
            $when = '1 perc';
        } elseif ($minutes >= 120) {
            $hours = (int) ceil($minutes / 60);
            $when = $hours . ' óra';
        } else {
            $when = $minutes . ' perc';
        }
        $prefix = $message !== '' ? $message : 'Túl sok sikertelen próbálkozás.';
        Response::error($prefix . ' Próbáld újra ' . $when . ' múlva.', 429);
    }
}
