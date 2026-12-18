<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('GET');

$user = Auth::requireUser();
$db = Database::pdo();
$sessionId = (int) Request::query('session_id', 0);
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

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="riport_session_' . $sessionId . '.csv"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
if ($out === false) {
    exit;
}

// UTF-8 BOM az Excelhez
fwrite($out, "\xEF\xBB\xBF");

$header = ['Helyezés', 'Név', 'Pontszám', 'Pontosság (%)'];
foreach ($report['questions'] as $i => $q) {
    $label = 'K' . ($i + 1) . ': ' . mb_substr($q['question_text'], 0, 40);
    $header[] = $label;
}
fputcsv($out, $header, ',', '"', '');

foreach ($report['players'] as $player) {
    $row = [$player['rank'], $player['nickname'], $player['score'], $player['accuracy']];
    foreach ($report['questions'] as $q) {
        $cell = $player['cells']['q' . $q['id']] ?? null;
        if ($cell === null) {
            $row[] = '-';
        		} elseif ($cell['is_correct'] === null) {
			$row[] = match ($q['type']) {
				'poll' => 'Szavazat',
				'slide' => 'Dia',
				'discussion_board' => 'Beszélgetőtábla',
				default => 'Nincs értékelve',
			};
        } else {
            $row[] = ($cell['is_correct'] ? 'Helyes' : 'Rossz') . ' (' . $cell['points'] . ' pont)';
        }
    }
    fputcsv($out, $row, ',', '"', '');
}

fclose($out);
exit;
