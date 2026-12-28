<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$token = (string) ($body['token'] ?? '');
$questionId = (int) ($body['question_id'] ?? 0);
$powerup = (string) ($body['powerup'] ?? '');
$targetId = (int) ($body['target_id'] ?? 0);

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
if (!in_array($powerup, Game::POWERUPS, true)) {
    Response::error('Ismeretlen szuper képesség.', 422);
}

$p = Game::findParticipant($db, $token);
if ($p === null) {
    Response::error('A játékos nem található. Csatlakozz újra a kóddal.', 404);
}
if ((int) $p['is_kicked'] === 1) {
    Response::error('A hoszt kitiltott ebből a játékból.', 403, ['kicked' => true]);
}

Game::expireIfNeeded($db, $p);

$participantId = (int) $p['id'];
$sessionId = (int) $p['session_id'];
$mode = (string) $p['mode'];
$pace = (string) $p['pace_type'];
$status = (string) $p['status'];

if ($status !== 'active') {
    Response::error('A játék nem aktív.', 422);
}
if ($p['session_paused_at'] !== null) {
    Response::error('Az időzítő szünetel. Várj a folytatásra!', 422);
}
if ($p['session_revealed_at'] !== null && $mode === 'live' && $pace === 'instructor') {
    Response::error('A helyes választ már felfedték.', 422);
}
if (!Game::powerupsEnabled($p['settings'])) {
    Response::error('A szuper képességek ebben a játékstílusban nem elérhetők.', 422);
}

// Kérdéshez kötött képességeknél az aktuális kérdést is ellenőrizzük.
$question = null;
if ($powerup !== 'gift') {
    $questions = Game::sessionQuestions($p['settings'], Quiz::fetchQuestions($db, (int) $p['quiz_id'], true));
    $count = count($questions);
    $isHostPaced = ($mode === 'live' && $pace === 'instructor');
    $activeIndex = $isHostPaced ? (int) $p['session_index'] : (int) $p['current_question_index'];
    if ($activeIndex < 0 || $activeIndex >= $count) {
        Response::error('Nincs aktuális kérdés.', 422);
    }
    $question = $questions[$activeIndex];
    if ($questionId > 0 && $questionId !== (int) $question['id']) {
        Response::error('Nem az aktuális kérdésre vonatkozik. Töltsd újra az oldalt.', 409);
    }
    $questionId = (int) $question['id'];
    if (in_array((string) $question['type'], Quiz::UNSCORED_TYPES, true)) {
        Response::error('Ezen a kérdéstípuson nem használható szuper képesség.', 422);
    }
}

$nowMs = (int) round(microtime(true) * 1000);
$message = '';
$hidden = [];
$doublePoints = false;

