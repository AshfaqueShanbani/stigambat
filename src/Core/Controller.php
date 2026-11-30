<?php
namespace App\Core;

/** Base controller: admin layout rendering, JSON output and safe query-string access. */
abstract class Controller
{
    protected function isPost(): bool { return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'; }

    /** Query-string value as a trimmed string (length-capped, arrays rejected) */
    protected function get(string $k, string $d = ''): string
    {
        $v = $_GET[$k] ?? $d;
        return is_scalar($v) ? mb_substr(trim((string)$v), 0, 200) : $d;
    }

    /** Render a view inside the admin / portal layout (sidebar + top bar). */
    protected function page(string $title, string $tpl, array $data = [], string $js = ''): void
    {
        $html = View::render($tpl, $data);
        page_start($title);
        echo $html;
        page_end($js);
    }

    protected function json($data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
