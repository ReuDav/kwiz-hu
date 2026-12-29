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
    /** Szuper képességek: a játék elején minden játékos 3 véletlenszerűt kap. */
    public const POWERUPS = ['double_points', 'fifty_fifty', 'time_freeze', 'supersonic', 'gift'];
    public const POWER_COUNT = 3;

    /** Szuper képesség értékei. */
    public const POWER_GIFT_POINTS = 300;
    public const POWER_TIME_FREEZE_MS = 15000;
    public const POWER_SUPERSONIC_WINDOW_MS = 8000;
    public const POWER_SUPERSONIC_MULTIPLIER = 1.5;

    /** Strike / shield bónusz értékei. */
    public const BONUS_STRIKE_COST = 500;
    public const BONUS_SUPER_STRIKE_COST = 250;
    public const BONUS_SUPER_STRIKE_TARGETS = 3;
    public const BONUS_BOUNCE_COST = 500;
    public const BONUS_BOUNCE_REWARD = 250;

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
                    s.settings_json, s.opens_at, s.expires_at, s.join_code, s.host_id,
                    q.title AS quiz_title
             FROM participants p
             JOIN sessions s ON s.id = p.session_id
             JOIN quizzes q ON q.id = s.quiz_id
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
        // A powerups_json a strike/shield bónusz és a szuper képességek állapotát tárolja (objektum).
        $row['bonus'] = self::bonusStateFromRow($row);
        // Ha még nincs beállítva, 3 véletlenszerű szuper képességet kap a játékos.
        if ($row['bonus']['powers'] === null) {
            $row['bonus']['powers'] = self::powerupsEnabled($row['settings']) ? self::randomPowers() : [];
            if ((string) ($row['status'] ?? '') !== 'finished') {
                $db->prepare('UPDATE participants SET powerups_json = ? WHERE id = ?')
                    ->execute([self::bonusStateJson($row['bonus']), (int) $row['id']]);
            }
        }
        $row['powerups'] = [];
        return $row;
    }

    /**
     * Bónusz állapot alapértékei.
     *
     * @return array{progress:int, choices:int, strikes:int, shield:int, notice: array<string, mixed>|null, powers: list<string>|null}
     */
    public static function defaultBonusState(): array
    {
        return ['progress' => 0, 'choices' => 0, 'strikes' => 0, 'shield' => 0, 'notice' => null, 'powers' => null];
    }

    /**
     * 3 véletlenszerű, különböző szuper képesség.
     *
     * @return list<string>
     */
    public static function randomPowers(): array
    {
        $pool = self::POWERUPS;
        shuffle($pool);
        return array_slice($pool, 0, min(self::POWER_COUNT, count($pool)));
    }

    /**
     * Bónusz állapot beolvasása a résztvevő powerups_json mezőjéből.
     * Régi (lista) formátum esetén üres állapot jön vissza.
     *
     * @param array<string, mixed> $row
     * @return array{progress:int, choices:int, strikes:int, shield:int, notice: array<string, mixed>|null, powers: list<string>|null}
     */
    public static function bonusStateFromRow(array $row): array
    {
        $state = self::defaultBonusState();
        $raw = $row['powerups_json'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return $state;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || $data === [] || is_int(array_key_first($data))) {
            return $state;
        }
        $state['progress'] = max(0, min(2, (int) ($data['progress'] ?? 0)));
        $state['choices'] = max(0, min(9, (int) ($data['choices'] ?? 0)));
        $state['strikes'] = max(0, min(3, (int) ($data['strikes'] ?? 0)));
        $state['shield'] = max(0, min(2, (int) ($data['shield'] ?? 0)));
        $notice = $data['notice'] ?? null;
        if (is_array($notice) && isset($notice['kind'])) {
            $state['notice'] = [
                'id' => (string) ($notice['id'] ?? ''),
                'kind' => (string) $notice['kind'],
                'from' => (string) ($notice['from'] ?? ''),
                'amount' => (int) ($notice['amount'] ?? 0),
                'at' => (int) ($notice['at'] ?? 0),
            ];
        }
        if (array_key_exists('powers', $data) && is_array($data['powers'])) {
            $powers = [];
            foreach ($data['powers'] as $pw) {
                if (is_string($pw) && in_array($pw, self::POWERUPS, true) && !in_array($pw, $powers, true)) {
                    $powers[] = $pw;
                }
                if (count($powers) >= self::POWER_COUNT) {
                    break;
                }
            }
            $state['powers'] = $powers;
        }
        return $state;
    }

    /**
     * Bónusz állapot JSON-ként a powerups_json mezőbe.
     *
     * @param array<string, mixed> $state
     */
    public static function bonusStateJson(array $state): string
    {
        $json = json_encode([
            'progress' => (int) ($state['progress'] ?? 0),
            'choices' => (int) ($state['choices'] ?? 0),
            'strikes' => (int) ($state['strikes'] ?? 0),
            'shield' => (int) ($state['shield'] ?? 0),
            'notice' => $state['notice'] ?? null,
            'powers' => $state['powers'] === null ? null : array_values(array_filter((array) $state['powers'], 'is_string')),
        ], JSON_UNESCAPED_UNICODE);
        return $json === false ? '{}' : $json;
    }

    /**
     * Minden résztvevő (ranglista és strike célpontválasztás).
     *
     * @return list<array<string, mixed>>
     */
    public static function players(PDO $db, int $sessionId, ?int $selfParticipantId = null): array
    {
        $stmt = $db->prepare('SELECT id, nickname, avatar, score FROM participants WHERE session_id = ? AND is_kicked = 0 ORDER BY score DESC, id ASC');
        $stmt->execute([$sessionId]);
        $out = [];
        foreach ($stmt->fetchAll() as $i => $row) {
            $out[] = [
                'id' => (int) $row['id'],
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
     * Ranglista, játékoslista és saját helyezés egy lekérdezéssel.
     *
     * @return array{players: list<array<string, mixed>>, leaderboard: list<array<string, mixed>>, rank: int, total: int}
     */
    public static function board(PDO $db, int $sessionId, ?int $selfParticipantId = null, int $limit = 10): array
    {
        $players = self::players($db, $sessionId, $selfParticipantId);
        $leaderboard = [];
        $rank = count($players);
        $max = max(1, $limit);
        foreach ($players as $i => $player) {
            if ($i < $max) {
                $leaderboard[] = [
                    'participant_id' => (int) $player['id'],
                    'rank' => (int) $player['rank'],
                    'nickname' => (string) $player['nickname'],
                    'avatar' => (string) $player['avatar'],
                    'score' => (int) $player['score'],
                    'is_me' => (bool) $player['is_me'],
                ];
            }
            if ($selfParticipantId !== null && (int) $player['id'] === $selfParticipantId) {
                $rank = (int) $player['rank'];
            }
        }
        return [
            'players' => $players,
            'leaderboard' => $leaderboard,
            'rank' => $rank,
            'total' => count($players),
        ];
    }

    /**
     * SSE ujjlenyomat egy munkamenethez, kevés lekérdezéssel.
     * A base a munkamenet, a résztvevők összesítői, a válaszok, a beszélgetőtábla
     * és a szabályszegések ujjlenyomata. A parts a résztvevőnkénti ujjlenyomat.
     *
     * @return array{base: string, parts: array<int, string>}
     */
    public static function sseSnapshot(PDO $db, int $sessionId): array
    {
        $stmt = $db->prepare(
            'SELECT s.status, s.current_question_index, s.question_started_at, s.paused_at, s.revealed_at, s.expires_at,
                    (SELECT COUNT(*) FROM responses r WHERE r.session_id = s.id),
                    (SELECT COALESCE(SUM(r.points_earned), 0) FROM responses r WHERE r.session_id = s.id),
                    (SELECT COUNT(*) FROM discussion_posts dp WHERE dp.session_id = s.id),
                    (SELECT COALESCE(SUM(dp.id), 0) FROM discussion_posts dp WHERE dp.session_id = s.id),
                    (SELECT COUNT(*) FROM discussion_comments dc JOIN discussion_posts dp ON dp.id = dc.post_id WHERE dp.session_id = s.id),
                    (SELECT COALESCE(SUM(dc.id), 0) FROM discussion_comments dc JOIN discussion_posts dp ON dp.id = dc.post_id WHERE dp.session_id = s.id),
                    (SELECT COUNT(*) FROM discussion_likes dl JOIN discussion_posts dp ON dp.id = dl.post_id WHERE dp.session_id = s.id)
             FROM sessions s WHERE s.id = ? LIMIT 1'
        );
        $stmt->execute([$sessionId]);
        $sessionMetrics = $stmt->fetch(PDO::FETCH_NUM) ?: [];

        $pStmt = $db->prepare(
            'SELECT id, score, streak, current_question_index, question_started_at,
                    powerups_json, powerup_use_json, is_kicked
             FROM participants WHERE session_id = ? ORDER BY id ASC'
        );
        $pStmt->execute([$sessionId]);
        $count = 0;
        $scoreSum = 0;
        $streakSum = 0;
        $indexSum = 0;
        $kickedSum = 0;
        $maxId = 0;
        $parts = [];
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $count++;
            $scoreSum += (int) $row['score'];
            $streakSum += (int) $row['streak'];
            $indexSum += (int) $row['current_question_index'];
            $kickedSum += (int) $row['is_kicked'];
            $maxId = max($maxId, (int) $row['id']);
            $parts[(int) $row['id']] = sha1(implode('|', [
                (string) $row['score'],
                (string) $row['streak'],
                (string) $row['current_question_index'],
                (string) ($row['question_started_at'] ?? ''),
                (string) ($row['powerups_json'] ?? ''),
                (string) ($row['powerup_use_json'] ?? ''),
                (string) $row['is_kicked'],
            ]));
        }
        $participantsAgg = [$count, $scoreSum, $streakSum, $indexSum, $kickedSum, $maxId];

        $violations = [];
        try {
            $vStmt = $db->prepare('SELECT COUNT(*), COALESCE(MAX(id), 0), COALESCE(SUM(participant_id), 0) FROM participant_violations WHERE session_id = ?');
            $vStmt->execute([$sessionId]);
            $violations = $vStmt->fetch(PDO::FETCH_NUM) ?: [];
        } catch (Throwable $e) {
            $violations = [];
        }

        $base = sha1(implode('|', array_map('strval', array_merge($sessionMetrics, $participantsAgg, $violations))));
        return ['base' => $base, 'parts' => $parts];
    }

    /**
     * Egy strike vagy super strike találat kiszámítása a pajzs szabályai szerint.
     * A hívó tranzakcióban, zárolt sorokkal hívja.
     *
     * @param array<string, mixed> $targetState célpont bónusz állapota (módosul: visszapattanó pajzs eltűnik)
     * @return array{outcome:string, attacker_delta:int, target_delta:int, attacker_score:int, target_score:int}
     */
    public static function resolveStrike(int $attackerScore, int $targetScore, array &$targetState, int $damage): array
    {
        $shield = (int) ($targetState['shield'] ?? 0);
        if ($shield >= 2) {
            $newAttacker = max(0, $attackerScore - self::BONUS_BOUNCE_COST);
            $targetState['shield'] = 0;
            return [
                'outcome' => 'bounced',
                'attacker_delta' => $newAttacker - $attackerScore,
                'target_delta' => self::BONUS_BOUNCE_REWARD,
                'attacker_score' => $newAttacker,
                'target_score' => $targetScore + self::BONUS_BOUNCE_REWARD,
            ];
        }
        if ($shield === 1) {
            return [
                'outcome' => 'blocked',
                'attacker_delta' => 0,
                'target_delta' => 0,
                'attacker_score' => $attackerScore,
                'target_score' => $targetScore,
            ];
        }
        $newTarget = max(0, $targetScore - $damage);
        return [
            'outcome' => 'hit',
            'attacker_delta' => 0,
            'target_delta' => $newTarget - $targetScore,
            'attacker_score' => $attackerScore,
            'target_score' => $newTarget,
        ];
    }

    /**
     * Igaz, ha a munkamenet már kitölthető (nincs nyitási időpont, vagy elmúlt).
     */
    public static function isSessionOpen(array $participant): bool
    {
        $opens = $participant['opens_at'] ?? null;
        if ($opens === null || trim((string) $opens) === '') {
            return true;
        }
        $ts = strtotime(trim((string) $opens) . ' UTC');
        return $ts === false || $ts <= time();
    }

    /**
     * Újrapróbálkozásra kijelölhető kérdés: 5 rossz első válasz után 1,
     * a legrégebben elhibázott, még nem újrapróbált kérdés.
     */
    public static function retryQuestionFor(PDO $db, int $sessionId, int $participantId, int $maxRetries, int $retriesUsed): ?int
    {
        if ($retriesUsed >= $maxRetries) {
            return null;
        }
        $stmt = $db->prepare('SELECT COUNT(*) FROM responses WHERE session_id = ? AND participant_id = ? AND first_try_correct = 0');
        $stmt->execute([$sessionId, $participantId]);
        $wrong = (int) $stmt->fetchColumn();
        if ($wrong < ($retriesUsed + 1) * 5) {
            return null;
        }
        $stmt = $db->prepare('SELECT question_id FROM responses WHERE session_id = ? AND participant_id = ? AND first_try_correct = 0 AND attempt_count = 1 ORDER BY created_at ASC, id ASC LIMIT 1');
        $stmt->execute([$sessionId, $participantId]);
        $qid = $stmt->fetchColumn();
        return $qid === false ? null : (int) $qid;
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
     * A munkamenet kérdései a játék sorrendjében. Keverés beállításnál a
     * shuffle_seed dönti el a sorrendet, így minden kérés ugyanazt adja.
     *
     * @param array<string, mixed> $settings
     * @param list<array<string, mixed>> $questions
     * @return list<array<string, mixed>>
     */
    public static function sessionQuestions(array $settings, array $questions): array
    {
        $seed = (int) ($settings['shuffle_seed'] ?? 0);
        if (empty($settings['shuffle_questions']) || $seed <= 0 || count($questions) < 2) {
            return $questions;
        }
        $order = self::shuffleOrder(count($questions), $seed);
        $out = [];
        foreach ($order as $i) {
            if (isset($questions[$i])) {
                $out[] = $questions[$i];
            }
        }
        return $out;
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
            case 'slide':
                $options = [];
                $publicMeta = ['body' => (string) ($question['explanation'] ?? '')];
                break;
            case 'hot_text':
                $publicMeta = ['partial_scoring' => !array_key_exists('partial_scoring', $meta) || !empty($meta['partial_scoring'])];
                break;
            case 'math_response':
                $options = [];
                $publicMeta = ['equivalence' => !array_key_exists('equivalence', $meta) || !empty($meta['equivalence'])];
                break;
            case 'graphing':
                $options = [];
                $correctPoints = is_array($meta['correct_points'] ?? null) ? array_values($meta['correct_points']) : [];
                $publicMeta = [
                    'graph_type' => (string) ($meta['graph_type'] ?? 'point'),
                    'range' => (int) ($meta['range'] ?? 10),
                    'required_points' => (string) ($meta['graph_type'] ?? 'point') === 'point' ? 1 : count($correctPoints),
                ];
                break;
            case 'categorize':
                $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];
                $itemTexts = [];
                foreach ($items as $it) {
                    if (is_array($it)) {
                        $itemTexts[] = (string) ($it['text'] ?? '');
                    }
                }
                $options = $itemTexts;
                $publicMeta = [
                    'groups' => is_array($meta['groups'] ?? null) ? array_values($meta['groups']) : [],
                    'items' => $itemTexts,
                    'partial_scoring' => !array_key_exists('partial_scoring', $meta) || !empty($meta['partial_scoring']),
                ];
                break;
            case 'drop_down':
                $ddBlanks = is_array($meta['dropdown_blanks'] ?? null) ? array_values($meta['dropdown_blanks']) : [];
                $publicBlanks = [];
                foreach ($ddBlanks as $b) {
                    $publicBlanks[] = ['options' => is_array($b['options'] ?? null) ? array_values($b['options']) : []];
                }
                $options = [];
                $publicMeta = [
                    'template' => (string) ($meta['template'] ?? ''),
                    'blank_count' => count($publicBlanks),
                    'dropdown_blanks' => $publicBlanks,
                ];
                break;
            case 'labeling':
                $labels = is_array($meta['labels'] ?? null) ? array_values($meta['labels']) : [];
                $pins = [];
                foreach ($labels as $l) {
                    if (is_array($l)) {
                        $pins[] = ['x' => (float) ($l['x'] ?? 50), 'y' => (float) ($l['y'] ?? 50)];
                    }
                }
                $pool = array_values(array_map('strval', (array) ($question['options'] ?? [])));
                $order = self::shuffleOrder(count($pool), (int) $question['id'] + 53);
                $options = array_map(static fn (int $i): string => (string) ($pool[$i] ?? ''), $order);
                $publicMeta = [
                    'image_url' => (string) ($meta['image_url'] ?? ($question['media_url'] ?? '')),
                    'pins' => $pins,
                    'pin_count' => count($pins),
                ];
                break;
            case 'discussion_board':
                $options = [];
                $publicMeta = [
                    'allow_comments' => !array_key_exists('allow_comments', $meta) || !empty($meta['allow_comments']),
                    'allow_multiple_posts' => !array_key_exists('allow_multiple_posts', $meta) || !empty($meta['allow_multiple_posts']),
                ];
                break;
            case 'multi_part':
                $options = [];
                $rawParts = is_array($meta['parts'] ?? null) ? array_values($meta['parts']) : [];
                $publicParts = [];
                foreach ($rawParts as $part) {
                    if (!is_array($part)) {
                        continue;
                    }
                    $ptype = (string) ($part['type'] ?? 'multiple_choice');
                    $pmeta = is_array($part['metadata'] ?? null) ? $part['metadata'] : [];
                    $pub = [];
                    if ($ptype === 'multiple_select') {
                        $pub = ['partial_scoring' => !empty($pmeta['partial_scoring'])];
                    } elseif ($ptype === 'fill_in_the_blank') {
                        $pub = [
                            'case_sensitive' => !empty($pmeta['case_sensitive']),
                            'trim_whitespace' => !array_key_exists('trim_whitespace', $pmeta) || !empty($pmeta['trim_whitespace']),
                        ];
                    } elseif ($ptype === 'math_response') {
                        $pub = ['equivalence' => !array_key_exists('equivalence', $pmeta) || !empty($pmeta['equivalence'])];
                    }
                    $publicParts[] = [
                        'type' => $ptype,
                        'question_text' => (string) ($part['question_text'] ?? ''),
                        'options' => array_values((array) ($part['options'] ?? [])),
                        'metadata' => $pub === [] ? new stdClass() : $pub,
                    ];
                }
                $publicMeta = [
                    'scoring' => (string) ($meta['scoring'] ?? 'separate'),
                    'part_count' => count($publicParts),
                    'parts' => $publicParts,
                ];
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

        if ($type === 'slide' || $type === 'discussion_board') {
            return 'seen';
        }

        if ($type === 'math_response') {
            if (!is_string($selected) && !is_int($selected) && !is_float($selected)) {
                throw new InvalidArgumentException('Adj meg egy matematikai választ.');
            }
            $text = clean_text((string) $selected, 200);
            if ($text === '') {
                throw new InvalidArgumentException('A válasz nem lehet üres.');
            }
            return $text;
        }

        if ($type === 'graphing') {
            if (!is_array($selected) || !isset($selected['points']) || !is_array($selected['points'])) {
                throw new InvalidArgumentException('Jelölj pontokat a grafikonon.');
            }
            $range = (int) ($meta['range'] ?? 10);
            $graphType = (string) ($meta['graph_type'] ?? 'point');
            $expected = match ($graphType) {
                'linear' => 2,
                'quadratic' => 3,
                'exponential' => 2,
                default => 1,
            };
            $points = [];
            foreach ($selected['points'] as $pt) {
                if (!is_array($pt) || !isset($pt['x'], $pt['y'])) {
                    throw new InvalidArgumentException('Hibás pont.');
                }
                $px = (float) $pt['x'];
                $py = (float) $pt['y'];
                if (!is_finite($px) || !is_finite($py) || abs($px) > $range || abs($py) > $range) {
                    throw new InvalidArgumentException('A pont a grafikon tartományán kívül van.');
                }
                $points[] = ['x' => round($px, 2), 'y' => round($py, 2)];
            }
            if (count($points) !== $expected) {
                throw new InvalidArgumentException("Ehhez a kérdéshez {$expected} pontot kell megjelölni.");
            }
            return ['points' => $points];
        }

        if ($type === 'categorize') {
            $items = is_array($meta['items'] ?? null) ? array_values($meta['items']) : [];
            $groups = is_array($meta['groups'] ?? null) ? array_values($meta['groups']) : [];
            if (!is_array($selected) || count($selected) !== count($items)) {
                throw new InvalidArgumentException('Sorolj be minden elemet valamelyik csoportba.');
            }
            $out = [];
            foreach ($selected as $val) {
                if (!is_int($val) && !(is_string($val) && ctype_digit($val))) {
                    throw new InvalidArgumentException('Hibás csoport.');
                }
                $g = (int) $val;
                if ($g < 0 || $g >= count($groups)) {
                    throw new InvalidArgumentException('Érvénytelen csoport.');
                }
                $out[] = $g;
            }
            return $out;
        }

        		if ($type === 'drop_down') {
			$blanks = is_array($meta['dropdown_blanks'] ?? null) ? array_values($meta['dropdown_blanks']) : [];
			$values = is_array($selected) ? array_values($selected) : [];
			if (count($values) !== count($blanks)) {
				throw new InvalidArgumentException('Töltsd ki az összes helyet.');
			}
			$out = [];
			foreach ($values as $i => $val) {
				$val = clean_text((string) $val, 200);
				$options = is_array($blanks[$i]['options'] ?? null) ? $blanks[$i]['options'] : [];
                $match = null;
                foreach ($options as $opt) {
                    if (mb_strtolower((string) $opt) === mb_strtolower($val)) {
                        $match = (string) $opt;
                        break;
                    }
                }
                if ($match === null) {
                    throw new InvalidArgumentException('Érvénytelen választás egy helyen.');
                }
                $out[] = $match;
            }
            return $out;
        }

        if ($type === 'labeling') {
            $labels = is_array($meta['labels'] ?? null) ? array_values($meta['labels']) : [];
            $pool = array_values(array_map('strval', (array) ($question['options'] ?? [])));
            if (!is_array($selected) || count($selected) !== count($labels)) {
                throw new InvalidArgumentException('Tegyél fel minden pontra címkét.');
            }
            $out = [];
            foreach ($selected as $val) {
                $val = clean_text((string) $val, 100);
                $ok = false;
                foreach ($pool as $p) {
                    if (mb_strtolower($p) === mb_strtolower($val)) {
                        $val = $p;
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    throw new InvalidArgumentException('Érvénytelen címke.');
                }
                $out[] = $val;
            }
            if (count(array_unique(array_map('mb_strtolower', $out))) !== count($out)) {
                throw new InvalidArgumentException('Minden címke csak egyszer használható.');
            }
            return $out;
        }

        if ($type === 'multi_part') {
            $parts = is_array($meta['parts'] ?? null) ? array_values($meta['parts']) : [];
            if (!is_array($selected) || count($selected) !== count($parts)) {
                throw new InvalidArgumentException('Válaszolj minden részre.');
            }
            $out = [];
            			foreach ($parts as $i => $part) {
				try {
					$out[] = self::normalizeAnswer(self::partQuestion($part), $selected[$i] ?? null);
				} catch (InvalidArgumentException $e) {
					throw new InvalidArgumentException('Rész ' . ($i + 1) . ': ' . $e->getMessage());
				}
			}
            return $out;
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

        if ($type === 'multiple_select' || $type === 'hot_text') {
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

        if ($type === 'draw') {
            if (!is_string($selected)) {
                throw new InvalidArgumentException('Hiányzó válasz.');
            }
            $data = trim($selected);
            $prefixes = ['data:image/png;base64,', 'data:image/jpeg;base64,'];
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

        if ($type === 'multiple_select' || $type === 'hot_text') {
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

        if ($type === 'math_response') {
            $given = trim((string) $selected);
            $equivalence = !array_key_exists('equivalence', $meta) || !empty($meta['equivalence']);
            foreach ($correct as $answer) {
                $answer = trim((string) $answer);
                if ($answer === '') {
                    continue;
                }
                if ($given === $answer) {
                    return true;
                }
                if ($equivalence && self::mathEquivalent($given, $answer)) {
                    return true;
                }
            }
            return false;
        }

        if ($type === 'graphing') {
            return self::isGraphCorrect($meta, $selected);
        }

        if ($type === 'categorize') {
            $expected = array_map('intval', (array) $correct);
            $given = array_map('intval', (array) $selected);
            return $given === $expected;
        }

        if ($type === 'drop_down') {
            $blanks = is_array($meta['dropdown_blanks'] ?? null) ? array_values($meta['dropdown_blanks']) : [];
            $given = array_values((array) $selected);
            if (count($given) !== count($blanks)) {
                return false;
            }
            foreach ($blanks as $i => $blank) {
                $chosen = mb_strtolower(trim((string) ($given[$i] ?? '')));
                $ok = false;
                foreach ((array) ($blank['accepted'] ?? []) as $acc) {
                    if (mb_strtolower(trim((string) $acc)) === $chosen) {
                        $ok = true;
                        break;
                    }
                }
                if (!$ok) {
                    return false;
                }
            }
            return true;
        }

        if ($type === 'labeling') {
            $labels = is_array($meta['labels'] ?? null) ? array_values($meta['labels']) : [];
            $given = array_values((array) $selected);
            if (count($given) !== count($labels)) {
                return false;
            }
            foreach ($labels as $i => $label) {
                $expected = mb_strtolower(trim((string) ($label['text'] ?? '')));
                $chosen = mb_strtolower(trim((string) ($given[$i] ?? '')));
                if ($expected !== $chosen) {
                    return false;
                }
            }
            return true;
        }

        if ($type === 'multi_part') {
            $parts = is_array($meta['parts'] ?? null) ? array_values($meta['parts']) : [];
            if (!is_array($selected) || count($selected) !== count($parts)) {
                return false;
            }
            			foreach ($parts as $i => $part) {
				if (self::isCorrect(self::partQuestion($part), $selected[$i] ?? null) !== true) {
					return false;
				}
			}
            return true;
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

    	/** Egy többrészes kérdés alterületének kérdésformája az értékeléshez. */
	private static function partQuestion(mixed $part): array
	{
		$part = is_array($part) ? $part : [];
		return [
			'type' => $part['type'] ?? 'multiple_choice',
			'options' => $part['options'] ?? [],
			'correct_answers' => $part['correct_answers'] ?? [],
			'metadata' => is_array($part['metadata'] ?? null) ? $part['metadata'] : [],
		];
	}

	/** Többrészes kérdés részaránya (0..1) a pontozási mód szerint. */
	public static function multiPartRatio(array $question, mixed $selected): float
	{
		$meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];
		$parts = is_array($meta['parts'] ?? null) ? array_values($meta['parts']) : [];
		if ($parts === [] || !is_array($selected)) {
			return 0.0;
		}
		$flags = [];
		foreach ($parts as $i => $part) {
			$flags[] = array_key_exists($i, $selected) && self::isCorrect(self::partQuestion($part), $selected[$i]) === true;
		}
		$n = count($parts);
		$scoring = (string) ($meta['scoring'] ?? 'separate');
		if ($scoring === 'all_or_nothing') {
			return !in_array(false, $flags, true) ? 1.0 : 0.0;
		}
		if ($scoring === 'sequential') {
			$ok = 0;
			foreach ($flags as $f) {
				if (!$f) {
					break;
				}
				$ok++;
			}
			return $ok / $n;
		}
		return count(array_filter($flags)) / $n;
	}

    /* ------------------------------------------------------------------
     * Matematikai egyenértékűség
     * ---------------------------------------------------------------- */

    private static function normalizeMath(string $expr): string
    {
        $expr = trim($expr);
        $expr = str_replace(['×', '·', '∙'], '*', $expr);
        $expr = str_replace(['÷'], '/', $expr);
        $expr = str_replace(['−', '–', '—'], '-', $expr);
        $expr = str_replace(['²', '³', '⁴'], ['^2', '^3', '^4'], $expr);
        $expr = str_replace(',', '.', $expr);
        $expr = preg_replace('/\s+/', '', $expr) ?? $expr;
        return mb_strtolower($expr);
    }

    /** @return list<array{0:string,1:mixed}>|null */
    private static function mathTokens(string $s): ?array
    {
        $tokens = [];
        $len = strlen($s);
        $i = 0;
        $prev = null;
        while ($i < $len) {
            $c = $s[$i];
            if (ctype_digit($c) || $c === '.') {
                if (!preg_match('/\G(?:\d+(?:\.\d+)?|\.\d+)/', $s, $m, 0, $i)) {
                    return null;
                }
                $tokens[] = ['num', (float) $m[0]];
                $i += strlen($m[0]);
                $prev = 'num';
                continue;
            }
            if ($c === 'x') {
                if ($prev === 'num' || $prev === 'x' || $prev === 'rp') {
                    $tokens[] = ['op', '*'];
                }
                $tokens[] = ['x', 0.0];
                $i++;
                $prev = 'x';
                continue;
            }
            if ($c === '(') {
                if ($prev === 'num' || $prev === 'x' || $prev === 'rp') {
                    $tokens[] = ['op', '*'];
                }
                $tokens[] = ['lp', 0.0];
                $i++;
                $prev = 'lp';
                continue;
            }
            if ($c === ')') {
                $tokens[] = ['rp', 0.0];
                $i++;
                $prev = 'rp';
                continue;
            }
            if (strpos('+-*/^', $c) !== false) {
                $tokens[] = ['op', $c];
                $i++;
                $prev = 'op';
                continue;
            }
            return null;
        }
        return $tokens;
    }

    /** @param list<array{0:string,1:mixed}> $t */
    private static function mathParseExpr(array $t, int &$i, float $x): ?float
    {
        $v = self::mathParseTerm($t, $i, $x);
        if ($v === null) {
            return null;
        }
        while (isset($t[$i]) && $t[$i][0] === 'op' && ($t[$i][1] === '+' || $t[$i][1] === '-')) {
            $op = $t[$i][1];
            $i++;
            $r = self::mathParseTerm($t, $i, $x);
            if ($r === null) {
                return null;
            }
            $v = $op === '+' ? $v + $r : $v - $r;
        }
        return $v;
    }

    /** @param list<array{0:string,1:mixed}> $t */
    private static function mathParseTerm(array $t, int &$i, float $x): ?float
    {
        $v = self::mathParseUnary($t, $i, $x);
        if ($v === null) {
            return null;
        }
        while (isset($t[$i]) && $t[$i][0] === 'op' && ($t[$i][1] === '*' || $t[$i][1] === '/')) {
            $op = $t[$i][1];
            $i++;
            $r = self::mathParseUnary($t, $i, $x);
            if ($r === null) {
                return null;
            }
            if ($op === '/') {
                if (abs($r) < 1e-12) {
                    return null;
                }
                $v /= $r;
            } else {
                $v *= $r;
            }
        }
        return $v;
    }

    /** @param list<array{0:string,1:mixed}> $t */
    private static function mathParseUnary(array $t, int &$i, float $x): ?float
    {
        if (isset($t[$i]) && $t[$i][0] === 'op' && ($t[$i][1] === '-' || $t[$i][1] === '+')) {
            $op = $t[$i][1];
            $i++;
            $v = self::mathParseUnary($t, $i, $x);
            if ($v === null) {
                return null;
            }
            return $op === '-' ? -$v : $v;
        }
        $base = self::mathParsePrimary($t, $i, $x);
        if ($base === null) {
            return null;
        }
        if (isset($t[$i]) && $t[$i][0] === 'op' && $t[$i][1] === '^') {
            $i++;
            $exp = self::mathParseUnary($t, $i, $x);
            if ($exp === null) {
                return null;
            }
            if ($base < 0 && abs($exp - round($exp)) > 1e-9) {
                return null;
            }
            if ($base == 0.0 && $exp < 0) {
                return null;
            }
            $pow = $base ** $exp;
            return is_finite((float) $pow) ? (float) $pow : null;
        }
        return $base;
    }

    /** @param list<array{0:string,1:mixed}> $t */
    private static function mathParsePrimary(array $t, int &$i, float $x): ?float
    {
        if (!isset($t[$i])) {
            return null;
        }
        [$kind, $val] = $t[$i];
        if ($kind === 'num') {
            $i++;
            return (float) $val;
        }
        if ($kind === 'x') {
            $i++;
            return $x;
        }
        if ($kind === 'lp') {
            $i++;
            $v = self::mathParseExpr($t, $i, $x);
            if ($v === null || !isset($t[$i]) || $t[$i][0] !== 'rp') {
                return null;
            }
            $i++;
            return $v;
        }
        return null;
    }

    private static function evalMath(string $expr, float $x): ?float
    {
        $s = self::normalizeMath($expr);
        if ($s === '' || strlen($s) > 200) {
            return null;
        }
        $tokens = self::mathTokens($s);
        if ($tokens === null || $tokens === []) {
            return null;
        }
        $i = 0;
        $value = self::mathParseExpr($tokens, $i, $x);
        if ($value === null || $i !== count($tokens) || !is_finite($value)) {
            return null;
        }
        return $value;
    }

    public static function mathEquivalent(string $a, string $b): bool
    {
        if (self::normalizeMath($a) === self::normalizeMath($b)) {
            return true;
        }
        $samples = [0.37, 1.23, -0.71, 2.19, 3.41, -1.87, 4.73];
        $compared = 0;
        foreach ($samples as $sample) {
            $va = self::evalMath($a, $sample);
            if ($va === null) {
                return false;
            }
            $vb = self::evalMath($b, $sample);
            if ($vb === null) {
                continue;
            }
            $compared++;
            if (abs($va - $vb) > 1e-6 * max(1.0, abs($va), abs($vb))) {
                return false;
            }
        }
        return $compared > 0;
    }

    /* ------------------------------------------------------------------
     * Grafikon ellenőrzés
     * ---------------------------------------------------------------- */

    private static function lagrange(array $pts, float $x): ?float
    {
        $n = count($pts);
        $sum = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $term = (float) $pts[$i]['y'];
            for ($j = 0; $j < $n; $j++) {
                if ($i === $j) {
                    continue;
                }
                $den = (float) $pts[$i]['x'] - (float) $pts[$j]['x'];
                if (abs($den) < 1e-9) {
                    return null;
                }
                $term *= ($x - (float) $pts[$j]['x']) / $den;
            }
            $sum += $term;
        }
        return is_finite($sum) ? $sum : null;
    }

    public static function isGraphCorrect(array $meta, mixed $selected): bool
    {
        if (!is_array($selected) || !isset($selected['points']) || !is_array($selected['points'])) {
            return false;
        }
        $given = [];
        foreach ($selected['points'] as $p) {
            if (is_array($p) && isset($p['x'], $p['y'])) {
                $given[] = ['x' => (float) $p['x'], 'y' => (float) $p['y']];
            }
        }
        $type = (string) ($meta['graph_type'] ?? 'point');
        $cp = [];
        foreach ((array) ($meta['correct_points'] ?? []) as $p) {
            if (is_array($p) && isset($p['x'], $p['y'])) {
                $cp[] = ['x' => (float) $p['x'], 'y' => (float) $p['y']];
            }
        }
        if ($type === 'point') {
            if (count($given) !== 1) {
                return false;
            }
            foreach ($cp as $c) {
                if (abs($given[0]['x'] - $c['x']) <= 0.25 && abs($given[0]['y'] - $c['y']) <= 0.25) {
                    return true;
                }
            }
            return false;
        }
        if ($type === 'linear') {
            if (count($given) !== 2 || count($cp) !== 2) {
                return false;
            }
            if (abs($given[0]['x'] - $given[1]['x']) < 1e-9 && abs($given[0]['y'] - $given[1]['y']) < 1e-9) {
                return false;
            }
            $dx = $cp[1]['x'] - $cp[0]['x'];
            $dy = $cp[1]['y'] - $cp[0]['y'];
            $len = sqrt($dx * $dx + $dy * $dy);
            if ($len < 1e-9) {
                return false;
            }
            foreach ($given as $g) {
                $dist = abs(($g['x'] - $cp[0]['x']) * $dy - ($g['y'] - $cp[0]['y']) * $dx) / $len;
                if ($dist > 0.3) {
                    return false;
                }
            }
            return true;
        }
        if ($type === 'quadratic') {
            if (count($given) !== 3 || count($cp) !== 3) {
                return false;
            }
            $xs = array_map(static fn (array $p): float => $p['x'], $given);
            if (count(array_unique($xs)) !== 3) {
                return false;
            }
            foreach ($given as $g) {
                $y = self::lagrange($cp, $g['x']);
                if ($y === null || abs($g['y'] - $y) > 0.35) {
                    return false;
                }
            }
            return true;
        }
        if ($type === 'exponential') {
            if (count($given) !== 2 || count($cp) !== 2) {
                return false;
            }
            $x1 = $cp[0]['x'];
            $y1 = $cp[0]['y'];
            $x2 = $cp[1]['x'];
            $y2 = $cp[1]['y'];
            if (abs($x1 - $x2) < 1e-9 || $y1 <= 0 || $y2 <= 0) {
                return false;
            }
            $b = pow($y2 / $y1, 1.0 / ($x2 - $x1));
            if (!is_finite($b) || $b <= 0) {
                return false;
            }
            $a = $y1 / pow($b, $x1);
            if (abs($given[0]['x'] - $given[1]['x']) < 1e-9) {
                return false;
            }
            foreach ($given as $g) {
                $expect = $a * pow($b, $g['x']);
                $tol = max(0.35, 0.05 * abs($expect));
                if (abs($g['y'] - $expect) > $tol) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    /**
     * Beszélgetőtábla állapota egy játékos nézőpontjából.
     *
     * @param array<string, mixed> $meta
     * @return array<string, mixed>
     */
    public static function discussionBoard(PDO $db, int $sessionId, int $questionId, int $participantId, array $meta): array
    {
        $settings = [
            'allow_comments' => !array_key_exists('allow_comments', $meta) || !empty($meta['allow_comments']),
            'allow_multiple_posts' => !array_key_exists('allow_multiple_posts', $meta) || !empty($meta['allow_multiple_posts']),
        ];
        $stmt = $db->prepare(
            'SELECT dp.id, dp.body, dp.participant_id, dp.created_at, p.nickname, p.avatar,
                    COALESCE(dl.likes, 0) AS likes,
                    COALESCE(dl.liked_by_me, 0) AS liked_by_me
             FROM discussion_posts dp
             JOIN participants p ON p.id = dp.participant_id
             LEFT JOIN (
                 SELECT l.post_id, COUNT(*) AS likes, SUM(l.participant_id = ?) AS liked_by_me
                 FROM discussion_likes l
                 JOIN discussion_posts p2 ON p2.id = l.post_id
                 WHERE p2.session_id = ? AND p2.question_id = ?
                 GROUP BY l.post_id
             ) dl ON dl.post_id = dp.id
             WHERE dp.session_id = ? AND dp.question_id = ?
             ORDER BY dp.created_at ASC, dp.id ASC'
        );
        $stmt->execute([$participantId, $sessionId, $questionId, $sessionId, $questionId]);
        $posts = [];
        $myCount = 0;
        foreach ($stmt->fetchAll() as $row) {
            $pid = (int) $row['id'];
            $isMine = (int) $row['participant_id'] === $participantId;
            if ($isMine) {
                $myCount++;
            }
            $posts[$pid] = [
                'id' => $pid,
                'nickname' => (string) $row['nickname'],
                'avatar' => (string) $row['avatar'],
                'body' => (string) $row['body'],
                'created_at' => iso_utc((string) $row['created_at']),
                'likes' => (int) $row['likes'],
                'liked_by_me' => ((int) $row['liked_by_me'] > 0),
                'is_mine' => $isMine,
                'comments' => [],
            ];
        }
        if ($posts !== []) {
            $ids = array_keys($posts);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $cs = $db->prepare(
                "SELECT dc.id, dc.post_id, dc.body, dc.created_at, p.nickname, p.avatar
                 FROM discussion_comments dc
                 JOIN participants p ON p.id = dc.participant_id
                 WHERE dc.post_id IN ($ph)
                 ORDER BY dc.created_at ASC, dc.id ASC"
            );
            $cs->execute($ids);
            foreach ($cs->fetchAll() as $c) {
                $pid = (int) $c['post_id'];
                if (isset($posts[$pid])) {
                    $posts[$pid]['comments'][] = [
                        'id' => (int) $c['id'],
                        'nickname' => (string) $c['nickname'],
                        'avatar' => (string) $c['avatar'],
                        'body' => (string) $c['body'],
                        'created_at' => iso_utc((string) $c['created_at']),
                    ];
                }
            }
        }
        return $settings + [
            'can_post' => $settings['allow_multiple_posts'] || $myCount === 0,
            'my_post_count' => $myCount,
            'total_posts' => count($posts),
            'posts' => array_values($posts),
        ];
    }
}