$db->beginTransaction();
try {
    // Résztvevő sorok zárolása azonos sorrendben.
    $lockIds = [$participantId];
    if ($powerup === 'gift') {
        $lockIds[] = $targetId;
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

    $me = $rows[$participantId] ?? null;
    if (!is_array($me)) {
        $db->rollBack();
        Response::error('A játékos nem található.', 404);
    }
    if ((int) $me['is_kicked'] === 1) {
        $db->rollBack();
        Response::error('A hoszt kitiltott ebből a játékból.', 403, ['kicked' => true]);
    }

    $state = Game::bonusStateFromRow($me);
    $powers = is_array($state['powers']) ? $state['powers'] : [];
    if (!in_array($powerup, $powers, true)) {
        $db->rollBack();
        Response::error('Ezzel a szuper képességgel nem rendelkezel.', 422);
    }

    $use = null;
    $useJson = $me['powerup_use_json'];

    if ($powerup === 'gift') {
        if ($targetId <= 0 || $targetId === $participantId) {
            $db->rollBack();
            Response::error('Válassz egy másik játékost.', 422);
        }
        $target = $rows[$targetId] ?? null;
        if (!is_array($target) || (int) $target['is_kicked'] === 1) {
            $db->rollBack();
            Response::error('A kiválasztott játékos nem található.', 422);
        }
        $targetState = Game::bonusStateFromRow($target);
        $targetScore = (int) $target['score'] + Game::POWER_GIFT_POINTS;
        $nick = (string) $target['nickname'];
        $targetState['notice'] = [
            'id' => uniqid('gift-', true),
            'kind' => 'gift',
            'from' => (string) $me['nickname'],
            'amount' => Game::POWER_GIFT_POINTS,
            'at' => $nowMs,
        ];
        $db->prepare('UPDATE participants SET score = ?, powerups_json = ?, last_seen_at = ? WHERE id = ?')
            ->execute([$targetScore, Game::bonusStateJson($targetState), now_utc(), $targetId]);
        $message = 'Ajándék elküldve: ' . $nick . ' +' . Game::POWER_GIFT_POINTS . ' pontot kapott.';
    } else {
        // Ellenőrzések a zárolt sor alapján (párhuzamos kérések ellen).
        $dup = $db->prepare('SELECT id FROM responses WHERE session_id = ? AND participant_id = ? AND question_id = ? LIMIT 1');
        $dup->execute([$sessionId, $participantId, $questionId]);
        if ($dup->fetchColumn() !== false) {
            $db->rollBack();
            Response::error('Erre a kérdésre már válaszoltál.', 409);
        }
        if (Game::activePowerupUse($me, $questionId) !== null) {
            $db->rollBack();
            Response::error('Ezen a kérdésen már használtál szuper képességet.', 422);
        }

        $use = ['question_id' => $questionId, 'powerup' => $powerup];

        if ($powerup === 'fifty_fifty') {
            if (!in_array((string) $question['type'], ['multiple_choice', 'true_false'], true)) {
                $db->rollBack();
                Response::error('A felező (50-50) csak feleletválasztós kérdésnél használható.', 422);
            }
            $optionCount = count((array) ($question['options'] ?? []));
            $correct = array_map('intval', array_filter((array) ($question['correct_answers'] ?? []), 'is_numeric'));
            $wrong = [];
            for ($i = 0; $i < $optionCount; $i++) {
                if (!in_array($i, $correct, true)) {
                    $wrong[] = $i;
                }
            }
            if (count($wrong) < 2) {
                $db->rollBack();
                Response::error('Ezen a kérdésen nem használható a felező.', 422);
            }
            shuffle($wrong);
            $hidden = array_slice($wrong, 0, (int) ceil(count($wrong) / 2));
            sort($hidden);
            $use['hidden'] = $hidden;
        } elseif ($powerup === 'time_freeze') {
            $use['extra_ms'] = Game::POWER_TIME_FREEZE_MS;
            $message = 'Időfagyasztó aktív! +' . intdiv(Game::POWER_TIME_FREEZE_MS, 1000) . ' másodperc a kérdésre.';
        } elseif ($powerup === 'double_points') {
            $doublePoints = true;
            $message = '2× pont aktív! A következő helyes válasz kétszeres pontot ér.';
        } elseif ($powerup === 'supersonic') {
            $message = 'Szuperhang aktív! Ha ' . intdiv(Game::POWER_SUPERSONIC_WINDOW_MS, 1000) . ' másodpercen belül válaszolsz, 1,5× pont.';
        }
        $useJson = json_encode($use, JSON_UNESCAPED_UNICODE);
    }

    $state['powers'] = array_values(array_diff($powers, [$powerup]));
    $db->prepare('UPDATE participants SET powerups_json = ?, powerup_use_json = ?, last_seen_at = ? WHERE id = ?')
        ->execute([Game::bonusStateJson($state), $useJson, now_utc(), $participantId]);

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    throw $e;
}

Response::ok([
    'bonus' => $state,
    'powers' => $state['powers'],
    'hidden_options' => $hidden,
    'double_points' => $doublePoints,
    'active_power' => $powerup === 'gift' ? null : $powerup,
    'message' => $message,
]);
