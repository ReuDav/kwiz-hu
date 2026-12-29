<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$db = Database::pdo();
$sessionId = (int) Request::query('session_id', 0);
$participantId = (int) Request::query('participant_id', 0);
if ($sessionId <= 0) {
    Response::error('Hiányzó munkamenet azonosító.', 400);
}

$session = Quiz::findSession($db, $sessionId);
if ($session === null) {
    Response::error('A munkamenet nem található.', 404);
}
if ((int) $session['host_id'] !== (int) $user['id']) {
    Response::error('Nincs jogosultságod a riporthoz.', 403);
}

$report = Report::build($db, $session);
$questions = $report['questions'];
$players = $report['players'];

/** Fejléc cellák stílussal. */
function xl_header(array $cells): array
{
    $out = [];
    foreach ($cells as $c) {
        $out[] = ['v' => (string) $c, 's' => 1];
    }
    return $out;
}

/** Idő másodpercben, 2 tizedes pontossággal (szám cella). */
function xl_sec(?int $ms): mixed
{
    if ($ms === null) {
        return '–';
    }
    return ['v' => round($ms / 1000, 2), 's' => 2];
}

/** Válasz szöveges összefoglalása az Excelhez. */
function xl_answer_text(array $q, mixed $selected): string
{
    if ($selected === null) {
        return 'Nincs válasz';
    }
    $options = array_values((array) ($q['options'] ?? []));
    $type = (string) $q['type'];
    $opt = static function ($i) use ($options): string {
        return (string) ($options[(int) $i] ?? ('#' . ((int) $i + 1)));
    };
    switch ($type) {
        case 'multiple_choice':
        case 'true_false':
        case 'poll':
            if (is_array($selected)) {
                $selected = reset($selected);
            }
            return (is_int($selected) || (is_string($selected) && ctype_digit($selected))) ? $opt($selected) : (string) $selected;
        case 'multiple_select':
        case 'hot_text':
            return implode(', ', array_map(static fn ($i) => $opt($i), (array) $selected));
        case 'fill_in_the_blank':
        case 'open_ended':
        case 'math_response':
            return (string) $selected;
        case 'reorder':
        case 'match':
        case 'drag_and_drop':
        case 'drop_down':
        case 'labeling':
            return is_array($selected) ? implode(' | ', array_map('strval', $selected)) : (string) $selected;
        case 'hotspot':
            return is_array($selected) && isset($selected['x'], $selected['y'])
                ? round((float) $selected['x']) . '%, ' . round((float) $selected['y']) . '%'
                : '';
        case 'categorize':
            if (!is_array($selected)) {
                return '';
            }
            $groups = array_values((array) ($q['metadata']['groups'] ?? []));
            $items = array_values((array) ($q['metadata']['items'] ?? []));
            $parts = [];
            foreach ($selected as $i => $g) {
                $it = $items[$i] ?? '';
                $text = is_array($it) ? (string) ($it['text'] ?? '') : (string) $it;
                $parts[] = $text . ' → ' . (string) ($groups[(int) $g] ?? '?');
            }
            return implode('; ', $parts);
        case 'graphing':
            $pts = is_array($selected['points'] ?? null) ? $selected['points'] : [];
            return implode(', ', array_map(static fn ($p) => '(' . ($p['x'] ?? 0) . '; ' . ($p['y'] ?? 0) . ')', $pts));
        case 'draw':
            return 'Média válasz';
        case 'slide':
            return 'Dia megtekintve';
        case 'discussion_board':
            return 'Beszélgetőtábla';
        case 'multi_part':
            if (!is_array($selected)) {
                return '';
            }
            $meta = is_array($q['metadata'] ?? null) ? $q['metadata'] : [];
            $parts = array_values((array) ($meta['parts'] ?? []));
            $out = [];
            foreach ($selected as $i => $v) {
                $p = is_array($parts[$i] ?? null) ? $parts[$i] : [];
                $opts = array_values((array) ($p['options'] ?? []));
                $pt = (string) ($p['type'] ?? '');
                if ($pt === 'multiple_choice' || $pt === 'true_false') {
                    $txt = (string) ($opts[(int) $v] ?? '');
                } elseif ($pt === 'multiple_select') {
                    $txt = implode(', ', array_map(static fn ($x) => (string) ($opts[(int) $x] ?? ''), (array) $v));
                } else {
                    $txt = is_scalar($v) ? (string) $v : '';
                }
                $out[] = chr(65 + (int) $i) . ': ' . $txt;
            }
            return implode(' | ', $out);
    }
    if (is_array($selected)) {
        return implode(', ', array_map('strval', $selected));
    }
    return (string) $selected;
}

