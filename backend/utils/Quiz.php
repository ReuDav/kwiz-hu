<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Kvíz és kérdés validálás, normalizálás, formázás.
 */
final class Quiz
{
    public const TYPES = [
        'multiple_choice',
        'multiple_select',
        'true_false',
        'fill_in_the_blank',
        'open_ended',
        'poll',
        'reorder',
        'match',
        'drag_and_drop',
        'hotspot',
        'draw',
        'audio_response',
        'video_response',
        'slide',
    ];

    /** Régi kliens kulcsok -> új típusnevek. */
    public const LEGACY_TYPES = [
        'single_choice' => 'multiple_choice',
        'fill_blank' => 'fill_in_the_blank',
    ];

    /** Típusok, amelyeknél nincs automatikus jó/rossz értékelés. */
    public const UNSCORED_TYPES = ['poll', 'open_ended', 'draw', 'audio_response', 'video_response', 'slide'];

    /** Típusok, amelyeket a hoszt utólag pontoz. */
    public const MANUAL_TYPES = ['open_ended', 'draw', 'audio_response', 'video_response'];

    public const TYPE_LABELS = [
        'multiple_choice' => 'Egyszeres választás',
        'multiple_select' => 'Többszörös választás',
        'true_false' => 'Igaz / Hamis',
        'fill_in_the_blank' => 'Lyukas szöveg / Kiegészítés',
        'open_ended' => 'Nyitott kérdés',
        'poll' => 'Szavazás',
        'reorder' => 'Sorba rendezés',
        'match' => 'Párosítás',
        'drag_and_drop' => 'Húzd és ejtsd',
        'hotspot' => 'Képre kattintás',
        'draw' => 'Rajzolós válasz',
        'audio_response' => 'Hangválasz',
        'video_response' => 'Videóválasz',
        'slide' => 'Információs dia',
    ];

    public static function canonicalType(mixed $raw): ?string
    {
        $type = strtolower(trim((string) $raw));
        $type = self::LEGACY_TYPES[$type] ?? $type;
        return in_array($type, self::TYPES, true) ? $type : null;
    }

