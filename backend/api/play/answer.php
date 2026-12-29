<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Request::requireMethod('POST');

$db = Database::pdo();
$body = Request::body();

$token = (string) ($body['token'] ?? '');
$questionId = (int) ($body['question_id'] ?? 0);

if ($token === '') {
    Response::error('Hiányzó játékos token.', 400);
}
$hasMediaUpload = isset($_FILES['media']) && is_array($_FILES['media'])
    && (int) ($_FILES['media']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
if (!array_key_exists('selected_answer', $body) && !$hasMediaUpload) {
    Response::error('Hiányzó válasz.', 422);
}
$selectedRaw = $body['selected_answer'] ?? null;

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
if (!Game::isSessionOpen($p)) {
    Response::error('A kvíz még nem tölthető ki.', 422);
}
if ($p['session_revealed_at'] !== null && $mode === 'live' && $pace === 'instructor') {
    Response::error('A helyes választ már felfedték.', 422);
}
if ($p['session_paused_at'] !== null) {
    Response::error('Az időzítő szünetel. Várj a folytatásra!', 422);
}

$settings = $p['settings'];
$gameStyle = (string) ($settings['game_style'] ?? 'classic');
$powerupsEnabled = Game::powerupsEnabled($settings);

$questions = Game::sessionQuestions($settings, Quiz::fetchQuestions($db, (int) $p['quiz_id'], true));
$count = count($questions);

$isHostPaced = ($mode === 'live' && $pace === 'instructor');
$isRetry = false;
if ($isHostPaced) {
    $activeIndex = (int) $p['session_index'];
} else {
    $activeIndex = (int) $p['current_question_index'];
    $retryQid = isset($p['retry_question_id']) && $p['retry_question_id'] !== null ? (int) $p['retry_question_id'] : 0;
    if ($retryQid > 0) {
        foreach ($questions as $qi => $qq) {
            if ((int) $qq['id'] === $retryQid) {
                $activeIndex = $qi;
                $isRetry = true;
                break;
            }
        }
    }
}

if ($activeIndex < 0 || $activeIndex >= $count) {
    Response::error('Nincs aktuális kérdés.', 422);
}

$question = $questions[$activeIndex];
if ($questionId > 0 && $questionId !== (int) $question['id']) {
    Response::error('Nem az aktuális kérdésre érkezett válasz. Töltsd újra az oldalt.', 409);
}
$questionId = (int) $question['id'];

$startedAt = $isHostPaced
    ? ($p['session_started_at'] !== null ? (string) $p['session_started_at'] : null)
    : ($p['question_started_at'] !== null ? (string) $p['question_started_at'] : null);

if ($startedAt === null) {
    if ($isHostPaced) {
        Response::error('A kérdés még nem indult el.', 422);
    }
    // Elindult a kérdés, ha a kliens még nem jelezte
    $startedAt = now_utc_ms();
    $db->prepare('UPDATE participants SET question_started_at = ? WHERE id = ?')->execute([$startedAt, $participantId]);
}

// null = időtúllépés (nem érkezett válasz)
$isTimeout = !$hasMediaUpload && $selectedRaw === null;
$uploadedFilename = null;
$mediaTypes = ['draw'];
if (in_array($question['type'], $mediaTypes, true)) {
    if ($isTimeout) {
        $selected = null;
    } elseif ($hasMediaUpload) {
        $stored = Media::storeAnswerUpload($question['type'], $_FILES['media']);
        $uploadedFilename = $stored['filename'];
        $selected = ['media' => $stored['url']];
    } else {
        Response::error('A médiaválaszt fájlként kell feltölteni.', 422);
    }
} else {
    if ($hasMediaUpload) {
        Response::error('Ehhez a kérdéshez nem tölthető fel média.', 422);
    }
    $selected = $isTimeout ? null : Game::normalizeAnswer($question, $selectedRaw);
}

$db->beginTransaction();
try {
    // Játékos sor zárolása a párhuzamos válaszok ellen
    $lock = $db->prepare('SELECT * FROM participants WHERE id = ? FOR UPDATE');
    $lock->execute([$participantId]);
    $fresh = $lock->fetch();
    if (!is_array($fresh)) {
        throw new RuntimeException('A játékos nem található.');
    }

    $dup = $db->prepare('SELECT * FROM responses WHERE session_id = ? AND participant_id = ? AND question_id = ? LIMIT 1');
    $dup->execute([$sessionId, $participantId, $questionId]);
    $existing = $dup->fetch();
    if ($isRetry) {
        if (!is_array($existing)) {
            $db->rollBack();
            if ($uploadedFilename !== null) {
                Media::deleteFile($uploadedFilename);
            }
            Response::error('Ez a kérdés már nem próbálható újra.', 409);
        }
    } elseif ($existing !== false) {
        $db->rollBack();
        if ($uploadedFilename !== null) {
            Media::deleteFile($uploadedFilename);
        }
        Response::error('Erre a kérdésre már válaszoltál.', 409);
    }

    $activeUse = Game::activePowerupUse($fresh, $questionId);
    $timeFrozen = $activeUse !== null && ($activeUse['powerup'] ?? '') === 'time_freeze';
    $timeLimitMs = max(1, (int) $question['time_limit'] * 1000) + ($timeFrozen ? Game::POWER_TIME_FREEZE_MS : 0);
    $effectiveLimitSec = (int) max(1, round($timeLimitMs / 1000));
    $elapsedMs = max(0.0, (microtime(true) * 1000.0) - utc_to_ms($startedAt));
    $remainingMs = max(0.0, $timeLimitMs - $elapsedMs);

    if ($isTimeout) {
        // Nincs válasz: az eleve nem értékelt típusoknál maradjon értékelés nélkül
        $isCorrect = in_array($question['type'], Quiz::UNSCORED_TYPES, true) ? null : false;
    } else {
        $isCorrect = Game::isCorrect($question, $selected);
    }
    $oldScore = (int) $fresh['score'];
    $oldStreak = (int) $fresh['streak'];
    $bonus = Game::bonusStateFromRow($fresh);
    $bonusAwarded = false;
    $doublePointsApplied = false;
    $appliedPower = null;

    $points = 0;
    $newStreak = $oldStreak;

    if ($isRetry) {
        // Újrapróbálkozás: pont és sorozat nem változik.
    } elseif ($isCorrect === null) {
        // Szavazás, kézi értékelésű típusok, dia, beszélgetőtábla: nincs automatikus pont
    } elseif ($isCorrect) {
        $newStreak = $oldStreak + 1;
        $points = Game::calculatePoints((int) $question['points'], $remainingMs, $effectiveLimitSec, $newStreak, $gameStyle);
        if ($activeUse !== null) {
            if (($activeUse['powerup'] ?? '') === 'double_points') {
                $points *= 2;
                $doublePointsApplied = true;
                $appliedPower = 'double_points';
            } elseif (($activeUse['powerup'] ?? '') === 'supersonic' && $elapsedMs <= Game::POWER_SUPERSONIC_WINDOW_MS) {
                $points = (int) round($points * Game::POWER_SUPERSONIC_MULTIPLIER);
                $appliedPower = 'supersonic';
            }
        }
        // Minden 3. helyes válasz után a játékos Strike vagy Pajzs bónuszt választhat.
        if ($powerupsEnabled) {
            $bonus['progress'] = (int) $bonus['progress'] + 1;
            if ($bonus['progress'] >= 3) {
                $bonus['progress'] = 0;
                $bonus['choices'] = min(9, (int) $bonus['choices'] + 1);
                $bonusAwarded = true;
            }
        }
    } else {
        // Részpontszám: csak akkor jár, ha a típus engedi és nincs hibás válasz
        $meta = is_array($question['metadata'] ?? null) ? $question['metadata'] : [];
        $ratio = 0.0;
        if (
            in_array($question['type'], ['multiple_select', 'hot_text'], true)
            && !empty($meta['partial_scoring'])
            && is_array($selected) && count($selected) > 0
        ) {
            $cor = array_map('intval', (array) $question['correct_answers']);
            $selInt = array_map('intval', $selected);
            if (count($cor) > 0 && count(array_diff($selInt, $cor)) === 0) {
                $ratio = count(array_unique($selInt)) / count(array_unique($cor));
            }
        } elseif (
            $question['type'] === 'categorize'
            && !empty($meta['partial_scoring'])
            && is_array($selected) && count($selected) > 0
        ) {
            $cor = array_values(array_map('intval', (array) $question['correct_answers']));
            $selInt = array_values(array_map('intval', $selected));
            $ok = 0;
            foreach ($cor as $i => $g) {
                if (($selInt[$i] ?? -1) === $g) {
                    $ok++;
                }
            }
            if (count($cor) > 0) {
                $ratio = $ok / count($cor);
            }
        } elseif ($question['type'] === 'multi_part' && $selected !== null) {
            $ratio = Game::multiPartRatio($question, $selected);
        }
        if ($ratio > 0) {
            $base = Game::calculatePoints((int) $question['points'], $remainingMs, $effectiveLimitSec, $oldStreak, $gameStyle);
            $points = (int) round($base * $ratio);
            if ($activeUse !== null && ($activeUse['powerup'] ?? '') === 'double_points') {
                $points *= 2;
                $doublePointsApplied = true;
                $appliedPower = 'double_points';
            }
        }
        $newStreak = 0;
    }

    $newScore = $oldScore + $points;
    $responseTimeMs = (int) min(3600000.0, round($elapsedMs));
    $isCorrectDb = $isCorrect === null ? null : ($isCorrect ? 1 : 0);
    $nowStr = now_utc();

    $newRetryId = 0;
    $newRetriesUsed = (int) ($fresh['retries_used'] ?? 0);
    $nextIndex = (int) $fresh['current_question_index'];
    $finishedAll = false;

    if ($isRetry) {
        $db->prepare(
            'UPDATE responses SET selected_answer_json = ?, is_correct = ?, response_time_ms = ?, attempt_count = attempt_count + 1, updated_at = ? WHERE id = ?'
        )->execute([
            json_encode($selected, JSON_UNESCAPED_UNICODE),
            $isCorrectDb,
            $responseTimeMs,
            $nowStr,
            (int) $existing['id'],
        ]);
        $db->prepare('UPDATE participants SET score = ?, streak = ?, question_started_at = NULL, powerups_json = ?, powerup_use_json = NULL, retry_question_id = NULL, last_seen_at = ? WHERE id = ?')
            ->execute([$newScore, $newStreak, Game::bonusStateJson($bonus), $nowStr, $participantId]);
        $finishedAll = $nextIndex >= $count;
    } else {
        $ins = $db->prepare(
            'INSERT INTO responses (session_id, participant_id, question_id, selected_answer_json, is_correct, response_time_ms, points_earned, attempt_count, first_try_correct, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $ins->execute([
            $sessionId,
            $participantId,
            $questionId,
            json_encode($selected, JSON_UNESCAPED_UNICODE),
            $isCorrectDb,
            $responseTimeMs,
            $points,
            $isCorrectDb,
            $nowStr,
        ]);

        $nextIndex = $activeIndex + 1;
        if (!$isHostPaced && $isCorrect === false) {
            $maxRetries = max(0, (int) ($settings['retry_count'] ?? 0));
            $pick = Game::retryQuestionFor($db, $sessionId, $participantId, $maxRetries, $newRetriesUsed);
            if ($pick !== null) {
                $newRetryId = $pick;
                $newRetriesUsed++;
            }
        }

        if ($isHostPaced) {
            // A hoszt lépteti a kérdéseket, a játékos saját mutatója nem változik
            $db->prepare('UPDATE participants SET score = ?, streak = ?, powerups_json = ?, powerup_use_json = NULL, last_seen_at = ? WHERE id = ?')
                ->execute([$newScore, $newStreak, Game::bonusStateJson($bonus), $nowStr, $participantId]);
        } else {
            $db->prepare('UPDATE participants SET score = ?, streak = ?, current_question_index = ?, question_started_at = NULL, powerups_json = ?, powerup_use_json = NULL, retry_question_id = ?, retries_used = ?, last_seen_at = ? WHERE id = ?')
                ->execute([
                    $newScore,
                    $newStreak,
                    $nextIndex,
                    Game::bonusStateJson($bonus),
                    $newRetryId > 0 ? $newRetryId : null,
                    $newRetriesUsed,
                    $nowStr,
                    $participantId,
                ]);
            $finishedAll = $nextIndex >= $count && $newRetryId === 0;
        }
    }

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    if ($uploadedFilename !== null) {
        Media::deleteFile($uploadedFilename);
        $uploadedFilename = null;
    }
    throw $e;
}