/** Helyes válasz szöveges összefoglalása az Excelhez. */
function xl_correct_text(array $q): string
{
    $type = (string) $q['type'];
    $options = array_values((array) ($q['options'] ?? []));
    $correct = array_values((array) ($q['correct_answers'] ?? []));
    $meta = is_array($q['metadata'] ?? null) ? $q['metadata'] : [];
    switch ($type) {
        case 'multiple_choice':
        case 'true_false':
        case 'multiple_select':
        case 'hot_text':
            return implode(', ', array_map(static fn ($i) => (string) ($options[(int) $i] ?? ''), $correct));
        case 'fill_in_the_blank':
        case 'math_response':
        case 'open_ended':
            return implode(' / ', array_map('strval', $correct));
        case 'reorder':
            return implode(' → ', array_map('strval', $correct));
        case 'match':
            $pairs = is_array($meta['pairs'] ?? null) ? $meta['pairs'] : [];
            return implode('; ', array_map(static fn ($p) => ($p['left'] ?? '') . ' → ' . ($p['right'] ?? ''), $pairs));
        case 'drag_and_drop':
            $blanks = is_array($meta['blanks'] ?? null) ? $meta['blanks'] : [];
            return implode(' | ', array_map(static fn ($b) => is_array($b) ? implode(' / ', $b) : (string) $b, $blanks));
        case 'categorize':
            $groups = array_values((array) ($meta['groups'] ?? []));
            $items = array_values((array) ($meta['items'] ?? []));
            $parts = [];
            foreach ($correct as $i => $g) {
                $it = $items[$i] ?? '';
                $text = is_array($it) ? (string) ($it['text'] ?? '') : (string) $it;
                $parts[] = $text . ' → ' . (string) ($groups[(int) $g] ?? '?');
            }
            return implode('; ', $parts);
        case 'drop_down':
            $blanks = is_array($meta['dropdown_blanks'] ?? null) ? $meta['dropdown_blanks'] : [];
            return implode(' | ', array_map(static fn ($b) => implode(' / ', (array) ($b['accepted'] ?? [])), $blanks));
        case 'labeling':
            $labels = is_array($meta['labels'] ?? null) ? $meta['labels'] : [];
            return implode('; ', array_map(static fn ($l) => (string) ($l['text'] ?? ''), $labels));
        case 'graphing':
            $pts = is_array($meta['correct_points'] ?? null) ? $meta['correct_points'] : [];
            return implode(', ', array_map(static fn ($p) => '(' . ($p['x'] ?? 0) . '; ' . ($p['y'] ?? 0) . ')', $pts));
        case 'hotspot':
            $z = is_array($meta['target_zone'] ?? null) ? $meta['target_zone'] : [];
            return isset($z['x'], $z['y'])
                ? 'x ' . $z['x'] . '%, y ' . $z['y'] . '%, r ' . ($z['radius'] ?? '') . '%'
                : '';
        case 'poll':
        case 'slide':
        case 'discussion_board':
            return '–';
        case 'draw':
            return 'Kézi értékelés';
        case 'multi_part':
            $parts = is_array($meta['parts'] ?? null) ? array_values($meta['parts']) : [];
            $out = [];
            foreach ($parts as $i => $p) {
                if (!is_array($p)) {
                    continue;
                }
                $pt = (string) ($p['type'] ?? '');
                $opts = array_values((array) ($p['options'] ?? []));
                $ca = array_values((array) ($p['correct_answers'] ?? []));
                if ($pt === 'multiple_choice' || $pt === 'true_false') {
                    $txt = (string) ($opts[(int) ($ca[0] ?? 0)] ?? '');
                } elseif ($pt === 'multiple_select') {
                    $txt = implode(', ', array_map(static fn ($x) => (string) ($opts[(int) $x] ?? ''), $ca));
                } else {
                    $txt = implode(' / ', array_map('strval', $ca));
                }
                $out[] = chr(65 + (int) $i) . ': ' . $txt;
            }
            return implode(' | ', $out);
        default:
            return implode(', ', array_map(static fn ($i) => (string) ($options[(int) $i] ?? (string) $i), $correct));
    }
}

