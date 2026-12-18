<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * AI kvízgenerátor: helyi Ollama (Qwen) modell.
 * A választ a Quiz::normalizeQuestion szabályai szerint validálja.
 */
final class AiGenerator
{
    private const DIFFICULTY_LABELS = [
        'easy' => 'könnyű',
        'medium' => 'közepes',
        'hard' => 'nehéz',
    ];

    private const SYSTEM_PROMPT = 'Te egy precíz kvízkészítő asszisztens vagy. Mindig érvényes JSON-t adsz vissza.';

    /**
     * @return list<array<string, mixed>>
     */
    public static function generate(string $topic, string $text, int $count, string $language = 'magyar', string $difficulty = ''): array
    {
        $count = max(1, min(20, $count));
        $language = clean_text($language, 30) ?: 'magyar';
        $difficultyLabel = self::DIFFICULTY_LABELS[strtolower(trim($difficulty))] ?? 'közepes';
        $topic = clean_text($topic, 500);
        $text = trim($text);
        if (mb_strlen($text) > 12000) {
            $text = mb_substr($text, 0, 12000);
        }

        $prompt = self::buildPrompt($topic, $text, $count, $language, $difficultyLabel);
        $content = OllamaService::generate($prompt, self::SYSTEM_PROMPT);

        $questions = self::parseQuestions($content);
        if ($questions === []) {
            throw new RuntimeException('Az AI nem adott vissza érvényes kérdéseket. Próbáld újra.');
        }

        return $questions;
    }

    private static function buildPrompt(string $topic, string $text, int $count, string $language, string $difficultyLabel = 'közepes'): string
    {
        $prompt = "Készíts {$count} darab kvízkérdést {$language} nyelven, {$difficultyLabel} nehézségi szinten.\n";
        if ($topic !== '') {
            $prompt .= "Téma: {$topic}\n";
        }
        if ($text !== '') {
            $prompt .= "Forrásszöveg:\n\"\"\"\n{$text}\n\"\"\"\nAz 5. osztályos tanulóknak megfelelő nyelvezetet használj.\n";
        }
        $prompt .= <<<'TXT'
Válaszolj KIZÁRÓLAG egy érvényes JSON objektummal, magyarázat és markdown nélkül, ebben a formában:
{
  "questions": [
    {
      "type": "multiple_choice" | "multiple_select" | "true_false" | "fill_in_the_blank" | "poll",
      "question_text": "A kérdés szövege",
      "options": ["A opció", "B opció", "C opció", "D opció"],
      "correct_answers": [0],
      "time_limit": 20,
      "points": 1000,
      "explanation": "Rövid magyarázat a helyes válaszról"
    }
  ]
}
Szabályok:
- multiple_choice: 2-4 opció, a correct_answers pontosan egy indexet tartalmaz (0-tól számozva).
- multiple_select: 3-5 opció, a correct_answers 1-3 helyes indexet tartalmaz.
- true_false: az options pontosan ["Igaz", "Hamis"], a correct_answers [0] vagy [1].
- fill_in_the_blank: az options üres lista [], a correct_answers a helyes szöveges válaszok listája (1-3 változat).
- poll: 2-4 opció, a correct_answers üres lista [], a points 0.
- A time_limit legyen 20, a points 1000 (a poll kivételével).
- Minden kérdés legyen egyértelmű, a helyes válasz tényleg helyes.
TXT;
        return $prompt;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function parseQuestions(string $content): array
    {
        $content = trim($content);
        // Markdown kódblokk eltávolítása, ha lenne
        $content = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content) ?? $content;
        $start = strpos($content, '{');
        $end = strrpos($content, '}');
        if ($start === false || $end === false || $end <= $start) {
            return [];
        }
        $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
        if (is_array($decoded) && !isset($decoded['questions']) && array_is_list($decoded)) {
            $decoded = ['questions' => $decoded];
        }
        if (!is_array($decoded) || !isset($decoded['questions']) || !is_array($decoded['questions'])) {
            return [];
        }

        $result = [];
        foreach ($decoded['questions'] as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            try {
                $result[] = Quiz::normalizeQuestion($raw, count($result) + 1);
            } catch (InvalidArgumentException) {
                // Az érvénytelen kérdéseket kihagyjuk
                continue;
            }
        }
        return $result;
    }
}
