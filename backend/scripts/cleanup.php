<?php
declare(strict_types=1);

/**
 * Wayground takarító szkript.
 *
 * Futtatás:
 *   php backend/scripts/cleanup.php --dry-run
 *   php backend/scripts/cleanup.php
 *   php backend/scripts/cleanup.php --days=30 --rate-days=7
 *
 * Opciók:
 *   --days=N             alapértelmezett megőrzési idő napokban (alap: 30)
 *   --session-days=N     régi munkamenetek megőrzése (alap: --days)
 *   --participant-days=N régi résztvevők megőrzése (alap: --days)
 *   --response-days=N    régi válaszok megőrzése (alap: --days)
 *   --rate-days=N        elavult rate limit sorok megőrzése (alap: 7)
 *   --dry-run            csak kiírja, mit törölne, nem módosít
 *   --help               súgó
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ez a szkript csak parancssorból futtatható.\n");
}

require dirname(__DIR__) . '/bootstrap.php';

$options = getopt('', ['days:', 'session-days:', 'participant-days:', 'response-days:', 'rate-days:', 'dry-run', 'help']);

if (isset($options['help'])) {
    echo <<<TEXT
Wayground takarító szkript

Használat: php backend/scripts/cleanup.php [opciók]

Opciók:
  --days=N              alapértelmezett megőrzési idő napokban (alap: 30)
  --session-days=N      régi munkamenetek megőrzése (alap: --days)
  --participant-days=N  régi résztvevők megőrzése (alap: --days)
  --response-days=N     régi válaszok megőrzése (alap: --days)
  --rate-days=N         elavult rate limit sorok megőrzése (alap: 7)
  --dry-run             próba: nem módosít, csak kiírja az érintett sorokat
  --help                ez a súgó

Mit töröl:
  - lejárt aktív munkameneteket lezár, majd a megőrzési időnél régebbi
    befejezett/várakozó munkameneteket (a hozzájuk tartozó játékosokkal,
    válaszokkal és beszélgetőtábla tartalommal együtt)
  - a megőrzési időnél régebben nem látott résztvevőket
  - a megőrzési időnél régebbi válaszokat
  - a lejárt vagy már felhasznált jelszó-visszaállító tokeneket
  - a lejárt blokkolású vagy elavult rate limit sorokat

TEXT;
    exit(0);
}

$readDays = static function (array $opts, string $key, int $default): int {
    if (!array_key_exists($key, $opts)) {
        return $default;
    }
    $raw = is_array($opts[$key]) ? end($opts[$key]) : $opts[$key];
    if (!is_string($raw) && !is_int($raw)) {
        fwrite(STDERR, "Hibás érték a --{$key} opcióhoz. Nemnegatív egész szám kell.\n");
        exit(1);
    }
    $raw = (string) $raw;
    if (!preg_match('/^\d+$/', $raw)) {
        fwrite(STDERR, "Hibás érték a --{$key} opcióhoz. Nemnegatív egész szám kell.\n");
        exit(1);
    }
    return (int) $raw;
};

$days = $readDays($options, 'days', 30);
$sessionDays = $readDays($options, 'session-days', $days);
$participantDays = $readDays($options, 'participant-days', $days);
$responseDays = $readDays($options, 'response-days', $days);
$rateDays = $readDays($options, 'rate-days', 7);
$dryRun = array_key_exists('dry-run', $options);

$now = now_utc();
$nowTs = time();
$cutoff = static fn (int $daysAgo): string => gmdate('Y-m-d H:i:s', $nowTs - $daysAgo * 86400);
$sessionCutoff = $cutoff($sessionDays);
$participantCutoff = $cutoff($participantDays);
$responseCutoff = $cutoff($responseDays);
$rateCutoff = $cutoff($rateDays);

$db = Database::pdo();
$db->beginTransaction();

try {
    // 1. Lejárt aktív munkamenetek lezárása (lejárt kiadott játék vagy elhagyott élő játék)
    $stmt = $db->prepare(
        "UPDATE sessions
         SET status = 'finished', question_started_at = NULL, paused_at = NULL, revealed_at = NULL
         WHERE status = 'active'
           AND (
               (expires_at IS NOT NULL AND expires_at < ?)
               OR (expires_at IS NULL AND created_at < ?)
           )"
    );
    $stmt->execute([$now, $sessionCutoff]);
    $markedExpired = $stmt->rowCount();

    // 2. Régi munkamenetek törlése (a kapcsolódó résztvevők, válaszok, beszélgetések kaszkádban törlődnek)
    $stmt = $db->prepare(
        "DELETE FROM sessions
         WHERE status IN ('finished', 'waiting')
           AND COALESCE(expires_at, created_at) < ?"
    );
    $stmt->execute([$sessionCutoff]);
    $deletedSessions = $stmt->rowCount();

    // 3. Régi résztvevők törlése
    $stmt = $db->prepare('DELETE FROM participants WHERE COALESCE(last_seen_at, created_at) < ?');
    $stmt->execute([$participantCutoff]);
    $deletedParticipants = $stmt->rowCount();

    // 4. Régi válaszok törlése
    $stmt = $db->prepare('DELETE FROM responses WHERE created_at < ?');
    $stmt->execute([$responseCutoff]);
    $deletedResponses = $stmt->rowCount();

    // 5. Lejárt vagy már felhasznált jelszó-visszaállító tokenek törlése
    $stmt = $db->prepare('DELETE FROM password_resets WHERE expires_at < ? OR used_at IS NOT NULL');
    $stmt->execute([$now]);
    $deletedTokens = $stmt->rowCount();

    // 6. Lejárt blokkolású vagy elavult rate limit sorok törlése
    $stmt = $db->prepare(
        'DELETE FROM rate_limits
         WHERE (blocked_until IS NOT NULL AND blocked_until <= ?)
            OR updated_at < ?'
    );
    $stmt->execute([$now, $rateCutoff]);
    $deletedRateLimits = $stmt->rowCount();

    if ($dryRun) {
        $db->rollBack();
    } else {
        $db->commit();
    }
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Hiba a takarítás közben: ' . $e->getMessage() . "\n");
    exit(1);
}

if ($dryRun) {
    echo "Takarítás – PRÓBA (nem történt módosítás)\n";
    echo "Megőrzés: munkamenet {$sessionDays} nap, résztvevő {$participantDays} nap, válasz {$responseDays} nap, rate limit {$rateDays} nap\n";
} else {
    echo "Takarítás kész\n";
}
echo "Lezárt lejárt aktív munkamenet: {$markedExpired}\n";
echo "Törölt régi munkamenet: {$deletedSessions}\n";
echo "Törölt régi résztvevő: {$deletedParticipants}\n";
echo "Törölt régi válasz: {$deletedResponses}\n";
echo "Törölt lejárt/felhasznált jelszó-visszaállító token: {$deletedTokens}\n";
echo "Törölt lejárt/elavult rate limit sor: {$deletedRateLimits}\n";
