<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Játékmenet segédek: résztvevő, ranglista, helyes válasz, pontszámítás.
 */
final class Game
{
    public const POWERUPS = ['fifty_fifty', 'double_points'];

    /** Maximum feltölthető média (base64 data URL) hossza bájtban. */
    public const MEDIA_MAX_BYTES = 1200000;

    /**
     * Résztvevő lekérése token alapján, a munkamenet adataival együtt.
     *
     * @return array<string, mixed>|null
     */
    public static function findParticipant(PDO $db, string $token): ?array
    {
        $stmt = $db->prepare(
            'SELECT p.*, s.quiz_id, s.status, s.mode, s.pace_type,
                    s.current_question_index AS session_index, s.question_started_at AS session_started_at,
                    s.paused_at AS session_paused_at, s.revealed_at AS session_revealed_at,
                    s.settings_json, s.expires_at, s.join_code, s.host_id
             FROM participants p
             JOIN sessions s ON s.id = p.session_id
             WHERE p.participant_token = ?
             LIMIT 1'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }
        $settings = json_decode((string) ($row['settings_json'] ?? '{}'), true);
        $row['settings'] = is_array($settings) ? $settings : [];
        $powerups = json_decode((string) ($row['powerups_json'] ?? '[]'), true);
        $row['powerups'] = is_array($powerups) ? array_values($powerups) : [];
        return $row;
    }

    /**
     * Lejárt, még aktív munkamenet lezárása (csak assigned módnál van expires_at).
     */
    public static function expireIfNeeded(PDO $db, array $participant): void
    {
        if ($participant['status'] === 'active' && $participant['expires_at'] !== null) {
            $expiresTs = strtotime((string) $participant['expires_at'] . ' UTC');
            if ($expiresTs !== false && $expiresTs < time()) {
                $stmt = $db->prepare("UPDATE sessions SET status = 'finished', question_started_at = NULL WHERE id = ? AND status = 'active'");
                $stmt->execute([(int) $participant['session_id']]);
                $participant['status'] = 'finished';
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function leaderboard(PDO $db, int $sessionId, ?int $selfParticipantId = null, int $limit = 10): array
    {
        $stmt = $db->prepare('SELECT id, nickname, avatar, score FROM participants WHERE session_id = ? AND is_kicked = 0 ORDER BY score DESC, id ASC LIMIT ' . max(1, $limit));
        $stmt->execute([$sessionId]);
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $i => $row) {
            $out[] = [
                'participant_id' => (int) $row['id'],
                'rank' => $i + 1,
                'nickname' => (string) $row['nickname'],
                'avatar' => (string) $row['avatar'],
                'score' => (int) $row['score'],
                'is_me' => $selfParticipantId !== null && (int) $row['id'] === $selfParticipantId,
            ];
        }
        return $out;
    }

    /**
     * Résztvevő helyezése és összlétszám.
     *
     * @return array{rank:int, total:int}
     */
    public static function rank(PDO $db, int $sessionId, int $participantId): array
    {
        $stmt = $db->prepare('SELECT id, score FROM participants WHERE session_id = ? AND is_kicked = 0 ORDER BY score DESC, id ASC');
        $stmt->execute([$sessionId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as $i => $row) {
            if ((int) $row['id'] === $participantId) {
                return ['rank' => $i + 1, 'total' => count($rows)];
            }
        }
        return ['rank' => count($rows), 'total' => count($rows)];
    }

    /**
     * Determinisztikus keverés (ugyanaz a kérdés minden játékosnak ugyanazt adja).
     *
     * @return list<int> az eredeti indexek kevert sorrendben
     */
    public static function shuffleOrder(int $count, int $seed): array
    {
        $order = range(0, max(0, $count - 1));
        $state = ($seed * 2654435761) % 2147483647;
        if ($state <= 0) {
            $state += 2147483646;
        }
        for ($i = $count - 1; $i > 0; $i--) {
            $state = ($state * 1103515245 + 12345) % 2147483648;
            $j = $state % ($i + 1);
            $tmp = $order[$i];
            $order[$i] = $order[$j];
            $order[$j] = $tmp;
        }
        return $order;
    }

    /**
     * Szavazás összesítő egy kérdésre (opciónkénti darabszám és összes szavazat).
     *
     * @return array{counts: array<string, int>, total: int}
     */
    public static function pollCounts(PDO $db, int $sessionId, int $questionId): array
    {
        $stmt = $db->prepare('SELECT selected_answer_json FROM responses WHERE session_id = ? AND question_id = ?');
        $stmt->execute([$sessionId, $questionId]);
        $counts = [];
        $total = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $val = json_decode((string) $json, true);
            if (!is_int($val) && !(is_string($val) && ctype_digit($val))) {
                continue;
            }
            $key = (string) (int) $val;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            $total++;
        }
        return ['counts' => $counts, 'total' => $total];
    }

    /**
     * Játékos számára biztonságos kérdés (helyes válasz és magyarázat nélkül).
     *
     * @param array<string, mixed> $question
     * @return array<string, mixed>
     */
    public static function publicQuestion(array $question, int $index): array
    {
        $type = (string) $question['type'];
        $options = array_values((array) ($question['options'] ?? []));
        $meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];
        $publicMeta = [];

        switch ($type) {
            case 'multiple_select':
                $publicMeta = ['partial_scoring' => !empty($meta['partial_scoring'])];
                break;
            case 'fill_in_the_blank':
                $publicMeta = [
                    'case_sensitive' => !empty($meta['case_sensitive']),
                    'trim_whitespace' => !array_key_exists('trim_whitespace', $meta) || !empty($meta['trim_whitespace']),
                ];
                break;
            case 'reorder':
                $shuffled = self::shuffleOrder(count($options), (int) $question['id']);
                $options = array_map(static fn (int $i): string => (string) ($options[$i] ?? ''), $shuffled);
                break;
            case 'match':
                $pairs = is_array($meta['pairs'] ?? null) ? $meta['pairs'] : [];
                $lefts = [];
                $rights = [];
                foreach ($pairs as $pair) {
                    if (is_array($pair)) {
                        $lefts[] = (string) ($pair['left'] ?? '');
                        $rights[] = (string) ($pair['right'] ?? '');
                    }
                }
                $order = self::shuffleOrder(count($rights), (int) $question['id'] + 17);
                $shuffledRights = array_map(static fn (int $i): string => (string) ($rights[$i] ?? ''), $order);
                $options = [];
                $publicMeta = ['lefts' => $lefts, 'rights' => $shuffledRights];
                break;
            case 'drag_and_drop':
                $choices = is_array($meta['choices'] ?? null) ? array_values($meta['choices']) : $options;
                $order = self::shuffleOrder(count($choices), (int) $question['id'] + 31);
                $shuffledChoices = array_map(static fn (int $i): string => (string) ($choices[$i] ?? ''), $order);
                $options = $shuffledChoices;
                $publicMeta = [
                    'template' => (string) ($meta['template'] ?? ''),
                    'blank_count' => is_array($meta['blanks'] ?? null) ? count($meta['blanks']) : 0,
                ];
                break;
            case 'hotspot':
                // A célzónát nem küldjük ki a játékosnak (csak ellenőrzésre van).
                $publicMeta = [
                    'image_url' => (string) ($meta['image_url'] ?? ($question['media_url'] ?? '')),
                ];
                break;
            case 'draw':
                $publicMeta = [
                    'width' => (int) ($meta['width'] ?? 800),
                    'height' => (int) ($meta['height'] ?? 500),
                ];
                $options = [];
                break;
            case 'audio_response':
            case 'video_response':
                $publicMeta = ['max_seconds' => (int) ($meta['max_seconds'] ?? 30)];
                $options = [];
                break;
            case 'slide':
                $options = [];
                $publicMeta = ['body' => (string) ($question['explanation'] ?? '')];
                break;
        }

        return [
            'id' => (int) $question['id'],
            'index' => $index,
            'type' => $type,
            'question_text' => (string) $question['question_text'],
            'media_url' => $question['media_url'] ?? null,
            'options' => $options,
            'metadata' => $publicMeta === [] ? new stdClass() : $publicMeta,
            'time_limit' => (int) $question['time_limit'],
            'points' => (int) $question['points'],
        ];
    }

    /**
     * Válasz normalizálása tároláshoz. Hibás formátumnál InvalidArgumentException.
     *
     * @param array<string, mixed> $question
     */
    public static function normalizeAnswer(array $question, mixed $selected): mixed
    {
        $type = (string) $question['type'];
        $options = array_values((array) ($question['options'] ?? []));
        $optionCount = count($options);
        $meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];

        if ($type === 'slide') {
            return 'seen';
        }

        if ($type === 'fill_in_the_blank') {
            if (!is_string($selected) && !is_int($selected) && !is_float($selected)) {
                throw new InvalidArgumentException('Adj meg egy szöveges választ.');
            }
            $text = clean_text((string) $selected, 300);
            if ($text === '') {
                throw new InvalidArgumentException('A válasz nem lehet üres.');
            }
            return $text;
        }

        if ($type === 'open_ended') {
            if (!is_string($selected)) {
                throw new InvalidArgumentException('Adj meg egy szöveges választ.');
            }
            $text = clean_text($selected, 5000);
            if ($text === '') {
                throw new InvalidArgumentException('A válasz nem lehet üres.');
            }
            return $text;
        }

        if ($type === 'multiple_select') {
            if (!is_array($selected)) {
                throw new InvalidArgumentException('Hibás válaszformátum.');
            }
            $indexes = [];
            foreach ($selected as $idx) {
                if (!is_int($idx) && !(is_string($idx) && ctype_digit($idx))) {
                    throw new InvalidArgumentException('Hibás válaszformátum.');
                }
                $idx = (int) $idx;
                if ($idx < 0 || $idx >= $optionCount) {
                    throw new InvalidArgumentException('Érvénytelen válaszopció.');
                }
                $indexes[] = $idx;
            }
            $indexes = array_values(array_unique($indexes));
            if (count($indexes) === 0) {
                throw new InvalidArgumentException('Válassz legalább egy választ.');
            }
            sort($indexes);
            return $indexes;
        }

        if ($type === 'multiple_choice' || $type === 'true_false' || $type === 'poll') {
            if (is_array($selected)) {
                if (count($selected) !== 1) {
                    throw new InvalidArgumentException('Hibás válaszformátum.');
                }
                $selected = reset($selected);
            }
            if (!is_int($selected) && !(is_string($selected) && ctype_digit($selected))) {
                throw new InvalidArgumentException('Hibás válaszformátum.');
            }
            $idx = (int) $selected;
            if ($idx < 0 || $idx >= $optionCount) {
                throw new InvalidArgumentException('Érvénytelen válaszopció.');
            }
            return $idx;
        }

        if ($type === 'reorder') {
            if (!is_array($selected) || count($selected) !== $optionCount) {
                throw new InvalidArgumentException('Hibás sorrend.');
            }
            $items = [];
            foreach ($selected as $val) {
                $items[] = clean_text((string) $val, 500);
            }
            $sortedItems = $items;
            $sortedOptions = $options;
            sort($sortedItems);
            sort($sortedOptions);
            if ($sortedItems !== $sortedOptions) {
                throw new InvalidArgumentException('A sorrend nem érvényes.');
            }
            return $items;
        }

        if ($type === 'match') {
            $pairs = is_array($meta['pairs'] ?? null) ? $meta['pairs'] : [];
            $rightCount = count($pairs);
            if (!is_array($selected) || count($selected) !== $rightCount) {
                throw new InvalidArgumentException('Párosítsd össze az összes elemet.');
            }
            $validRights = array_map(static fn ($p) => (string) ($p['right'] ?? ''), $pairs);
            $out = [];
            foreach ($selected as $val) {
                $val = clean_text((string) $val, 300);
                if (!in_array($val, $validRights, true)) {
                    throw new InvalidArgumentException('Érvénytelen párosítás.');
                }
                $out[] = $val;
            }
            if (count(array_unique($out)) !== $rightCount) {
                throw new InvalidArgumentException('Minden jobb oldali elem csak egyszer használható.');
            }
            return $out;
        }

        if ($type === 'drag_and_drop') {
            $blanks = is_array($meta['blanks'] ?? null) ? $meta['blanks'] : [];
            if (!is_array($selected) || count($selected) !== count($blanks)) {
                throw new InvalidArgumentException('Töltsd ki az összes üres helyet.');
            }
            $choices = is_array($meta['choices'] ?? null) && count($meta['choices']) > 0 ? array_map('strval', $meta['choices']) : array_map('strval', $options);
            $out = [];
            foreach ($selected as $val) {
                $val = clean_text((string) $val, 200);
                if ($val === '' || (count($choices) > 0 && !in_array($val, $choices, true))) {
                    throw new InvalidArgumentException('Töltsd ki az összes üres helyet.');
                }
                $out[] = $val;
            }
            return $out;
        }

        if ($type === 'hotspot') {
            if (!is_array($selected) || !isset($selected['x'], $selected['y'])) {
                throw new InvalidArgumentException('Kattints a képre.');
            }
            $x = (float) $selected['x'];
            $y = (float) $selected['y'];
            if ($x < 0 || $x > 100 || $y < 0 || $y > 100) {
                throw new InvalidArgumentException('Érvénytelen kattintás.');
            }
            return ['x' => round($x, 2), 'y' => round($y, 2)];
        }

        if ($type === 'draw' || $type === 'audio_response' || $type === 'video_response') {
            if (!is_string($selected)) {
                throw new InvalidArgumentException('Hiányzó válasz.');
            }
            $data = trim($selected);
            $prefixes = match ($type) {
                'draw' => ['data:image/png;base64,', 'data:image/jpeg;base64,'],
                'audio_response' => ['data:audio/'],
                'video_response' => ['data:video/'],
            };
            $ok = false;
            foreach ($prefixes as $prefix) {
                if (str_starts_with($data, $prefix)) {
                    $ok = true;
                    break;
                }
            }
            if (!$ok || strlen($data) > self::MEDIA_MAX_BYTES) {
                throw new InvalidArgumentException('A válasz túl nagy vagy hibás formátumú.');
            }
            return ['media' => $data];
        }

        throw new InvalidArgumentException('Hibás válaszformátum.');
    }

    /**
     * Helyes válasz ellenőrzése. Nincs automatikus értékelés: null.
     *
     * @param array<string, mixed> $question
     */
    public static function isCorrect(array $question, mixed $selected): ?bool
    {
        $type = (string) $question['type'];
        if (in_array($type, Quiz::UNSCORED_TYPES, true)) {
            return null;
        }
        $correct = array_values((array) ($question['correct_answers'] ?? []));
        $meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];

        if ($type === 'multiple_choice' || $type === 'true_false') {
            return in_array((int) $selected, array_map('intval', $correct), true);
        }

        if ($type === 'multiple_select') {
            $sel = array_values(array_unique(array_map('intval', (array) $selected)));
            $cor = array_values(array_unique(array_map('intval', $correct)));
            sort($sel);
            sort($cor);
            return $sel === $cor;
        }

        if ($type === 'fill_in_the_blank') {
            $given = (string) $selected;
            $caseSensitive = !empty($meta['case_sensitive']);
            $trim = !array_key_exists('trim_whitespace', $meta) || !empty($meta['trim_whitespace']);
            if ($trim) {
                $given = trim($given);
            }
            foreach ($correct as $answer) {
                $answer = (string) $answer;
                if ($trim) {
                    $answer = trim($answer);
                }
                if ($caseSensitive ? $answer === $given : mb_strtolower($answer) === mb_strtolower($given)) {
                    return true;
                }
            }
            return false;
        }

        if ($type === 'reorder') {
            $expected = array_map('strval', $correct);
            $given = array_map('strval', (array) $selected);
            return $given === $expected;
        }

        if ($type === 'match') {
            $pairs = is_array($meta['pairs'] ?? null) ? $meta['pairs'] : [];
            $given = array_values(array_map('strval', (array) $selected));
            if (count($given) !== count($pairs)) {
                return false;
            }
            foreach ($pairs as $i => $pair) {
                if (($given[$i] ?? '') !== (string) ($pair['right'] ?? '')) {
                    return false;
                }
            }
            return true;
        }

        if ($type === 'drag_and_drop') {
            $blanks = is_array($meta['blanks'] ?? null) ? $meta['blanks'] : [];
            $given = array_values((array) $selected);
            if (count($given) !== count($blanks)) {
                return false;
            }
            foreach ($blanks as $i => $accepted) {
                $ans = mb_strtolower(trim((string) ($given[$i] ?? '')));
                $match = false;
                foreach ((array) $accepted as $acc) {
                    if (mb_strtolower(trim((string) $acc)) === $ans) {
                        $match = true;
                        break;
                    }
                }
                if (!$match) {
                    return false;
                }
            }
            return true;
        }

        if ($type === 'hotspot') {
            $zone = is_array($meta['target_zone'] ?? null) ? $meta['target_zone'] : [];
            $zx = (float) ($zone['x'] ?? -999);
            $zy = (float) ($zone['y'] ?? -999);
            $zr = (float) ($zone['radius'] ?? 0);
            $x = (float) ($selected['x'] ?? -999);
            $y = (float) ($selected['y'] ?? -999);
            $dist = sqrt(($x - $zx) ** 2 + ($y - $zy) ** 2);
            return $dist <= $zr;
        }

        return false;
    }