/** Eredmény rövid felirata egy válaszhoz. */
function xl_result_label(array $q, ?array $cell): string
{
    if ($cell === null) {
        return 'Nincs válasz';
    }
    if ($cell['is_correct'] === null) {
        return match ((string) $q['type']) {
            'poll' => 'Szavazat',
            'slide' => 'Dia',
            'discussion_board' => 'Beszélgetőtábla',
            default => 'Nincs értékelve',
        };
    }
    return $cell['is_correct'] ? 'Helyes' : 'Rossz';
}

/** Eredmény szövege a játékos-kérdés mátrixhoz. */
function xl_cell_summary(array $q, ?array $cell): string
{
    if ($cell === null) {
        return '–';
    }
    $label = xl_result_label($q, $cell);
    if (!empty($cell['first_try_failed'])) {
        $label .= ' – nem elsőre';
    }
    return $cell['is_correct'] === null ? $label : $label . ' (' . (int) $cell['points'] . ' pont)';
}

if ($participantId > 0) {
    $player = null;
    foreach ($players as $pl) {
        if ((int) $pl['participant_id'] === $participantId) {
            $player = $pl;
            break;
        }
    }
    if ($player === null) {
        Response::error('A játékos nem található a riportban.', 404);
    }

    $rows = [];
    $rows[] = [['v' => 'Játékos', 's' => 1], ['v' => (string) $player['nickname'], 's' => 0]];
    $rows[] = ['Osztály', ($player['class_label'] ?? '') !== '' ? (string) $player['class_label'] : '–'];
    $rows[] = ['Kvíz', (string) $report['quiz']['title']];
    $rows[] = ['Munkamenet kód', (string) $session['join_code']];
    $rows[] = ['Helyezés', $player['rank'] . ' / ' . count($players)];
    $rows[] = ['Pontszám', (int) $player['score']];
    $rows[] = ['Pontosság (%)', (int) $player['accuracy']];
    $rows[] = ['Átlagos válaszidő (mp)', xl_sec($player['answered'] > 0 ? (int) $player['avg_time_ms'] : null)];
    $rows[] = [];
    $rows[] = xl_header(['Sorszám', 'Kérdés', 'Típus', 'A játékos válasza', 'Helyes válasz', 'Eredmény', 'Elsőre sikerült', 'Kísérletek', 'Pont', 'Idő (mp)']);

    foreach ($questions as $i => $q) {
        $cell = $player['cells']['q' . $q['id']] ?? null;
        $result = xl_result_label($q, $cell);
        $firstTry = '–';
        if ($cell !== null && $cell['is_correct'] !== null) {
            $firstTry = !empty($cell['first_try_failed']) ? 'Nem' : 'Igen';
        }
        $rows[] = [
            $i + 1,
            (string) $q['question_text'],
            (string) $q['type'],
            $cell === null ? '–' : xl_answer_text($q, $cell['selected']),
            xl_correct_text($q),
            $result,
            $firstTry,
            $cell === null ? '–' : (int) ($cell['attempt_count'] ?? 1),
            $cell === null ? '–' : (int) $cell['points'],
            xl_sec($cell === null ? null : (int) $cell['time_ms']),
        ];
    }

    $fileName = 'riport_session_' . $sessionId . '_jatekos_' . $participantId . '.xlsx';
    $file = Xlsx::build([
        [
            'name' => 'Játékos',
            'columns' => [9, 52, 22, 40, 40, 16, 14, 10, 10, 12],
            'rows' => $rows,
            'freeze' => false,
        ],
    ]);
} else {
    // Összesítő
    $summaryHeader = ['Helyezés', 'Név', 'Osztály', 'Pontszám', 'Pontosság (%)', 'Válaszok', 'Helyes', 'Átlag idő (mp)'];
    foreach ($questions as $i => $q) {
        $summaryHeader[] = 'K' . ($i + 1) . ': ' . mb_substr((string) $q['question_text'], 0, 30);
    }
    $summaryRows = [xl_header($summaryHeader)];
    foreach ($players as $pl) {
        $row = [
            (int) $pl['rank'],
            (string) $pl['nickname'],
            ($pl['class_label'] ?? '') !== '' ? (string) $pl['class_label'] : '–',
            (int) $pl['score'],
            (int) $pl['accuracy'],
            (int) $pl['answered'],
            (int) $pl['correct'],
            xl_sec($pl['answered'] > 0 ? (int) $pl['avg_time_ms'] : null),
        ];
        foreach ($questions as $q) {
            $row[] = xl_cell_summary($q, $pl['cells']['q' . $q['id']] ?? null);
        }
        $summaryRows[] = $row;
    }
    $summaryColumns = [10, 24, 12, 12, 14, 11, 10, 15];
    foreach ($questions as $_) {
        $summaryColumns[] = 28;
    }

    // Válaszidők másodpercben, 2 tizedes pontossággal
    $timeHeader = ['Név', 'Osztály'];
    foreach ($questions as $i => $q) {
        $timeHeader[] = 'K' . ($i + 1);
    }
    $timeHeader[] = 'Átlag (mp)';
    $timeRows = [xl_header($timeHeader)];
    foreach ($players as $pl) {
        $row = [(string) $pl['nickname'], ($pl['class_label'] ?? '') !== '' ? (string) $pl['class_label'] : '–'];
        foreach ($questions as $q) {
            $cell = $pl['cells']['q' . $q['id']] ?? null;
            $row[] = xl_sec($cell === null ? null : (int) $cell['time_ms']);
        }
        $row[] = xl_sec($pl['answered'] > 0 ? (int) $pl['avg_time_ms'] : null);
        $timeRows[] = $row;
    }
    $timeColumns = [24, 12];
    foreach ($questions as $_) {
        $timeColumns[] = 9;
    }
    $timeColumns[] = 12;

    // Kérdések
    $questionRows = [xl_header(['Sorszám', 'Kérdés', 'Típus', 'Helyes válasz', 'Válaszok', 'Helyes', 'Elsőre rossz', 'Pontosság (%)'])];
    foreach ($questions as $i => $q) {
        $questionRows[] = [
            $i + 1,
            (string) $q['question_text'],
            (string) $q['type'],
            xl_correct_text($q),
            (int) $q['answered'],
            (int) $q['correct'],
            (int) ($q['first_try_failed'] ?? 0),
            $q['accuracy'] === null ? '–' : (int) $q['accuracy'],
        ];
    }

    $fileName = 'riport_session_' . $sessionId . '_osszes.xlsx';
    $file = Xlsx::build([
        ['name' => 'Összesítő', 'columns' => $summaryColumns, 'rows' => $summaryRows],
        ['name' => 'Válaszidők', 'columns' => $timeColumns, 'rows' => $timeRows],
        ['name' => 'Kérdések', 'columns' => [9, 60, 22, 44, 10, 10, 14, 14], 'rows' => $questionRows],
    ]);
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $fileName . '"');
header('Cache-Control: no-store');
header('Content-Length: ' . strlen($file));
echo $file;
exit;