    /**
     * Beérkező kérdés validálása és adatbázis-ready formára hozása.
     *
     * @param array<string, mixed> $q
     * @return array<string, mixed>
     */
    public static function normalizeQuestion(array $q, int $number = 1): array
    {
        $rawType = $q['type'] ?? ($q['question_type'] ?? '');
        $type = self::canonicalType($rawType);
        if ($type === null) {
            throw new InvalidArgumentException("Kérdés #{$number}: érvénytelen kérdéstípus.");
        }

        $text = clean_text((string) ($q['question_text'] ?? ''), 2000);
        if ($text === '') {
            throw new InvalidArgumentException("Kérdés #{$number}: a kérdés szövege kötelező.");
        }

        $mediaUrl = trim((string) ($q['media_url'] ?? ''));
        if ($mediaUrl !== '') {
            if (mb_strlen($mediaUrl) > 500 || !preg_match('#^https?://#i', $mediaUrl)) {
                throw new InvalidArgumentException("Kérdés #{$number}: a kép URL csak http(s) címmel kezdődhet.");
            }
        } else {
            $mediaUrl = null;
        }

        $timeLimit = (int) ($q['time_limit'] ?? 20);
        if ($timeLimit < 5 || $timeLimit > 900) {
            throw new InvalidArgumentException("Kérdés #{$number}: az időlimit 5 és 900 másodperc között lehet.");
        }

        $points = (int) ($q['points'] ?? 1000);
        if ($points < 0 || $points > 10000) {
            throw new InvalidArgumentException("Kérdés #{$number}: a pontszám 0 és 10000 között lehet.");
        }

        $explanation = trim((string) ($q['explanation'] ?? ''));
        $explanation = $explanation === '' ? null : clean_text($explanation, 2000);

        $rawMeta = $q['metadata'] ?? ($q['metadata_json'] ?? []);
        if (is_string($rawMeta)) {
            $rawMeta = json_decode($rawMeta, true);
        }
        if (!is_array($rawMeta)) {
            $rawMeta = [];
        }

        // Opciók
        $rawOptions = $q['options'] ?? [];
        if (!is_array($rawOptions)) {
            throw new InvalidArgumentException("Kérdés #{$number}: hibás válaszopciók.");
        }
        $options = [];
        foreach ($rawOptions as $opt) {
            $opt = clean_text((string) $opt, 500);
            if ($opt !== '') {
                $options[] = $opt;
            }
        }

        // Helyes válaszok
        $rawCorrect = $q['correct_answers'] ?? [];
        if (!is_array($rawCorrect)) {
            throw new InvalidArgumentException("Kérdés #{$number}: hibás helyes válaszok.");
        }

        $correct = [];
        $metadata = [];

        switch ($type) {
            case 'multiple_choice':
            case 'true_false':
            case 'poll':
            case 'multiple_select':
                if ($type === 'true_false') {
                    if (count($options) === 0) {
                        $options = ['Igaz', 'Hamis'];
                    }
                    if (count($options) !== 2) {
                        throw new InvalidArgumentException("Kérdés #{$number}: az Igaz/Hamis kérdésnek pontosan 2 opciója lehet.");
                    }
                } else {
                    if (count($options) < 2 || count($options) > 6) {
                        throw new InvalidArgumentException("Kérdés #{$number}: 2 és 6 közötti válaszopció szükséges.");
                    }
                }

                if ($type === 'poll') {
                    $correct = [];
                    $points = 0;
                    break;
                }

                $indexes = [];
                foreach ($rawCorrect as $idx) {
                    if (is_int($idx) || (is_string($idx) && ctype_digit($idx))) {
                        $indexes[] = (int) $idx;
                    }
                }
                $indexes = array_values(array_unique($indexes));
                sort($indexes);
                foreach ($indexes as $idx) {
                    if ($idx < 0 || $idx >= count($options)) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a helyes válasz indexe tartományon kívül van.");
                    }
                }
                if ($type === 'multiple_choice' || $type === 'true_false') {
                    if (count($indexes) !== 1) {
                        throw new InvalidArgumentException("Kérdés #{$number}: pontosan egy helyes választ kell megjelölni.");
                    }
                } elseif (count($indexes) < 1) {
                    throw new InvalidArgumentException("Kérdés #{$number}: jelölj meg legalább egy helyes választ.");
                }
                $correct = $indexes;
                if ($type === 'multiple_select') {
                    $metadata = ['partial_scoring' => !empty($rawMeta['partial_scoring'])];
                }
                break;

            case 'fill_in_the_blank':
                $options = [];
                $allAccepted = array_merge($rawCorrect, is_array($rawMeta['accepted_answers'] ?? null) ? $rawMeta['accepted_answers'] : []);
                foreach ($allAccepted as $answer) {
                    $answer = clean_text((string) $answer, 300);
                    if ($answer !== '' && !in_array($answer, $correct, true)) {
                        $correct[] = $answer;
                    }
                }
                if (count($correct) === 0) {
                    throw new InvalidArgumentException("Kérdés #{$number}: adj meg legalább egy helyes választ.");
                }
                $correct = array_slice($correct, 0, 10);
                $metadata = [
                    'accepted_answers' => $correct,
                    'case_sensitive' => !empty($rawMeta['case_sensitive']),
                    'trim_whitespace' => !array_key_exists('trim_whitespace', $rawMeta) || !empty($rawMeta['trim_whitespace']),
                ];
                break;

            case 'open_ended':
            case 'draw':
            case 'audio_response':
            case 'video_response':
            case 'slide':
                $options = [];
                $correct = [];
                if ($type === 'slide') {
                    $points = 0;
                }
                if ($type === 'audio_response' || $type === 'video_response') {
                    $maxSeconds = (int) ($rawMeta['max_seconds'] ?? 30);
                    $metadata = ['max_seconds' => max(5, min(120, $maxSeconds))];
                } elseif ($type === 'draw') {
                    $metadata = [
                        'width' => max(300, min(1600, (int) ($rawMeta['width'] ?? 800))),
                        'height' => max(200, min(1200, (int) ($rawMeta['height'] ?? 500))),
                    ];
                }
                break;

            case 'reorder':
                $options = array_values(array_unique($options));
                if (count($options) < 2 || count($options) > 8) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 8 közötti elem szükséges a sorba rendezéshez.");
                }
                $requested = $rawMeta['correct_order'] ?? null;
                if (is_array($requested) && count($requested) === count($options)) {
                    $reordered = [];
                    foreach ($requested as $entry) {
                        $val = clean_text((string) $entry, 500);
                        if (!in_array($val, $options, true) || in_array($val, $reordered, true)) {
                            $reordered = [];
                            break;
                        }
                        $reordered[] = $val;
                    }
                    if (count($reordered) === count($options)) {
                        $options = $reordered;
                    }
                }
                $correct = $options;
                $metadata = ['correct_order' => $options];
                break;