$rankInfo = Game::rank($db, $sessionId, $participantId);
$showCorrect = (bool) ($settings['show_correct_after'] ?? true);

$pollCounts = null;
$pollTotal = 0;
if ($question['type'] === 'poll') {
    $poll = Game::pollCounts($db, $sessionId, $questionId);
    $pollCounts = (object) $poll['counts'];
    $pollTotal = $poll['total'];
}

// A helyes választ, a megoldást tartalmazó metaadatot és a magyarázatot csak akkor küldjük ki,
// ha a beállítás engedi, és nem vizsga mód van (ott a játék végén, az áttekintésben látszik).
$revealSolution = $showCorrect && $gameStyle !== 'test';

Response::ok([
    'question_id' => $questionId,
    'question_type' => $question['type'],
    'is_correct' => $isCorrect,
    'selected_answer' => $selected,
    'metadata' => $revealSolution ? ($question['metadata'] ?? new stdClass()) : null,
    'correct_answers' => $revealSolution ? $question['correct_answers'] : [],
    'explanation' => $revealSolution ? ($question['explanation'] ?? null) : null,
    'poll_counts' => $pollCounts,
    'poll_total' => $pollTotal,
    'points_earned' => $points,
    'double_points_applied' => $doublePointsApplied,
    'applied_power' => $appliedPower,
    'score' => $newScore,
    'streak' => $newStreak,
    'rank' => $rankInfo['rank'],
    'total_participants' => $rankInfo['total'],
    'powerups' => [],
    'powerups_gained' => [],
    'bonus' => $bonus,
    'bonus_awarded' => $bonusAwarded,
    'is_retry' => $isRetry,
    'retry_pending' => $newRetryId > 0,
    'finished_all_questions' => $isHostPaced ? false : $finishedAll,
]);
