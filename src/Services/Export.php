<?php
namespace App\Services;

/** One place for all downloads: Excel (.xlsx), CSV and PDF of the same table. */
final class Export
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    /**
     * @param array $rows list of rows; floats are money, ints are counts, strings are text
     */
    public static function send(string $format, string $title, string $file, array $heads, array $rows, array $totals = [], string $sub = ''): never
    {
        audit('export', "$file.$format " . count($rows) . ' rows');
        $inst = S('site_name', 'Technical College');
        if ($format === 'xlsx') {
            (new XlsxWriter())->addSheet($title, $heads, $rows, $totals, array_filter([$inst, $title, $sub, 'Generated ' . date('d M Y h:i A')]))->download("$file.xlsx");
        }
        if ($format === 'csv') self::csv("$file.csv", $heads, $rows, $totals);
        require_once ROOT . '/inc/pdf.php';
        $fmt = static fn($row) => array_map(static fn($v) => is_float($v) ? money($v) : (string)$v, array_values($row));
        while (ob_get_level() > 0) ob_end_clean();
        table_pdf($title, $heads, array_map($fmt, $rows), $sub, $totals ? $fmt($totals) : [], 'D', "$file.pdf");
        exit;
    }

    public static function csv(string $file, array $heads, array $rows, array $totals = []): never
    {
        while (ob_get_level() > 0) ob_end_clean();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $file) . '"');
        header('Cache-Control: no-store');
        $o = fopen('php://output', 'w');
        fwrite($o, "\xEF\xBB\xBF");                                  // UTF-8 BOM so Excel shows Urdu / Sindhi correctly
        fputcsv($o, $heads, ',', '"', '');
        foreach ($rows as $r) fputcsv($o, self::safeRow($r), ',', '"', '');
        if ($totals) fputcsv($o, self::safeRow($totals), ',', '"', '');
        fclose($o);
        exit;
    }

    /** Spreadsheet formula-injection guard: text starting with = + - @ gets a leading quote */
    public static function safeRow(array $r): array
    {
        return array_map(static fn($v) => is_string($v) && preg_match('/^([=@\t\r]|[+\-](?![\d\s().\-]*$))/', $v) ? "'" . $v : $v, array_values($r));
    }
}
