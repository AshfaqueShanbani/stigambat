<?php
namespace App\Services;

/**
 * Real Excel (.xlsx) file writer — pure PHP, no ZipArchive / PhpSpreadsheet needed (works on every cPanel host).
 *  - Bold coloured header row, frozen + auto-filter so every column can be filtered in Excel (gender, course ...)
 *  - Numbers stay numbers (sum / sort work in Excel), Unicode (Urdu / Sindhi) text works
 *  - Optional title rows and a bold TOTAL row
 *  $x = new XlsxWriter(); $x->addSheet('Students', $heads, $rows, $totals, ['Title', 'Subtitle']); $bin = $x->build();
 */
final class XlsxWriter
{
    private array $sheets = [];

    public function addSheet(string $name, array $heads, array $rows, array $totals = [], array $titleLines = []): self
    {
        $name = mb_substr(preg_replace('~[\[\]:*?/\\\\]~', ' ', $name) ?: 'Sheet', 0, 31);
        $base = $name; $i = 2;
        while (isset($this->sheets[$name])) $name = mb_substr($base, 0, 28) . ' ' . $i++;
        $this->sheets[$name] = compact('heads', 'rows', 'totals', 'titleLines');
        return $this;
    }

    public static function col(int $i): string    // 0 -> A, 26 -> AA
    {
        $s = ''; $i++;
        while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); }
        return $s;
    }

    private static function x(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** One cell. Styles: 0 normal, 1 header, 2 total, 3 title, 4 money, 5 total money */
    private static function cell(string $ref, $v, int $style = 0): string
    {
        if ($v === null || $v === '') return $style ? "<c r=\"$ref\" s=\"$style\"/>" : '';
        if (is_int($v) || is_float($v)) {
            $st = $style === 2 ? 5 : ($style === 0 && is_float($v) ? 4 : $style);
            return "<c r=\"$ref\"" . ($st ? " s=\"$st\"" : '') . "><v>" . (is_float($v) ? rtrim(rtrim(sprintf('%.4F', $v), '0'), '.') : $v) . "</v></c>";
        }
        $s = (string)$v;
        // inline strings are never evaluated as formulas by Excel, so "=..." text is shown as plain text (formula-injection safe)
        return "<c r=\"$ref\" t=\"inlineStr\"" . ($style ? " s=\"$style\"" : '') . "><is><t xml:space=\"preserve\">" . self::x($s) . "</t></is></c>";
    }

    private function sheetXml(array $sh): string
    {
        $rowsXml = ''; $r = 0; $n = max(1, count($sh['heads']));
        $widths = array_map(fn($h) => max(8, mb_strlen((string)$h) + 2), array_values($sh['heads']));
        foreach ($sh['titleLines'] as $t) { $r++; $rowsXml .= "<row r=\"$r\">" . self::cell("A$r", (string)$t, 3) . "</row>"; }
        if ($sh['titleLines']) $r++;                               // blank line under the title
        $headRow = ++$r; $rowsXml .= "<row r=\"$r\">";
        foreach (array_values($sh['heads']) as $i => $h) $rowsXml .= self::cell(self::col($i) . $r, (string)$h, 1);
        $rowsXml .= '</row>';
        foreach ($sh['rows'] as $row) {
            $r++; $rowsXml .= "<row r=\"$r\">";
            foreach (array_values($row) as $i => $v) {
                $rowsXml .= self::cell(self::col($i) . $r, $v);
                if ($i < $n) $widths[$i] = min(60, max($widths[$i] ?? 8, mb_strlen(is_float($v) ? number_format($v, 2) : (string)$v) + 2));
            }
            $rowsXml .= '</row>';
        }
        $lastData = $r;
        if ($sh['totals']) { $r++; $rowsXml .= "<row r=\"$r\">"; foreach (array_values($sh['totals']) as $i => $v) $rowsXml .= self::cell(self::col($i) . $r, $v, 2); $rowsXml .= '</row>'; }
        $cols = ''; foreach ($widths as $i => $w) $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        $lastCol = self::col($n - 1);
        $filter = "<autoFilter ref=\"A$headRow:$lastCol" . max($headRow, $lastData) . "\"/>";
        $pane = '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . $headRow . '" topLeftCell="A' . ($headRow + 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . $pane . "<cols>$cols</cols><sheetData>$rowsXml</sheetData>$filter"
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/></worksheet>';
    }

    /** @return array<string,string> path => content */
    public function files(): array
    {
        if (!$this->sheets) $this->addSheet('Sheet1', [], []);
        $names = array_keys($this->sheets); $f = [];
        $ct = ''; $wbRels = ''; $wbSheets = '';
        foreach ($names as $i => $nm) {
            $k = $i + 1;
            $f["xl/worksheets/sheet$k.xml"] = $this->sheetXml($this->sheets[$nm]);
            $ct .= "<Override PartName=\"/xl/worksheets/sheet$k.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $wbRels .= "<Relationship Id=\"rId$k\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$k.xml\"/>";
            $wbSheets .= '<sheet name="' . self::x($nm) . "\" sheetId=\"$k\" r:id=\"rId$k\"/>";
        }
        $sid = count($names) + 1;
        $f['[Content_Types].xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>' . $ct . '</Types>';
        $f['_rels/.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/></Relationships>';
        $f['docProps/core.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>Techlancepvt.com</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created></cp:coreProperties>';
        $f['xl/workbook.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . "<sheets>$wbSheets</sheets></workbook>";
        $f['xl/_rels/workbook.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $wbRels . "<Relationship Id=\"rId$sid\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>";
        $f['xl/styles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.##"/></numFmts>'
            . '<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><color rgb="FF1B3A5C"/><name val="Calibri"/></font></fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1B3A5C"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE1E8F0"/></patternFill></fill></fills>'
            . '<borders count="2"><border/><border><left style="thin"><color rgb="FFC8D2DC"/></left><right style="thin"><color rgb="FFC8D2DC"/></right><top style="thin"><color rgb="FFC8D2DC"/></top><bottom style="thin"><color rgb="FFC8D2DC"/></bottom></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" applyFont="1" applyFill="1" applyBorder="1"/>'
            . '<xf numFmtId="0" fontId="3" fillId="0" borderId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="2" fillId="3" borderId="1" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/></cellXfs></styleSheet>';
        return $f;
    }

    public function build(): string { return Zip::make($this->files()); }

    /** Send as a download and stop. */
    public function download(string $filename): never
    {
        $bin = $this->build();
        while (ob_get_level() > 0) ob_end_clean();          // stray warnings/whitespace would corrupt the file
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'report.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo $bin;
        exit;
    }
}
