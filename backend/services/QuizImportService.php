<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Fájl alapú kérdésimport: TXT, XLSX és DOCX.
 * Csak natív PHP (ZipArchive, SimpleXML, DOM) használat, külső csomag nélkül.
 */
final class QuizImportService
{
    private const ALLOWED_TYPES = ['multiple_choice', 'multiple_select', 'true_false', 'poll'];

    /**
     * Feltöltött fájl feldolgozása.
     *
     * @return array{questions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function parseFile(string $path, string $ext): array
    {
        return match (strtolower($ext)) {
            'txt' => self::parseText((string) file_get_contents($path)),
            'xlsx' => self::parseXlsx($path),
            'docx' => self::parseDocx($path),
            default => throw new InvalidArgumentException('Nem támogatott fájlformátum. Csak .txt, .xlsx vagy .docx tölthető fel.'),
        };
    }

    /* ---------------------------------------------------------------------
     * TXT / bekezdés alapú parser (DOCX szövegnél is ez fut)
     * ------------------------------------------------------------------- */

    /**
     * @return array{questions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function parseText(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];

        $rawQuestions = [];
        $current = null;
        $errors = [];

        $finalize = static function (?array $q) use (&$rawQuestions, &$errors): void {
            if ($q === null) {
                return;
            }
            if (count($q['options']) < 2) {
                $errors[] = 'Kérdés #' . $q['number'] . ': legalább 2 válaszlehetőség kell.';
                return;
            }
            $correct = [];
            foreach ($q['options'] as $i => $opt) {
                if ($opt['correct']) {
                    $correct[] = $i;
                }
            }
            if (count($correct) === 0) {
                $errors[] = 'Kérdés #' . $q['number'] . ': nincs (Correct) jelöléssel ellátott helyes válasz.';
                return;
            }
            $rawQuestions[] = [
                'type' => count($correct) > 1 ? 'multiple_select' : 'multiple_choice',
                'question_text' => $q['text'],
                'options' => array_column($q['options'], 'text'),
                'correct_answers' => $correct,
                'time_limit' => 20,
                'points' => 1000,
                'explanation' => null,
            ];
        };

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^\s*(\d+)[\.\)]\s+(.+)$/u', $line, $m)) {
                $finalize($current);
                $current = [
                    'number' => (int) $m[1],
                    'text' => trim($m[2]),
                    'options' => [],
                ];
                continue;
            }

            if ($current !== null && preg_match('/^\s*([A-Z])[\.\)]\s+(.+)$/u', $line, $m)) {
                $optionText = trim($m[2]);
                $isCorrect = false;
                if (preg_match('/\s*\(\s*correct\s*\)\s*$/iu', $optionText)) {
                    $isCorrect = true;
                    $optionText = trim(preg_replace('/\s*\(\s*correct\s*\)\s*$/iu', '', $optionText) ?? $optionText);
                }
                if ($optionText !== '') {
                    $current['options'][] = ['text' => $optionText, 'correct' => $isCorrect];
                }
            }
        }
        $finalize($current);

        return self::normalizeAll($rawQuestions, $errors);
    }

    /* ---------------------------------------------------------------------
     * XLSX parser (ZipArchive + SimpleXML)
     * ------------------------------------------------------------------- */

    /**
     * @return array{questions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function parseXlsx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('A feltöltött .xlsx fájl nem nyitható meg.');
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($sharedXml) && $sharedXml !== '') {
            $xml = @simplexml_load_string($sharedXml);
            if ($xml !== false) {
                foreach ($xml->si as $si) {
                    $text = '';
                    foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                        $text .= (string) $t;
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (!is_string($sheetXml)) {
            // Tartalék: az első található munkalap
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                    $sheetXml = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if (!is_string($sheetXml) || $sheetXml === '') {
            throw new InvalidArgumentException('Az .xlsx fájlban nem található munkalap.');
        }

        $dom = new DOMDocument();
        if (!@$dom->loadXML($sheetXml)) {
            throw new InvalidArgumentException('Az .xlsx munkalap XML-je hibás.');
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $rows = [];
        foreach ($xp->query('//m:sheetData/m:row') ?: [] as $rowNode) {
            $cells = [];
            foreach ($xp->query('m:c', $rowNode) ?: [] as $cellNode) {
                /** @var DOMElement $cellNode */
                $ref = $cellNode->getAttribute('r');
                $colIndex = self::columnIndex($ref);
                $type = $cellNode->getAttribute('t');
                $value = '';

                if ($type === 'inlineStr') {
                    foreach ($xp->query('.//m:t', $cellNode) ?: [] as $t) {
                        $value .= $t->textContent;
                    }
                } else {
                    $v = $xp->query('m:v', $cellNode);
                    $raw = ($v !== false && $v->length > 0) ? $v->item(0)->textContent : '';
                    if ($type === 's') {
                        $value = $shared[(int) $raw] ?? '';
                    } else {
                        $value = $raw;
                    }
                }
                $cells[$colIndex] = trim($value);
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        // Fejléc sor kihagyása, ha az első cella a fejlécet tartalmazza
        if ($rows !== [] && str_starts_with(mb_strtolower($rows[0][0] ?? ''), 'kérdés')) {
            array_shift($rows);
        }

        $rawQuestions = [];
        foreach ($rows as $i => $cells) {
            $raw = self::tableRowToQuestion($cells, $i + 2);
            if ($raw !== null) {
                $rawQuestions[] = $raw;
            }
        }

