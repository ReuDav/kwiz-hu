<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Helyi Ollama szerver hívása (Qwen modellel) kvízkérdés generáláshoz.
 * Nem streamel, JSON formátumot kér, így a válasz valid JSON lesz.
 */
final class OllamaService
{
    /**
     * @return string Az LLM nyers szöveges válasza (JSON string).
     */
    public static function generate(string $prompt, string $system): string
    {
        $baseUrl = rtrim((string) config('ai.ollama_url', 'http://localhost:11434'), '/');
        $model = (string) config('ai.model', 'qwen2.5:7b');

        $payload = [
            'model' => $model,
            'prompt' => $prompt,
            'system' => $system,
            'format' => 'json',
            'stream' => false,
            'options' => [
                'temperature' => 0.7,
            ],
        ];

        $ch = curl_init($baseUrl . '/api/generate');
        if ($ch === false) {
            throw new RuntimeException('Nem sikerült elindítani a cURL hívást.');
        }

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log('Ollama cURL error: ' . $error);
            Response::error('Nem sikerült elérni a helyi Ollama szervert (' . $baseUrl . '). Fut az Ollama?', 503);
        }

        $decoded = json_decode((string) $raw, true);
        if ($status >= 400 || !is_array($decoded)) {
            $message = is_array($decoded) ? (string) ($decoded['error'] ?? '') : '';
            error_log('Ollama API error (' . $status . '): ' . $raw);
            Response::error('Az Ollama hibaüzenetet adott' . ($message !== '' ? ': ' . mb_substr($message, 0, 200) : '.'), 502);
        }

        $content = $decoded['response'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new RuntimeException('Az Ollama nem adott vissza tartalmat.');
        }

        return $content;
    }
}