    /**
     * Klasszikus pontszámítás:
     * round(basePoints * (0.5 + 0.5 * remainingTime / timeLimit)) + streakBonus
     */
    public static function calculatePoints(int $basePoints, float $remainingMs, int $timeLimitSec, int $newStreak, string $gameStyle): int
    {
        if ($gameStyle === 'test') {
            return $basePoints;
        }
        $timeLimitMs = max(1, $timeLimitSec * 1000);
        $ratio = max(0.0, min(1.0, $remainingMs / $timeLimitMs));
        $streakBonus = $newStreak >= 2 ? min($newStreak - 1, 5) * 100 : 0;
        return (int) round($basePoints * (0.5 + 0.5 * $ratio)) + $streakBonus;
    }

    /**
     * Véletlen power-up, amit még nem birtokol a játékos (ha van ilyen).
     *
     * @param list<string> $owned
     */
    public static function randomPowerup(array $owned): ?string
    {
        $available = array_values(array_diff(self::POWERUPS, $owned));
        if ($available === []) {
            return null;
        }
        return $available[array_rand($available)];
    }

    /** Power-upok engedélyezve vannak-e a munkamenet beállításaiban. */
    public static function powerupsEnabled(array $settings): bool
    {
        return ($settings['game_style'] ?? 'classic') === 'classic' && (bool) ($settings['powerups'] ?? true);
    }

    /**
     * Aktív power-up használat beolvasása (csak ha az aktuális kérdésre vonatkozik).
     *
     * @param array<string, mixed> $participant
     * @return array<string, mixed>|null
     */
    public static function activePowerupUse(array $participant, int $questionId): ?array
    {
        $raw = $participant['powerup_use_json'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $use = json_decode($raw, true);
        if (!is_array($use) || (int) ($use['question_id'] ?? 0) !== $questionId) {
            return null;
        }
        return $use;
    }
}
