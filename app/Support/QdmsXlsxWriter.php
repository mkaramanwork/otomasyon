<?php
namespace App\Support;

/**
 * Excel-compatible OOXML exporter.
 * No Composer dependency, no ext-zip requirement; cells are strings, never formulas.
 * The worksheet element sequence follows ISO/IEC 29500 CT_Worksheet.
 */
final class QdmsXlsxWriter
{
    public static function save(
        string $path,
        array $headers,
        iterable $rows,
        string $sheetName = 'Dokümanlar',
        string $reportTitle = '',
        string $metadata = ''
    ): void {
        $headers = array_values($headers);
        if (count($headers) < 1 || count($headers) > 100) {
            throw new \InvalidArgumentException('Excel sütun sayısı 1-100 aralığında olmalıdır.');
        }
        $dataRows = is_array($rows) ? array_values($rows) : iterator_to_array($rows, false);
        $width = count($headers);
        $lastRow = 4 + count($dataRows);
        $endColumn = self::column($width);
        $sheetName = (string) preg_replace('/[\[\]:*?\/\\\\]/u', ' ', trim($sheetName));
        $sheetName = trim($sheetName, " ' ");
        $sheetName = function_exists('mb_substr') ? mb_substr($sheetName, 0, 31, 'UTF-8') : substr($sheetName, 0, 31);
        if ($sheetName === '') $sheetName = 'Dokumanlar';
        $parts = [];
        $parts['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
        $parts['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $parts['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
        $parts['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView/></bookViews>'
            . '<sheets><sheet name="' . self::escape($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
        $parts['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Aptos"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Aptos"/><family val="2"/></font>'
            . '</fonts>'
            // Excel's first two fills are required defaults (none and gray125).
            . '<fills count="3"><fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF194967"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $endColumn . $lastRow . '"/>'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols>';
        for ($i = 1; $i <= $width; $i++) {
            $columnWidth = $i === 1 ? 21 : ($i === 2 ? 57 : 23);
            $xml .= '<col min="' . $i . '" max="' . $i . '" width="' . $columnWidth . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';
        $xml .= '<row r="1"><c r="A1" t="inlineStr" s="2"><is><t>'
            . self::escape($reportTitle ?: $sheetName) . '</t></is></c></row>';
        $xml .= '<row r="2"><c r="A2" t="inlineStr" s="3"><is><t>'
            . self::escape($metadata) . '</t></is></c></row>';
        $allRows = array_merge([$headers], $dataRows);
        $rowNo = 4;
        foreach ($allRows as $row) {
            if (!is_array($row)) $row = [(string) $row];
            $row = array_slice(array_pad(array_values($row), $width, ''), 0, $width);
            $xml .= '<row r="' . $rowNo . '">';
            foreach ($row as $i => $value) {
                $ref = self::column($i + 1) . $rowNo;
                $xml .= '<c r="' . $ref . '" t="inlineStr"' . ($rowNo === 4 ? ' s="1"' : '')
                    . '><is><t xml:space="preserve">' . self::escape($value) . '</t></is></c>';
            }
            $xml .= '</row>';
            $rowNo++;
        }
        // CT_Worksheet order is strict: sheetData -> autoFilter -> mergeCells -> pageMargins.
        // The old version emitted mergeCells before autoFilter, which Excel can reject.
        $xml .= '</sheetData><autoFilter ref="A4:' . $endColumn . $lastRow . '"/>';
        if ($width > 1) {
            $xml .= '<mergeCells count="2"><mergeCell ref="A1:' . $endColumn . '1"/>'
                . '<mergeCell ref="A2:' . $endColumn . '2"/></mergeCells>';
        }
        $xml .= '<pageMargins left="0.35" right="0.35" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '</worksheet>';
        $parts['xl/worksheets/sheet1.xml'] = $xml;
        QdmsPortableZip::save($path, $parts);
        // Catch truncated/empty files before the controller sends an XLSX download.
        if (!is_file($path) || filesize($path) < 400 || substr((string)file_get_contents($path, false, null, 0, 4), 0, 2) !== 'PK') {
            @unlink($path);
            throw new \RuntimeException('Excel dosyası doğrulanamadı.');
        }
    }

    private static function escape($value): string
    {
        $str = is_scalar($value) ? (string) $value : '';
        if (!preg_match('//u', $str)) {
            $str = function_exists('iconv') ? (string)(iconv('UTF-8', 'UTF-8//IGNORE', $str) ?: '') : '';
        }
        $str = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $str) ?? '';
        return htmlspecialchars($str, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function column(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $n--;
            $s = chr(65 + $n % 26) . $s;
            $n = intdiv($n, 26);
        }
        return $s;
    }
}