        return self::normalizeAll($rawQuestions, []);
    }

    /* ---------------------------------------------------------------------
     * DOCX parser (ZipArchive + DOM)
     * ------------------------------------------------------------------- */

    /**
     * @return array{questions: list<array<string, mixed>>, errors: list<string>}
     */
    public static function parseDocx(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('A feltöltött .docx fájl nem nyitható meg.');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (!is_string($xml) || $xml === '') {
            throw new InvalidArgumentException('A .docx fájlból nem nyerhető ki a dokumentum tartalma.');
        }

        $dom = new DOMDocument();
        if (!@$dom->loadXML($xml)) {
            throw new InvalidArgumentException('A .docx dokumentum XML-je hibás.');
        }
        $xp = new DOMXPath($dom);
        $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphText = static function (DOMNode $node) use ($xp): string {
            $text = '';
            foreach ($xp->query('.//w:t', $node) ?: [] as $t) {
                $text .= $t->textContent;
            }
            return trim($text);
        };

        // 1) Bekezdésstruktúra (a TXT-vel azonos szintaxis)
        $lines = [];
        foreach ($xp->query('//w:body/w:p') ?: [] as $p) {
            $lines[] = $paragraphText($p);
        }
        $textResult = self::parseText(implode("\n", $lines));
        if ($textResult['questions'] !== []) {
            return $textResult;
        }

        // 2) Táblázat struktúra (az XLSX-szel azonos oszlopok)
        $rows = [];
        foreach ($xp->query('//w:tbl/w:tr') ?: [] as $tr) {
            $cells = [];
            foreach ($xp->query('w:tc', $tr) ?: [] as $tc) {
                $cells[] = $paragraphText($tc);
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            throw new InvalidArgumentException('A .docx fájlban nem található felismerhető kérdés (számozott bekezdések vagy táblázat).');
        }
        if (str_starts_with(mb_strtolower($rows[0][0] ?? ''), 'kérdés')) {
            array_shift($rows);
        }

        $rawQuestions = [];
        foreach ($rows as $i => $cells) {
            $raw = self::tableRowToQuestion($cells, $i + 2);
            if ($raw !== null) {
                $rawQuestions[] = $raw;
            }
        }

        return self::normalizeAll($rawQuestions, []);
    }

    /**
     * Táblázat egy sora -> nyers kérdés (az XLSX és a DOCX táblázat közös feldolgozása).
     * Oszlopok: 0 kérdés, 1 típus, 2-5 válaszok, 6 helyes betűk, 7 időlimit, 8 magyarázat.
     *
     * @param array<int, string> $cells
     * @return array<string, mixed>|null
     */
    private static function tableRowToQuestion(array $cells, int $rowNumber): ?array
    {
        $questionText = trim($cells[0] ?? '');
        if ($questionText === '') {
            return null;
        }
        $typeRaw = mb_strtolower(trim($cells[1] ?? 'single'));
        $type = match (true) {
            in_array($typeRaw, ['multiple', 'multiple_choice', 'multiple_select', 'többszörös', 'tobbszoros'], true) => 'multiple_select',
            in_array($typeRaw, ['true_false', 'true-false', 'truefalse', 'igaz/hamis', 'igaz-hamis', 'igaz_hamis'], true) => 'true_false',
            in_array($typeRaw, ['poll', 'szavazás', 'szavazas'], true) => 'poll',
            default => 'multiple_choice',
        };
        $options = [];
        for ($c = 2; $c <= 5; $c++) {
            $opt = trim($cells[$c] ?? '');
            if ($opt !== '') {
                $options[] = $opt;
            }
        }
        if ($type === 'true_false' && $options === []) {
            $options = ['Igaz', 'Hamis'];
        }
        $correct = [];
        foreach (preg_split('/[\s,;]+/u', mb_strtoupper(trim($cells[6] ?? ''))) ?: [] as $letter) {
            if (preg_match('/^[A-Z]$/', $letter)) {
                $idx = ord($letter) - ord('A');
                if ($idx >= 0 && $idx < count($options)) {
                    $correct[] = $idx;
                }
            }
        }
        $correct = array_values(array_unique($correct));
        sort($correct);
        if ($type === 'multiple_choice' && count($correct) > 1) {
            $type = 'multiple_select';
        }
        $timeLimit = (int) trim($cells[7] ?? '');
        if ($timeLimit <= 0) {
            $timeLimit = 20;
        }
        $explanation = trim($cells[8] ?? '');

        return [
            'type' => $type,
            'question_text' => $questionText,
            'options' => $options,
            'correct_answers' => $type === 'poll' ? [] : $correct,
            'time_limit' => $timeLimit,
            'points' => $type === 'poll' ? 0 : 1000,
            'explanation' => $explanation !== '' ? $explanation : null,
            '_row' => $rowNumber,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rawQuestions
     * @param list<string> $errors
     * @return array{questions: list<array<string, mixed>>, errors: list<string>}
     */
    private static function normalizeAll(array $rawQuestions, array $errors): array
    {
        $questions = [];
        foreach ($rawQuestions as $i => $raw) {
            $number = isset($raw['_row']) ? (string) $raw['_row'] : (string) ($i + 1);
            unset($raw['_row']);
            try {
                $questions[] = Quiz::normalizeQuestion($raw, $i + 1);
            } catch (InvalidArgumentException $e) {
                $errors[] = str_replace('Kérdés #' . ($i + 1), 'Kérdés #' . $number, $e->getMessage());
            }
        }
        return ['questions' => $questions, 'errors' => $errors];
    }

    private static function columnIndex(string $cellRef): int
    {
        if (!preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }
        return $index - 1;
    }
}
