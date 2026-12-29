<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$token = (string) ($body['token'] ?? '');
$action = (string) ($body['action'] ?? '');
$targetId = (int) ($body['target_id'] ?? 0);

$targetIds = [];
if (is_array($body['target_ids'] ?? null)) {
    foreach ($body['target_ids'] as $tid) {
        if (is_int($tid) || (is_string($tid) && ctype_digit($tid))) {
            $targetIds[] = (int) $tid;
        }
    }
}
$targetIds = array_values(array_unique($targetIds));

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
if (!in_array($action, ['strike', 'shield', 'super_strike'], true)) {
    Response::error('Ismeretlen bónusz művelet.', 422);
}

$p = Game::findParticipant($db, $token);
if ($p === null) {
    Response::error('A játékos nem található. Csatlakozz újra a kóddal.', 404);
}
if ((int) $p['is_kicked'] === 1) {
    Response::error('A hoszt kitiltott ebből a játékból.', 403, ['kicked' => true]);
}

Game::expireIfNeeded($db, $p);

if ((string) $p['status'] !== 'active') {
    Response::error('A játék nem aktív.', 422);
}
if (!Game::powerupsEnabled($p['settings'])) {
    Response::error('A bónuszok ebben a játékstílusban nem elérhetők.', 422);
}

$participantId = (int) $p['id'];
$sessionId = (int) $p['session_id'];
$attackerNick = (string) $p['nickname'];
$nowMs = (int) round(microtime(true) * 1000);

if ($action === 'strike' && ($targetId <= 0 || $targetId === $participantId)) {
    Response::error('Válassz egy másik játékost.', 422);
}

$myState = Game::defaultBonusState();
$myScore = 0;
$messages = [];
$results = [];

