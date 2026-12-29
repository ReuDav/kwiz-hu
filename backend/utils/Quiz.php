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
        'slide',
        'math_response',
        'graphing',
        'hot_text',
        'categorize',
        'drop_down',
        'labeling',
        'discussion_board',
        'multi_part',
    ];

    /** Kérdéskép megjelenítési stílusok (object-fit). */
    public const MEDIA_STYLES = ['contain', 'cover', 'fill', 'scale-down'];

    /** Régi kliens kulcsok -> új típusnevek. */
    public const LEGACY_TYPES = [
        'single_choice' => 'multiple_choice',
        'fill_blank' => 'fill_in_the_blank',
    ];

    /** Típusok, amelyeknél nincs automatikus jó/rossz értékelés. */
    public const UNSCORED_TYPES = ['poll', 'open_ended', 'draw', 'slide', 'discussion_board'];

    /** Típusok, amelyeket a hoszt utólag pontoz. */
    public const MANUAL_TYPES = ['open_ended', 'draw'];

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
        'slide' => 'Információs dia',
        'math_response' => 'Matematikai válasz',
        'graphing' => 'Grafikon rajzolása',
        'hot_text' => 'Szövegkiemelés (Hot text)',
        'categorize' => 'Kategorizálás',
        'drop_down' => 'Lenyíló választás',
        'labeling' => 'Kép feliratozása',
        'discussion_board' => 'Beszélgetőtábla',
        'multi_part' => 'Többrészes kérdés',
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

        $text = clean_text((string) ($q['question_text'] ?? ''), 6000);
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
		if ($type !== 'discussion_board' && ($timeLimit < 5 || $timeLimit > 900)) {
			throw new InvalidArgumentException("Kérdés #{$number}: az időlimit 5 és 900 másodperc között lehet.");
		}

        $points = (int) ($q['points'] ?? 1000);
        if ($points < 0 || $points > 10000) {
            throw new InvalidArgumentException("Kérdés #{$number}: a pontszám 0 és 10000 között lehet.");
        }

        $explanation = trim((string) ($q['explanation'] ?? ''));
        $explanation = $explanation === '' ? null : clean_text($explanation, 4000);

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
            $opt = clean_text((string) $opt, 2000);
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
            case 'slide':
                $options = [];
                $correct = [];
                if ($type === 'slide') {
                    $points = 0;
                }
                if ($type === 'draw') {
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
                        $val = clean_text((string) $entry, 2000);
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
                $template = clean_text((string) ($rawMeta['template'] ?? $text), 6000);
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

            case 'hot_text':
                if (count($options) < 2 || count($options) > 20) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 20 közötti szövegrész szükséges a szövegkiemeléshez.");
                }
                $indexes = [];
                foreach ($rawCorrect as $idx) {
                    if (is_int($idx) || (is_string($idx) && ctype_digit($idx))) {
                        $indexes[] = (int) $idx;
                    }
                }
                $indexes = array_values(array_unique($indexes));
                sort($indexes);
                if (count($indexes) < 1) {
                    throw new InvalidArgumentException("Kérdés #{$number}: jelölj meg legalább egy helyes szövegrészt.");
                }
                foreach ($indexes as $idx) {
                    if ($idx < 0 || $idx >= count($options)) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a helyes válasz indexe tartományon kívül van.");
                    }
                }
                $correct = $indexes;
                $metadata = ['partial_scoring' => !array_key_exists('partial_scoring', $rawMeta) || !empty($rawMeta['partial_scoring'])];
                break;

            case 'math_response':
                $options = [];
                $allAccepted = array_merge($rawCorrect, is_array($rawMeta['accepted_answers'] ?? null) ? $rawMeta['accepted_answers'] : []);
                foreach ($allAccepted as $ans) {
                    if (is_int($ans) || is_float($ans)) {
                        $ans = (string) $ans;
                    }
                    if (!is_string($ans)) {
                        continue;
                    }
                    $ans = trim($ans);
                    if ($ans !== '' && mb_strlen($ans) <= 200 && !in_array($ans, $correct, true)) {
                        $correct[] = $ans;
                    }
                }
                if (count($correct) === 0) {
                    throw new InvalidArgumentException("Kérdés #{$number}: adj meg legalább egy helyes matematikai választ.");
                }
                $correct = array_slice($correct, 0, 10);
                $metadata = ['equivalence' => !array_key_exists('equivalence', $rawMeta) || !empty($rawMeta['equivalence'])];
                break;

            case 'graphing':
                $graphType = strtolower(trim((string) ($rawMeta['graph_type'] ?? 'point')));
                if (!in_array($graphType, ['point', 'linear', 'quadratic', 'exponential'], true)) {
                    $graphType = 'point';
                }
                $range = (int) ($rawMeta['range'] ?? 10);
                $range = in_array($range, [10, 20], true) ? $range : 10;
                $rawPoints = $rawMeta['correct_points'] ?? $rawCorrect;
                $graphPoints = [];
                if (is_array($rawPoints)) {
                    foreach ($rawPoints as $pt) {
                        if (!is_array($pt) || !isset($pt['x'], $pt['y'])) {
                            continue;
                        }
                        $px = (float) $pt['x'];
                        $py = (float) $pt['y'];
                        if (!is_finite($px) || !is_finite($py) || abs($px) > $range || abs($py) > $range) {
                            continue;
                        }
                        $graphPoints[] = ['x' => round($px, 2), 'y' => round($py, 2)];
                    }
                }
                $need = match ($graphType) {
                    'point' => 1,
                    'linear' => 2,
                    'quadratic' => 3,
                    'exponential' => 2,
                };
                if ($graphType === 'point') {
                    if (count($graphPoints) < 1) {
                        throw new InvalidArgumentException("Kérdés #{$number}: adj meg legalább egy helyes pontot (x, y).");
                    }
                    $graphPoints = array_slice($graphPoints, 0, 5);
                } else {
                    if (count($graphPoints) !== $need) {
                        throw new InvalidArgumentException("Kérdés #{$number}: ehhez a grafikon típushoz pontosan {$need} helyes pont kell.");
                    }
                    if ($graphType === 'linear') {
                        if (abs($graphPoints[0]['x'] - $graphPoints[1]['x']) < 1e-9 && abs($graphPoints[0]['y'] - $graphPoints[1]['y']) < 1e-9) {
                            throw new InvalidArgumentException("Kérdés #{$number}: a két pont nem lehet azonos.");
                        }
                    }
                    if ($graphType === 'quadratic' || $graphType === 'exponential') {
                        if (abs($graphPoints[0]['x'] - $graphPoints[1]['x']) < 1e-9 || ($graphType === 'quadratic' && (abs($graphPoints[0]['x'] - $graphPoints[2]['x']) < 1e-9 || abs($graphPoints[1]['x'] - $graphPoints[2]['x']) < 1e-9))) {
                            throw new InvalidArgumentException("Kérdés #{$number}: a pontok x értéke különböző legyen.");
                        }
                    }
                    if ($graphType === 'exponential' && ($graphPoints[0]['y'] <= 0 || $graphPoints[1]['y'] <= 0)) {
                        throw new InvalidArgumentException("Kérdés #{$number}: exponenciális grafikonhoz a pontok y értéke legyen pozitív.");
                    }
                }
                $options = [];
                $correct = [];
                $metadata = ['graph_type' => $graphType, 'range' => $range, 'correct_points' => array_values($graphPoints)];
                break;

            case 'categorize':
                $rawGroups = $rawMeta['groups'] ?? [];
                $groupNames = [];
                if (is_array($rawGroups)) {
                    foreach ($rawGroups as $g) {
                        $g = clean_text((string) (is_array($g) ? ($g['name'] ?? '') : $g), 100);
                        if ($g !== '' && !in_array($g, $groupNames, true)) {
                            $groupNames[] = $g;
                        }
                    }
                }
                if (count($groupNames) < 2 || count($groupNames) > 4) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 4 közötti csoport szükséges.");
                }
                $rawItems = $rawMeta['items'] ?? [];
                $items = [];
                $assign = [];
                $counts = array_fill(0, count($groupNames), 0);
                $seenItems = [];
                if (is_array($rawItems)) {
                    foreach ($rawItems as $it) {
                        if (!is_array($it)) {
                            continue;
                        }
                        $t = clean_text((string) ($it['text'] ?? ''), 300);
                        $g = $it['group'] ?? -1;
                        if (!is_int($g) && !(is_string($g) && ctype_digit($g))) {
                            continue;
                        }
                        $g = (int) $g;
                        if ($t === '' || $g < 0 || $g >= count($groupNames)) {
                            continue;
                        }
                        $key = mb_strtolower($t);
                        if (isset($seenItems[$key])) {
                            continue;
                        }
                        $seenItems[$key] = true;
                        $items[] = ['text' => $t, 'group' => $g];
                        $assign[] = $g;
                        $counts[$g]++;
                    }
                }
                if (count($items) < 2 || count($items) > 20) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 20 közötti elem szükséges a kategorizáláshoz.");
                }
                foreach ($counts as $c) {
                    if ($c < 1) {
                        throw new InvalidArgumentException("Kérdés #{$number}: minden csoportba kell legalább egy elem.");
                    }
                }
                $options = array_column($items, 'text');
                $correct = $assign;
                $metadata = [
                    'groups' => $groupNames,
                    'items' => $items,
                    'partial_scoring' => !array_key_exists('partial_scoring', $rawMeta) || !empty($rawMeta['partial_scoring']),
                ];
                break;

            case 'drop_down':
                $template = clean_text((string) ($rawMeta['template'] ?? $text), 6000);
                if ($template === '' || mb_strpos($template, '___') === false) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a sablon szövegben legalább egy ___ hely kell.");
                }
                $blankCount = mb_substr_count($template, '___');
                if ($blankCount > 10) {
                    throw new InvalidArgumentException("Kérdés #{$number}: legfeljebb 10 üres hely lehet.");
                }
                $rawBlanks = $rawMeta['dropdown_blanks'] ?? [];
                $ddBlanks = [];
                for ($i = 0; $i < $blankCount; $i++) {
                    $entry = is_array($rawBlanks) ? ($rawBlanks[$i] ?? []) : [];
                    if (!is_array($entry)) {
                        $entry = [];
                    }
                    $opts = [];
                    foreach ((array) ($entry['options'] ?? []) as $o) {
                        $o = clean_text((string) $o, 200);
                        if ($o !== '' && !in_array($o, $opts, true)) {
                            $opts[] = $o;
                        }
                    }
                    $acc = [];
                    foreach ((array) ($entry['accepted'] ?? []) as $a) {
                        $a = clean_text((string) $a, 200);
                        if ($a !== '' && !in_array($a, $acc, true)) {
                            $acc[] = $a;
                        }
                    }
                    if (count($opts) < 2) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a(z) " . ($i + 1) . '. helyhez legalább 2 opció kell.');
                    }
                    if ($acc === []) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a(z) " . ($i + 1) . '. helyhez jelölj meg helyes választ.');
                    }
                    foreach ($acc as $a) {
                        $found = false;
                        foreach ($opts as $o) {
                            if (mb_strtolower($o) === mb_strtolower($a)) {
                                $found = true;
                                break;
                            }
                        }
                        if (!$found) {
                            $opts[] = $a;
                        }
                    }
                    $ddBlanks[] = ['options' => array_values($opts), 'accepted' => array_values($acc)];
                }
                $allOpts = [];
                foreach ($ddBlanks as $b) {
                    foreach ($b['options'] as $o) {
                        if (!in_array($o, $allOpts, true)) {
                            $allOpts[] = $o;
                        }
                    }
                }
                $options = $allOpts;
                $correct = [];
                $metadata = ['template' => $template, 'dropdown_blanks' => $ddBlanks];
                break;

            case 'labeling':
                $imageUrl = trim((string) ($rawMeta['image_url'] ?? ($mediaUrl ?? '')));
                if ($imageUrl === '' || mb_strlen($imageUrl) > 500 || !preg_match('#^https?://#i', $imageUrl)) {
                    throw new InvalidArgumentException("Kérdés #{$number}: a kép feliratozásához adj meg egy http(s) kép URL-t.");
                }
                $rawLabels = $rawMeta['labels'] ?? [];
                $labels = [];
                $seenLabels = [];
                if (is_array($rawLabels)) {
                    foreach ($rawLabels as $l) {
                        if (!is_array($l)) {
                            continue;
                        }
                        $t = clean_text((string) ($l['text'] ?? ''), 100);
                        $lx = (float) ($l['x'] ?? -1);
                        $ly = (float) ($l['y'] ?? -1);
                        if ($t === '' || $lx < 0 || $lx > 100 || $ly < 0 || $ly > 100) {
                            continue;
                        }
                        $key = mb_strtolower($t);
                        if (isset($seenLabels[$key])) {
                            continue;
                        }
                        $seenLabels[$key] = true;
                        $labels[] = ['text' => $t, 'x' => round($lx, 2), 'y' => round($ly, 2)];
                    }
                }
                if (count($labels) < 2 || count($labels) > 10) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 10 közötti címke szükséges.");
                }
                $extra = [];
                foreach ((array) ($rawMeta['extra_choices'] ?? []) as $ch) {
                    $ch = clean_text((string) $ch, 100);
                    if ($ch === '') {
                        continue;
                    }
                    $key = mb_strtolower($ch);
                    if (!isset($seenLabels[$key])) {
                        $seenLabels[$key] = true;
                        $extra[] = $ch;
                    }
                }
                $options = array_merge(array_column($labels, 'text'), $extra);
                $correct = [];
                $metadata = ['image_url' => $imageUrl, 'labels' => $labels, 'extra_choices' => $extra];
                break;

            			case 'discussion_board':
				$options = [];
				$correct = [];
				$points = 0;
				$timeLimit = 0;
				$metadata = [
                    'allow_comments' => !array_key_exists('allow_comments', $rawMeta) || !empty($rawMeta['allow_comments']),
                    'allow_multiple_posts' => !array_key_exists('allow_multiple_posts', $rawMeta) || !empty($rawMeta['allow_multiple_posts']),
                ];
                break;

            case 'multi_part':
                $rawParts = $rawMeta['parts'] ?? [];
                if (!is_array($rawParts) || count($rawParts) < 2 || count($rawParts) > 5) {
                    throw new InvalidArgumentException("Kérdés #{$number}: 2 és 5 közötti rész szükséges a többrészes kérdéshez.");
                }
                $allowedPartTypes = ['multiple_choice', 'multiple_select', 'true_false', 'fill_in_the_blank', 'math_response'];
                $parts = [];
                foreach (array_values($rawParts) as $pi => $rp) {
                    if (!is_array($rp)) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a(z) " . ($pi + 1) . '. rész hibás.');
                    }
                    $ptype = self::canonicalType($rp['type'] ?? 'multiple_choice');
                    if ($ptype === null || !in_array($ptype, $allowedPartTypes, true)) {
                        throw new InvalidArgumentException("Kérdés #{$number}: a(z) " . ($pi + 1) . '. rész típusa nem támogatott.');
                    }
                    $partInput = [
                        'type' => $ptype,
                        'question_text' => $rp['question_text'] ?? '',
                        'options' => $rp['options'] ?? [],
                        'correct_answers' => $rp['correct_answers'] ?? [],
                        'metadata' => is_array($rp['metadata'] ?? null) ? $rp['metadata'] : [],
                        'time_limit' => 20,
                        'points' => 100,
                    ];
                    try {
                        $n = self::normalizeQuestion($partInput, 1);
                    } catch (InvalidArgumentException $e) {
                        throw new InvalidArgumentException("Kérdés #{$number}, " . ($pi + 1) . '. rész: ' . preg_replace('/^Kérdés #1: /', '', $e->getMessage()));
                    }
                    $parts[] = [
                        'type' => $n['type'],
                        'question_text' => $n['question_text'],
                        'options' => $n['options'],
                        'correct_answers' => $n['correct_answers'],
                        'metadata' => $n['metadata'],
                    ];
                }
                $scoring = (string) ($rawMeta['scoring'] ?? 'separate');
                if (!in_array($scoring, ['separate', 'sequential', 'all_or_nothing'], true)) {
                    $scoring = 'separate';
                }
                $options = [];
                $correct = [];
                $metadata = ['scoring' => $scoring, 'parts' => $parts];
                break;
        }

        $mediaStyle = strtolower(trim((string) ($rawMeta['media_style'] ?? ($q['media_style'] ?? 'contain'))));
        if (!in_array($mediaStyle, self::MEDIA_STYLES, true)) {
            $mediaStyle = 'contain';
        }
        $metadata['media_style'] = $mediaStyle;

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
        $cacheKey = 'quiz_questions:' . $quizId . ':' . ($includeAnswers ? '1' : '0');
        return Cache::remember($cacheKey, 3600, static function () use ($db, $quizId, $includeAnswers): array {
            $stmt = $db->prepare('SELECT * FROM questions WHERE quiz_id = ? ORDER BY order_index ASC, id ASC');
            $stmt->execute([$quizId]);
            $questions = [];
            foreach ($stmt->fetchAll() as $row) {
                $questions[] = self::formatQuestion($row, $includeAnswers);
            }
            return $questions;
        });
    }

    /** Kvíz kérdéseinek és metaadatának cache-ének törlése (kvíz módosítás/törlés után). */
    public static function forget(int $quizId): void
    {
        Cache::delete('quiz_questions:' . $quizId . ':0');
        Cache::delete('quiz_questions:' . $quizId . ':1');
        Cache::delete('quiz_meta:' . $quizId);
    }

    /** Kvízlista cache-ének törlése (kérdésbank/listák módosítás után). */
    public static function forgetQuizLists(?int $userId = null): void
    {
        Cache::delete('quiz_list:public');
        if ($userId !== null) {
            Cache::delete('quiz_list:mine:' . $userId);
        }
    }

    /** Munkamenet statikus beállításainak cache-ének törlése (módosítás után). */
    public static function forgetSessionSettings(int $sessionId): void
    {
        Cache::delete('session_settings:' . $sessionId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findQuiz(PDO $db, int $quizId, bool $includeAnswers = true): ?array
    {
        $meta = Cache::get('quiz_meta:' . $quizId);
        if (!is_array($meta)) {
            $stmt = $db->prepare('SELECT q.*, u.name AS creator_name FROM quizzes q JOIN users u ON u.id = q.creator_id WHERE q.id = ? LIMIT 1');
            $stmt->execute([$quizId]);
            $found = $stmt->fetch();
            if (!is_array($found)) {
                return null;
            }
            $meta = $found;
            Cache::set('quiz_meta:' . $quizId, $meta, 3600);
        }
        $row = $meta;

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
     * Munkamenet nyers beállításai (settings_json).
     *
     * @return array<string, mixed>
     */
    public static function sessionSettings(PDO $db, int $sessionId): array
    {
        return Cache::remember('session_settings:' . $sessionId, 300, static function () use ($db, $sessionId): array {
            $stmt = $db->prepare('SELECT settings_json FROM sessions WHERE id = ? LIMIT 1');
            $stmt->execute([$sessionId]);
            $raw = $stmt->fetchColumn();
            $settings = json_decode((string) ($raw !== false ? $raw : '{}'), true);
            return is_array($settings) ? $settings : [];
        });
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
            'opens_at' => isset($row['opens_at']) && $row['opens_at'] !== null ? iso_utc((string) $row['opens_at']) : null,
            'paused_at' => iso_utc($row['paused_at'] !== null ? (string) ($row['paused_at'] ?? '') : null),
            'revealed_at' => iso_utc($row['revealed_at'] !== null ? (string) ($row['revealed_at'] ?? '') : null),
            'settings' => [
                'game_style' => (string) ($settings['game_style'] ?? 'classic'),
                'show_correct_after' => (bool) ($settings['show_correct_after'] ?? true),
                'powerups' => (bool) ($settings['powerups'] ?? true),
                'shuffle_questions' => (bool) ($settings['shuffle_questions'] ?? false),
                'retry_count' => max(0, (int) ($settings['retry_count'] ?? 0)),
                'own_class' => (bool) ($settings['own_class'] ?? false),
            ],
            'expires_at' => iso_utc($row['expires_at'] !== null ? (string) $row['expires_at'] : null),
            'created_at' => iso_utc((string) $row['created_at']),
        ];
    }
}
