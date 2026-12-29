<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Riport összeállítása egy munkamenethez (játékosok x kérdések mátrix, metrikák, dobogó).
 */
final class Report
{
    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    public static function build(PDO $db, array $session): array
    {
        $sessionId = (int) $session['id'];
        $quiz = Quiz::findQuiz($db, (int) $session['quiz_id'], true);
        $questions = $quiz['questions'] ?? [];

        $stmt = $db->prepare('SELECT * FROM participants WHERE session_id = ? AND is_kicked = 0 ORDER BY score DESC, id ASC');
        $stmt->execute([$sessionId]);
        $participantRows = $stmt->fetchAll();

        $stmt = $db->prepare('SELECT * FROM responses WHERE session_id = ?');
        $stmt->execute([$sessionId]);
        $respMap = [];
        foreach ($stmt->fetchAll() as $r) {
            $respMap[(int) $r['participant_id']][(int) $r['question_id']] = $r;
        }

        $qStats = [];
        foreach ($questions as $q) {
            $qStats[(int) $q['id']] = ['answered' => 0, 'correct' => 0, 'scored' => 0, 'first_try_failed' => 0];
        }

        $players = [];
        foreach ($participantRows as $index => $pr) {
            $correct = 0;
            $scored = 0;
            $answered = 0;
            $totalTime = 0;
            $cells = [];
            $pid = (int) $pr['id'];

            foreach ($questions as $q) {
                $qid = (int) $q['id'];
                $r = $respMap[$pid][$qid] ?? null;
                if ($r === null) {
                    $cells['q' . $qid] = null;
                    continue;
                }
                $isCorrect = $r['is_correct'] === null ? null : ((int) $r['is_correct'] === 1);
                $firstTryRaw = array_key_exists('first_try_correct', $r) ? $r['first_try_correct'] : null;
                $firstTryCorrect = $firstTryRaw === null ? $isCorrect : ((int) $firstTryRaw === 1);
                $firstTryFailed = $firstTryCorrect === false;
                $cells['q' . $qid] = [
                    'selected' => json_decode((string) $r['selected_answer_json'], true),
                    'is_correct' => $isCorrect,
                    'points' => (int) $r['points_earned'],
                    'time_ms' => (int) $r['response_time_ms'],
                    'first_try_correct' => $firstTryCorrect,
                    'first_try_failed' => $firstTryFailed,
                    'attempt_count' => (int) ($r['attempt_count'] ?? 1),
                ];
                if ($firstTryFailed) {
                    $qStats[$qid]['first_try_failed']++;
                }
                $qStats[$qid]['answered']++;
                $answered++;
                $totalTime += (int) $r['response_time_ms'];
                if ($isCorrect !== null) {
                    $scored++;
                    $qStats[$qid]['scored']++;
                    if ($isCorrect === true) {
                        $correct++;
                        $qStats[$qid]['correct']++;
                    }
                }
            }

            $players[] = [
                'participant_id' => $pid,
                'rank' => $index + 1,
                'nickname' => (string) $pr['nickname'],
                'avatar' => (string) $pr['avatar'],
                'class_grade' => isset($pr['class_grade']) && $pr['class_grade'] !== null && $pr['class_grade'] !== '' ? (string) $pr['class_grade'] : null,
                'class_track' => isset($pr['class_track']) && $pr['class_track'] !== null && $pr['class_track'] !== '' ? (string) $pr['class_track'] : null,
                'class_label' => class_label(isset($pr['class_grade']) ? (string) $pr['class_grade'] : null, isset($pr['class_track']) ? (string) $pr['class_track'] : null),
                'score' => (int) $pr['score'],
                'answered' => $answered,
                'correct' => $correct,
                'scored' => $scored,
                'accuracy' => $scored > 0 ? (int) round($correct / $scored * 100) : 0,
                'avg_time_ms' => $answered > 0 ? (int) round($totalTime / $answered) : null,
                'cells' => $cells,
            ];
        }

        $reportQuestions = [];
        $hardest = null;
        $accuracySum = 0;
        $accuracyCount = 0;
        foreach ($questions as $q) {
            $qid = (int) $q['id'];
            $stats = $qStats[$qid];
            $accuracy = $stats['scored'] > 0 ? (int) round($stats['correct'] / $stats['scored'] * 100) : null;

            $item = [
                'id' => $qid,
                'order_index' => (int) $q['order_index'],
                'type' => (string) $q['type'],
                'question_text' => (string) $q['question_text'],
                'options' => $q['options'] ?? [],
                'correct_answers' => $q['correct_answers'] ?? [],
                'metadata' => $q['metadata'] ?? new stdClass(),
                'points' => (int) $q['points'],
                'answered' => $stats['answered'],
                'correct' => $stats['correct'],
                'first_try_failed' => $stats['first_try_failed'],
                'accuracy' => $accuracy,
            ];
            if ($accuracy !== null) {
                if ($hardest === null || $accuracy < $hardest['accuracy']) {
                    $hardest = ['id' => $qid, 'index' => (int) $q['order_index'], 'question_text' => (string) $q['question_text'], 'accuracy' => $accuracy];
                }
            }
            $reportQuestions[] = $item;

            if ($item['accuracy'] !== null) {
                $accuracySum += $item['accuracy'];
                $accuracyCount++;
            }
        }

        $podium = array_slice($players, 0, 3);

        return [
            'session' => $session,
            'quiz' => ['id' => (int) $quiz['id'], 'title' => (string) $quiz['title']],
            'questions' => $reportQuestions,
            'players' => $players,
            'podium' => $podium,
            'metrics' => [
                'participant_count' => count($players),
                'avg_accuracy' => $accuracyCount > 0 ? (int) round($accuracySum / $accuracyCount) : 0,
                'hardest_question' => $hardest,
            ],
        ];
    }
}
