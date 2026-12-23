<?php
declare(strict_types=1);

if (!defined('WAYGROUND')) {
    http_response_code(403);
    exit;
}

/**
 * Minimális XLSX (Excel) író külső könyvtár nélkül.
 * A ZIP tárolás (tömörítés nélküli) módszerét használja, így nem kell ZipArchive.
 */
final class Xlsx
{
    /**
     * @param list<array{name:string, columns?:list<float>, rows:list<list<mixed>>, freeze?:bool}> $sheets
     *   A sejtek lehetnek: null, string, int, float, vagy ['v'=>érték, 's'=>stílus azonosító].
     *   Stílus: 0 alap, 1 fejléc (félkövér, lila háttér), 2 szám 2 tizedessel.
     */
    public static function build(array $sheets): string
    {
        $files = [];
        $overrides = '';
        $sheetTags = '';
        $rels = '';
        $n = count($sheets);
        foreach (array_values($sheets) as $i => $sheet) {
            $idx = $i + 1;
            $files['xl/worksheets/sheet' . $idx . '.xml'] = self::sheetXml($sheet);
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $idx . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetTags .= '<sheet name="' . self::attr(self::sheetName((string) ($sheet['name'] ?? 'Lap'), $i)) . '" sheetId="' . $idx . '" r:id="rId' . $idx . '"/>';
            $rels .= '<Relationship Id="rId' . $idx . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $idx . '.xml"/>';
        }
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $files['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides
            . '</Types>';
        $files['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $files['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetTags . '</sheets></workbook>';
        $files['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>';
        $files['xl/styles.xml'] = self::stylesXml();

        return self::zip($files);
    }

    /**
     * @param array<string, mixed> $sheet
     */
    private static function sheetXml(array $sheet): string
    {
        $rows = is_array($sheet['rows'] ?? null) ? $sheet['rows'] : [];
        $columns = is_array($sheet['columns'] ?? null) ? $sheet['columns'] : [];
        $freeze = !array_key_exists('freeze', $sheet) || $sheet['freeze'] !== false;

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if ($freeze) {
            $xml .= '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        } else {
            $xml .= '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';
        }
        if ($columns !== []) {
            $xml .= '<cols>';
            foreach (array_values($columns) as $ci => $width) {
                $xml .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . self::num((float) $width) . '" customWidth="1"/>';
            }
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        foreach (array_values($rows) as $ri => $row) {
            $rowNum = $ri + 1;
            $xml .= '<row r="' . $rowNum . '">';
            foreach (array_values((array) $row) as $ci => $cell) {
                $ref = self::colName($ci + 1) . $rowNum;
                $style = null;
                $value = $cell;
                if (is_array($cell)) {
                    $value = $cell['v'] ?? null;
                    $style = isset($cell['s']) ? (int) $cell['s'] : null;
                }
                $s = $style !== null ? ' s="' . $style . '"' : '';
                if ($value === null || $value === '') {
                    if ($style !== null) {
                        $xml .= '<c r="' . $ref . '"' . $s . '/>';
                    }
                    continue;
                }
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="' . $ref . '"' . $s . '><v>' . self::num((float) $value) . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '"' . $s . ' t="inlineStr"><is><t xml:space="preserve">' . self::esc((string) $value) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="0.00"/></numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF7C3AED"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function sheetName(string $name, int $index): string
    {
        $name = preg_replace('/[\[\]\:\*\?\/\\\\]/', '', $name) ?? '';
        $name = trim($name);
        if ($name === '') {
            $name = 'Lap' . ($index + 1);
        }
        if (mb_strlen($name) > 31) {
            $name = mb_substr($name, 0, 31);
        }
        return $name;
    }

    private static function colName(int $index): string
    {
        $name = '';
        $n = max(1, $index);
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $name = chr(65 + $rem) . $name;
            $n = intdiv($n - 1, 26);
        }
        return $name;
    }

    private static function num(float $value): string
    {
        if (floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }
        $s = rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    private static function esc(string $value): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function attr(string $value): string
    {
        return self::esc($value);
    }

    /**
     * Egyszerű ZIP író (STORE módszer, CRC32).
     *
     * @param array<string, string> $files
     */
    private static function zip(array $files): string
    {
        $data = '';
        $central = '';
        $count = 0;
        $offset = 0;
        $now = getdate();
        $dosTime = (($now['hours'] & 0x1F) << 11) | (($now['minutes'] & 0x3F) << 5) | (($now['seconds'] >> 1) & 0x1F);
        $dosDate = ((($now['year'] - 1980) & 0x7F) << 9) | (($now['mon'] & 0x0F) << 5) | ($now['mday'] & 0x1F);

        foreach ($files as $name => $content) {
            $crc = crc32($content);
            $len = strlen($content);
            $nameLen = strlen($name);
            $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $len, $len, $nameLen, 0);
            $data .= $local . $name . $content;
            $central .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                0x031E,
                20,
                0,
                0,
                $dosTime,
                $dosDate,
                $crc,
                $len,
                $len,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            ) . $name;
            $offset += strlen($local) + $nameLen + $len;
            $count++;
        }

        $cdOffset = strlen($data);
        $data .= $central;
        $data .= pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), $cdOffset, 0);
        return $data;
    }
}
