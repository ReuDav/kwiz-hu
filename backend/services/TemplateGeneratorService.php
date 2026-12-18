<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Letölthető import sablonok generálása (TXT, XLSX, DOCX).
 * Az XLSX és DOCX fájlokat natív ZipArchive-val állítja elő.
 */
final class TemplateGeneratorService
{
    public const MIME_TYPES = [
        'txt' => 'text/plain; charset=utf-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    public const FILENAMES = [
        'txt' => 'sablon_kviz.txt',
        'xlsx' => 'sablon_kviz.xlsx',
        'docx' => 'sablon_kviz.docx',
    ];

    /** @return list<list<string>> Táblázat sorai (fejléc + mintakérdések) */
    private static function rows(): array
    {
        return [
            [
                'Kérdés szövege',
                'Kérdés típusa (single/multiple/true_false)',
                'Válasz A',
                'Válasz B',
                'Válasz C',
                'Válasz D',
                'Helyes válasz(ok) betűjele (pl. B vagy A,C)',
                'Időlimit (mp)',
                'Magyarázat',
            ],
            [
                'Mi Magyarország fővárosa?',
                'single',
                'Debrecen',
                'Budapest',
                'Szeged',
                'Pécs',
                'B',
                '20',
                'Budapest az ország fővárosa.',
            ],
            [
                'Melyek a prímszámok az alábbiak közül?',
                'multiple',
                '2',
                '4',
                '7',
                '9',
                'A,C',
                '30',
                'A 2 és a 7 prímszám, a 4 és a 9 nem.',
            ],
            [
                'A Föld a Naprendszer harmadik bolygója.',
                'true_false',
                'Igaz',
                'Hamis',
                '',
                '',
                'A',
                '15',
                'A Föld a Naptól számítva a harmadik bolygó.',
            ],
        ];
    }

    /** @return list<string> TXT sorok (a TXT és DOCX sablonhoz) */
    private static function textLines(): array
    {
        return [
            '1. Mi Magyarország fővárosa?',
            'A) Debrecen',
            'B) Budapest (Correct)',
            'C) Szeged',
            'D) Pécs',
            '',
            '2. Melyek a prímszámok az alábbiak közül?',
            'A) 2 (Correct)',
            'B) 4',
            'C) 7 (Correct)',
            'D) 9',
            '',
        ];
    }

    public static function txt(): string
    {
        return implode("\r\n", self::textLines()) . "\r\n";
    }

    private static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    public static function xlsx(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wg_xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('Nem sikerült ideiglenes fájlt létrehozni.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Nem sikerült létrehozni az .xlsx sablont.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Kérdések" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            . '</styleSheet>');

        $rowsXml = '';
        foreach (self::rows() as $r => $cells) {
            $rowNum = $r + 1;
            $rowsXml .= '<row r="' . $rowNum . '">';
            foreach ($cells as $c => $value) {
                $col = chr(ord('A') + $c);
                if ($value === '') {
                    continue;
                }
                $rowsXml .= '<c r="' . $col . $rowNum . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml($value) . '</t></is></c>';
            }
            $rowsXml .= '</row>';
        }

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols><col min="1" max="1" width="45" customWidth="1"/><col min="2" max="2" width="32" customWidth="1"/><col min="3" max="6" width="18" customWidth="1"/><col min="7" max="7" width="28" customWidth="1"/><col min="8" max="8" width="14" customWidth="1"/><col min="9" max="9" width="45" customWidth="1"/></cols>'
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . '</worksheet>');

        $zip->close();
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $content;
    }

    public static function docx(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wg_docx_');
        if ($tmp === false) {
            throw new RuntimeException('Nem sikerült ideiglenes fájlt létrehozni.');
        }
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Nem sikerült létrehozni a .docx sablont.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');

        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>');

        $paragraphs = '';
        foreach (self::textLines() as $line) {
            $paragraphs .= '<w:p><w:r><w:t xml:space="preserve">' . self::xml($line) . '</w:t></w:r></w:p>';
        }

        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $paragraphs . '<w:sectPr/></w:body>'
            . '</w:document>');

        $zip->close();
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $content;
    }
}