$db->beginTransaction();
try {
    // Résztvevő sorok zárolása azonos sorrendben (nincs holtpont két egymást támadó játékosnál).
    $lockIds = [$participantId];
    if ($action === 'strike') {
        $lockIds[] = $targetId;
    } elseif ($action === 'super_strike') {
        foreach ($targetIds as $tid) {
            $lockIds[] = $tid;
        }
    }
    $lockIds = array_values(array_unique($lockIds));
    sort($lockIds);
    $placeholders = implode(',', array_fill(0, count($lockIds), '?'));
    $lock = $db->prepare("SELECT * FROM participants WHERE session_id = ? AND id IN ($placeholders) ORDER BY id FOR UPDATE");
    $lock->execute(array_merge([$sessionId], $lockIds));
    $rows = [];
    foreach ($lock->fetchAll() as $row) {
        $rows[(int) $row['id']] = $row;
    }

    if (!isset($rows[$participantId])) {
        $db->rollBack();
        Response::error('A játékos nem található.', 404);
    }
    $me = $rows[$participantId];
    $myState = Game::bonusStateFromRow($me);
    $myScore = (int) $me['score'];

    if ($action === 'shield') {
        if ((int) $myState['choices'] < 1) {
            $db->rollBack();
            Response::error('Nincs felhasználható bónuszod.', 422);
        }
        if ((int) $myState['shield'] >= 2) {
            $db->rollBack();
            Response::error('Már van visszapattanó pajzsod.', 422);
        }
        $myState['choices'] = (int) $myState['choices'] - 1;
        $myState['shield'] = (int) $myState['shield'] + 1;
        $db->prepare('UPDATE participants SET powerups_json = ?, last_seen_at = ? WHERE id = ?')
            ->execute([Game::bonusStateJson($myState), now_utc(), $participantId]);
        $messages[] = (int) $myState['shield'] === 2
            ? 'Visszapattanó pajzs aktív! Ha megtámadnak, a támadó −500 pontot veszít, te pedig +250 pontot kapsz. A pajzs ezután eltűnik.'
            : 'Pajzs aktív! Kivédi a következő strike-ot. Ha újra a pajzsot választod, visszapattanó pajzzsá fejlesztheted.';
    } elseif ($action === 'strike') {
        if ((int) $myState['choices'] < 1) {
            $db->rollBack();
            Response::error('Nincs felhasználható bónuszod.', 422);
        }
        $target = $rows[$targetId] ?? null;
        if (!is_array($target) || (int) $target['is_kicked'] === 1) {
            $db->rollBack();
            Response::error('A kiválasztott játékos nem található.', 422);
        }
        $targetState = Game::bonusStateFromRow($target);
        $res = Game::resolveStrike($myScore, (int) $target['score'], $targetState, Game::BONUS_STRIKE_COST);
        $myScore = $res['attacker_score'];
        $myState['choices'] = (int) $myState['choices'] - 1;
        $myState['strikes'] = min(3, (int) $myState['strikes'] + 1);
        $nick = (string) $target['nickname'];
        $noticeId = uniqid('strike-', true);

        if ($res['outcome'] === 'bounced') {
            $targetState['notice'] = ['id' => $noticeId, 'kind' => 'bounced', 'from' => $attackerNick, 'amount' => Game::BONUS_BOUNCE_REWARD, 'at' => $nowMs];
            $messages[] = 'Visszapattant a pajzs! Te ' . $res['attacker_delta'] . ' pontot veszítettél, ' . $nick . ' +' . Game::BONUS_BOUNCE_REWARD . ' pontot kapott.';
        } elseif ($res['outcome'] === 'blocked') {
            $targetState['notice'] = ['id' => $noticeId, 'kind' => 'blocked', 'from' => $attackerNick, 'amount' => 0, 'at' => $nowMs];
            $messages[] = $nick . ' pajzsa kivédte a strike-ot! Nem veszített pontot.';
        } else {
            $targetState['notice'] = ['id' => $noticeId, 'kind' => 'hit', 'from' => $attackerNick, 'amount' => -$res['target_delta'], 'at' => $nowMs];
            $deducted = -$res['target_delta'];
            $messages[] = $deducted > 0
                ? 'Strike! ' . $nick . ' −' . $deducted . ' pontot veszített.'
                : 'Strike! ' . $nick . ' már 0 ponton állt, nem veszített pontot.';
        }

        $db->prepare('UPDATE participants SET score = ?, powerups_json = ?, last_seen_at = ? WHERE id = ?')
            ->execute([$res['target_score'], Game::bonusStateJson($targetState), now_utc(), $targetId]);
        $results[] = [
            'target_id' => $targetId,
            'nickname' => $nick,
            'outcome' => $res['outcome'],
            'target_delta' => $res['target_delta'],
            'attacker_delta' => $res['attacker_delta'],
        ];
    } else {
        // super_strike
        if ((int) $myState['strikes'] < 3) {
            $db->rollBack();
            Response::error('A super strike-hoz 3 strike kell.', 422);
        }
        $otherStmt = $db->prepare('SELECT id FROM participants WHERE session_id = ? AND is_kicked = 0 AND id <> ?');
        $otherStmt->execute([$sessionId, $participantId]);
        $otherIds = array_map('intval', $otherStmt->fetchAll(PDO::FETCH_COLUMN));
        $needed = min(Game::BONUS_SUPER_STRIKE_TARGETS, count($otherIds));
        if ($needed === 0) {
            $db->rollBack();
            Response::error('Nincs másik játékos, akit megtámadhatnál.', 422);
        }
        if (count($targetIds) !== $needed) {
            $db->rollBack();
            Response::error('Válassz ' . $needed . ' játékost a super strike-hoz.', 422);
        }
        foreach ($targetIds as $tid) {
            if (!in_array($tid, $otherIds, true)) {
                $db->rollBack();
                Response::error('Érvénytelen célpont.', 422);
            }
        }
        sort($targetIds);
        $myState['strikes'] = 0;
        $noticeBase = uniqid('super-', true);
        $targetUpdates = [];
        $i = 0;
        foreach ($targetIds as $tid) {
            $target = $rows[$tid] ?? null;
            if (!is_array($target) || (int) $target['is_kicked'] === 1) {
                continue;
            }
            $targetState = Game::bonusStateFromRow($target);
            $res = Game::resolveStrike($myScore, (int) $target['score'], $targetState, Game::BONUS_SUPER_STRIKE_COST);
            $myScore = $res['attacker_score'];
            $nick = (string) $target['nickname'];
            if ($res['outcome'] === 'bounced') {
                $targetState['notice'] = ['id' => $noticeBase . '-' . $i, 'kind' => 'bounced', 'from' => $attackerNick, 'amount' => Game::BONUS_BOUNCE_REWARD, 'at' => $nowMs];
                $messages[] = $nick . ': visszapattant! Te −' . (-$res['attacker_delta']) . ' pont, ő +' . Game::BONUS_BOUNCE_REWARD . ' pont.';
            } elseif ($res['outcome'] === 'blocked') {
                $targetState['notice'] = ['id' => $noticeBase . '-' . $i, 'kind' => 'blocked', 'from' => $attackerNick, 'amount' => 0, 'at' => $nowMs];
                $messages[] = $nick . ': a pajzsa kivédte a super strike-ot.';
            } else {
                $targetState['notice'] = ['id' => $noticeBase . '-' . $i, 'kind' => 'hit', 'from' => $attackerNick, 'amount' => -$res['target_delta'], 'at' => $nowMs];
                $messages[] = $nick . ': −' . (-$res['target_delta']) . ' pont.';
            }
            $targetUpdates[$tid] = [
                'score' => $res['target_score'],
                'powerups' => Game::bonusStateJson($targetState),
            ];
            $results[] = [
                'target_id' => $tid,
                'nickname' => $nick,
                'outcome' => $res['outcome'],
                'target_delta' => $res['target_delta'],
                'attacker_delta' => $res['attacker_delta'],
            ];
            $i++;
        }
        // A célpontok frissítése egyetlen lekérdezéssel (nem célpontonként külön).
        if ($targetUpdates !== []) {
            $scoreCase = '';
            $powerCase = '';
            $caseParams = [];
            foreach ($targetUpdates as $tid => $upd) {
                $scoreCase .= ' WHEN ? THEN ?';
                $caseParams[] = $tid;
                $caseParams[] = $upd['score'];
            }
            foreach ($targetUpdates as $tid => $upd) {
                $powerCase .= ' WHEN ? THEN ?';
                $caseParams[] = $tid;
                $caseParams[] = $upd['powerups'];
            }
            $in = implode(',', array_fill(0, count($targetUpdates), '?'));
            $sql = 'UPDATE participants SET score = CASE id' . $scoreCase . ' END, powerups_json = CASE id' . $powerCase . ' END, last_seen_at = ? WHERE id IN (' . $in . ')';
            $db->prepare($sql)->execute(array_merge($caseParams, [now_utc()], array_keys($targetUpdates)));
        }
    }

    $db->prepare('UPDATE participants SET score = ?, powerups_json = ?, last_seen_at = ? WHERE id = ?')
        ->execute([$myScore, Game::bonusStateJson($myState), now_utc(), $participantId]);

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

Response::ok([
    'bonus' => $myState,
    'score' => $myScore,
    'messages' => $messages,
    'results' => $results,
]);