            case 'match':
                $options = [];
                $pairs = [];
                $rawPairs = $rawMeta['pairs'] ?? [];
                if (!is_array($rawPairs)) {
                    $rawPairs = [];
                }
                foreach ($rawPairs as $pair) {
                    if (!is_array($pair)) {
                        continue;
                    }
                    $left = clean_text((string) ($pair['left'] ?? ''), 300);
                    $right = clean_text((string) ($pair['right'] ?? ''), 300);
                    if ($left !== '' && $right !== '') {
                        $pairs[] = ['left' => $left, 'right' => $right];
                    }
                }
                $lefts = array_column($pairs, 'left');
                $rights = array_column($pairs, 'right');
                if (count(array_unique($lefts)) !== count($pairs) || count(array_unique($rights)) !== count($pairs)) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a bal és jobb oldali elemek is egyediek legyenek.");
                }
                if (count($pairs) < 2 || count($pairs) > 8) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 8 közötti párosítás szükséges.");
                }
                $correct = [];
                $metadata = ['pairs' => $pairs];
                break;

            case 'drag_and_drop':
                $template = clean_text((string) ($rawMeta['template'] ?? $text), 2000);
                if ($template === '' || mb_strpos($template, '___') === false) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a sablon szövegben legalább egy ___ hely kell.");
                }
                $blankCount = mb_substr_count($template, '___');
                if ($blankCount > 10) {
                    throw new InvalidArgumentException("Kérdés #{$number}: legfeljebb 10 üres hely lehet.");
                }
                $rawBlanks = $rawMeta['blanks'] ?? [];
                if (!is_array($rawBlanks)) {
                    $rawBlanks = [];
                }
                $blanks = [];
                for ($i = 0; $i < $blankCount; $i++) {
                    $entry = $rawBlanks[$i] ?? [];
                    $accepted = [];
                    if (is_string($entry)) {
                        $entry = explode('|', $entry);
                    }
                    if (is_array($entry)) {
                        if (isset($entry['accepted']) && is_array($entry['accepted'])) {
                            $entry = $entry['accepted'];
                        }
                        foreach ($entry as $ans) {
                            $ans = clean_text((string) $ans, 200);
                            if ($ans !== '' && !in_array($ans, $accepted, true)) {
                                $accepted[] = $ans;
                            }
                        }
                    }
                    if ($accepted === []) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a(z) " . ($i + 1) . '. üres helyhez adj meg legalább egy elfogadott választ.');
                    }
                    $blanks[] = $accepted;
                }
                $choices = [];
                $rawChoices = $rawMeta['choices'] ?? [];
                if (is_array($rawChoices)) {
                    foreach ($rawChoices as $ch) {
                        $ch = clean_text((string) $ch, 200);
                        if ($ch !== '' && !in_array($ch, $choices, true)) {
                            $choices[] = $ch;
                        }
                    }
                }
                foreach ($blanks as $accepted) {
                    if (!in_array($accepted[0], $choices, true)) {
                        $choices[] = $accepted[0];
                    }
                }
                if (count($choices) < $blankCount) {
                    throw new InvalidArgumentException("Kérdés #{$number}: legalább annyi választható elem kell, ahány üres hely van.");
                }
                $options = $choices;
                $correct = [];
                $metadata = [
                    'template' => $template,
                    'blanks' => $blanks,
                    'choices' => $options,
                ];
                break;

            case 'hotspot':
                $options = [];
                $correct = [];
                $imageUrl = trim((string) ($rawMeta['image_url'] ?? ($mediaUrl ?? '')));
                if ($imageUrl === '' || mb_strlen($imageUrl) > 500 || !preg_match('#^https?://#i', $imageUrl)) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a hotspot kérdéshez adj meg egy http(s) kép URL-t.");
                }
                $zone = $rawMeta['target_zone'] ?? [];
                if (!is_array($zone)) {
                    $zone = [];
                }
                $zx = (float) ($zone['x'] ?? -1);
                $zy = (float) ($zone['y'] ?? -1);
                $zr = (float) ($zone['radius'] ?? 0);
                if ($zx < 0 || $zx > 100 || $zy < 0 || $zy > 100 || $zr <= 0 || $zr > 100) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a célzóna x, y (0-100) és radius (1-100) értéke hibás.");
                }
                $metadata = [
                    'image_url' => $imageUrl,
                    'target_zone' => ['x' => round($zx, 2), 'y' => round($zy, 2), 'radius' => round($zr, 2)],
                ];
                break;
        }

        return [
            'type' => $type,
            'question_text' => $text,
            'media_url' => $mediaUrl,
            'options' => array_values($options),
            'correct_answers' => array_values($correct),
            'time_limit' => $timeLimit,
            'points' => $points,
            'explanation' => $explanation,
            'metadata' => $metadata === [] ? new stdClass() : $metadata,
        ];
    }

    /**
     * DB sor -> API kérdés objektum.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function formatQuestion(array $row, bool $includeAnswers = true): array
    {
        $options = json_decode((string) ($row['options_json'] ?? '[]'), true);
        $options = is_array($options) ? array_values($options) : [];
        $correct = json_decode((string) ($row['correct_answers_json'] ?? '[]'), true);
        $correct = is_array($correct) ? array_values($correct) : [];
        $metadata = json_decode((string) ($row['metadata_json'] ?? '{}'), true);
        if (!is_array($metadata) || $metadata === []) {
            $metadata = new stdClass();
        }
        $type = self::canonicalType($row['question_type'] ?? ($row['type'] ?? '')) ?? 'multiple_choice';

        $question = [
            'id' => (int) $row['id'],
            'quiz_id' => (int) $row['quiz_id'],
            'order_index' => (int) $row['order_index'],
            'type' => $type,
            'question_type' => $type,
            'question_text' => (string) $row['question_text'],
            'media_url' => $row['media_url'] !== null ? (string) $row['media_url'] : null,
            'options' => $options,
            'metadata' => $metadata,
            'time_limit' => (int) $row['time_limit'],
            'points' => (int) $row['points'],
        ];

        if ($includeAnswers) {
            $question['correct_answers'] = $correct;
            $question['explanation'] = $row['explanation'] !== null ? (string) $row['explanation'] : null;
        }

        return $question;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function fetchQuestions(PDO $db, int $quizId, bool $includeAnswers = true): array
    {
        $stmt = $db->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index ASC, id ASC');
        $stmt->execute([$quizId]);
        $questions = [];
        foreach ($stmt->fetchAll() as $row) {
            $questions[] = self::formatQuestion($row, $includeAnswers);
        }
        return $questions;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findQuiz(PDO $db, int $quizId, bool $includeAnswers = true): ?array
    {
        $stmt = $db->prepare('SELECT q.*, u.name AS creator_name FROM quizzes q JOIN users u ON u.id = q.creator_id WHERE q.id = ? LIMIT 1');
        $stmt->execute([$quizId]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'creator_id' => (int) $row['creator_id'],
            'creator_name' => (string) $row['creator_name'],
            'title' => (string) $row['title'],
            'description' => $row['description'] !== null ? (string) $row['description'] : null,
            'category' => $row['category'] !== null ? (string) $row['category'] : null,
            'is_public' => (bool) $row['is_public'],
            'created_at' => iso_utc((string) $row['created_at']),
            'updated_at' => iso_utc((string) $row['updated_at']),
            'questions' => self::fetchQuestions($db, (int) $row['id'], $includeAnswers),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findSession(PDO $db, int $sessionId): ?array
    {
        $stmt = $db->prepare('SELECT * FROM sessions WHERE id = ? LIMIT 1');
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch();
        return is_array($row) ? self::formatSession($row) : null;
    }

    /**
     * DB sor -> API munkamenet objektum.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function formatSession(array $row): array
    {
        $settings = json_decode((string) ($row['settings_json'] ?? '{}'), true);
        if (!is_array($settings)) {
            $settings = [];
        }
        return [
            'id' => (int) $row['id'],
            'quiz_id' => (int) $row['quiz_id'],
            'host_id' => (int) $row['host_id'],
            'join_code' => (string) $row['join_code'],
            'mode' => (string) $row['mode'],
            'pace_type' => (string) $row['pace_type'],
            'status' => (string) $row['status'],
            'current_question_index' => (int) $row['current_question_index'],
            'question_started_at' => iso_utc($row['question_started_at'] !== null ? (string) $row['question_started_at'] : null),
            'paused_at' => iso_utc($row['paused_at'] !== null ? (string) ($row['paused_at'] ?? '') : null),
            'revealed_at' => iso_utc($row['revealed_at'] !== null ? (string) ($row['revealed_at'] ?? '') : null),
            'settings' => [
                'game_style' => (string) ($settings['game_style'] ?? 'classic'),
                'show_correct_after' => (bool) ($settings['show_correct_after'] ?? true),
                'powerups' => (bool) ($settings['powerups'] ?? true),
            ],
            'expires_at' => iso_utc($row['expires_at'] !== null ? (string) $row['expires_at'] : null),
            'created_at' => iso_utc((string) $row['created_at']),
        ];
    }
}
