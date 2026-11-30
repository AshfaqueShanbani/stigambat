<?php
namespace App\Core;

use App\Models\ErrorLog;

/**
 * Catches every PHP warning, exception and fatal error.
 *  - Full details (message, file, line, stack trace, URL, user, IP) go to the error log (database, or storage/logs/errors.log if the DB is down).
 *  - Visitors / staff only see a friendly "Something went wrong" page with a reference number — never file paths or SQL.
 *  - A logged-in Developer sees the details on screen too (only if "show errors to developer" is on).
 */
final class ErrorHandler
{
    private static bool $handling = false;
    public static ?string $lastRef = null;

    public static function register(): void
    {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);
        set_error_handler([self::class, 'onError']);
        set_exception_handler([self::class, 'onException']);
        register_shutdown_function([self::class, 'onShutdown']);
        if (PHP_SAPI !== 'cli' && ob_get_level() === 0) ob_start();      // lets us replace half-printed pages with the error page
    }

    public static function levelName(int $n): string
    {
        return match ($n) {
            E_WARNING, E_USER_WARNING, E_CORE_WARNING, E_COMPILE_WARNING => 'warning',
            E_NOTICE, E_USER_NOTICE => 'notice', E_DEPRECATED, E_USER_DEPRECATED => 'deprecated',
            E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR => 'fatal', E_PARSE => 'parse',
            default => 'error',
        };
    }

    /** Warnings / notices: log and continue (never printed) */
    public static function onError(int $no, string $msg, string $file = '', int $line = 0): bool
    {
        if (!(error_reporting() & $no)) return true;                   // silenced with @
        self::record(self::levelName($no), $msg, $file, $line, self::trace(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12), 1));
        return true;
    }

    public static function onException(\Throwable $e): void
    {
        $ref = self::record('exception', get_class($e) . ': ' . $e->getMessage(), $e->getFile(), $e->getLine(), self::trace($e->getTrace()) . self::previous($e));
        self::friendlyPage($ref, $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString());
    }

    public static function onShutdown(): void
    {
        $e = error_get_last();
        if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
        $ref = self::record(self::levelName($e['type']), $e['message'], $e['file'], $e['line'], '');
        self::friendlyPage($ref, $e['message'] . "\n" . $e['file'] . ':' . $e['line']);
    }

    /** Store one error. Returns the short reference shown to the user. */
    public static function record(string $level, string $msg, string $file, int $line, string $trace): string
    {
        $root = \defined('ROOT') ? str_replace('\\', '/', ROOT) : '';
        $file = $root !== '' ? str_replace([ROOT, $root], '', $file) : $file;            // relative paths only
        $msg = self::scrub($msg);
        $ref = strtoupper(substr(sha1($level . '|' . preg_replace('/\d+/', '#', $msg) . '|' . $file . '|' . $line), 0, 8));
        self::$lastRef = $ref;
        if (self::$handling) return $ref;                                 // error while logging an error — stop here
        self::$handling = true;
        $ctx = ['url' => mb_substr((string)($_SERVER['REQUEST_URI'] ?? (PHP_SAPI === 'cli' ? 'cli: ' . implode(' ', $_SERVER['argv'] ?? []) : '')), 0, 500),
                'method' => (string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'), 'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_id' => isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null, 'ua' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300)];
        try { ErrorLog::record($ref, $level, $msg, $file, $line, $trace, $ctx); }
        catch (\Throwable $t) { self::fileLog($ref, $level, $msg, $file, $line, $trace, $ctx, $t->getMessage()); }
        self::$handling = false;
        return $ref;
    }

    /** Never store passwords that appear in error text (e.g. "Access denied for user ... using password") */
    public static function scrub(string $s): string
    {
        $s = (string)preg_replace('/(password|passwd|pwd|pass)(\s*[=:]\s*|\s+)(\S+)/i', '$1$2***', $s);
        if (\defined('DB_PASS') && DB_PASS !== '') $s = str_replace(DB_PASS, '***', $s);
        return mb_substr($s, 0, 2000);
    }

    public static function trace(array $t, int $skip = 0): string
    {
        $o = []; $root = \defined('ROOT') ? ROOT : '';
        foreach (array_slice($t, $skip, 15) as $i => $f)
            $o[] = '#' . $i . ' ' . str_replace($root, '', (string)($f['file'] ?? '[internal]')) . ':' . ($f['line'] ?? '?') . ' ' . ($f['class'] ?? '') . ($f['type'] ?? '') . ($f['function'] ?? '') . '()';
        return implode("\n", $o);
    }

    private static function previous(\Throwable $e): string
    {
        $p = $e->getPrevious();
        return $p ? "\n\nCaused by " . get_class($p) . ': ' . self::scrub($p->getMessage()) . ' @ ' . basename($p->getFile()) . ':' . $p->getLine() : '';
    }

    private static function fileLog(string $ref, string $level, string $msg, string $file, int $line, string $trace, array $ctx, string $why): void
    {
        if (!\defined('ROOT')) return;
        $dir = \defined('TESTING') ? sys_get_temp_dir() . '/tcms-test-logs' : ROOT . '/storage/logs';   // tests never write into the real log
        if (!is_dir($dir)) @mkdir($dir, 0750, true);
        @file_put_contents($dir . '/errors.log', '[' . date('Y-m-d H:i:s') . "] #$ref $level: $msg in $file:$line | {$ctx['method']} {$ctx['url']} | ip {$ctx['ip']} | db-log failed: " . self::scrub($why) . "\n" . ($trace ? $trace . "\n" : ''), FILE_APPEND | LOCK_EX);
    }

    public static function viewerIsDeveloper(): bool
    {
        try { return \function_exists('is_dev') && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['uid']) && is_dev() && S('dev_show_errors', '1') === '1'; }
        catch (\Throwable $e) { return false; }
    }

    /** Clean error page. Details only for a logged-in Developer. */
    public static function friendlyPage(string $ref, string $details = ''): void
    {
        if (PHP_SAPI === 'cli') { fwrite(STDERR, "Error #$ref: " . self::scrub(strtok($details, "\n") ?: '') . "\n"); return; }
        while (ob_get_level() > 0) @ob_end_clean();
        if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); }
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || str_contains((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/');
        if ($json) { if (!headers_sent()) header('Content-Type: application/json'); echo json_encode(['ok' => false, 'error' => 'Server error', 'reference' => $ref]); return; }
        $h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $base = \defined('BASE_URL') ? BASE_URL : '/';
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Something went wrong</title></head>'
           . '<body style="margin:0;background:#f0f4f8;font-family:Segoe UI,Arial,sans-serif;color:#2c3e50"><div style="max-width:560px;margin:10vh auto;padding:28px;background:#fff;border-radius:14px;box-shadow:0 6px 30px rgba(0,0,0,.08);text-align:center">'
           . '<div style="font-size:46px">⚠️</div><h2 style="margin:.3em 0;color:#1b3a5c">Something went wrong</h2><p>Sorry, this page could not be opened right now. Please go back and try again.<br>'
           . '<span style="color:#7f8c8d">Maaf kijiye, abhi ye page nahi khul saka. Thori dair baad dobara koshish karein.</span></p>'
           . '<p style="font-size:13px;color:#7f8c8d">If it keeps happening, tell the office this reference: <b style="color:#c0392b;font-size:15px">#' . $h($ref) . '</b></p>'
           . '<a href="javascript:history.back()" style="display:inline-block;margin:6px;padding:9px 18px;border-radius:8px;background:#e5e9ee;color:#333;text-decoration:none">← Back</a>'
           . '<a href="' . $h($base) . '" style="display:inline-block;margin:6px;padding:9px 18px;border-radius:8px;background:#0d7377;color:#fff;text-decoration:none">Home</a>';
        if ($details !== '' && self::viewerIsDeveloper())
            echo '<div style="text-align:left;margin-top:18px;border-top:1px solid #eee;padding-top:12px"><b style="color:#6f42c1">Developer details</b> (only you can see this) — <a href="' . $h($base) . 'app/developer.php?tab=errors&amp;q=' . $h($ref) . '">open in Developer Console</a>'
               . '<pre style="white-space:pre-wrap;font-size:12px;background:#1e1e2e;color:#f8f8f2;padding:12px;border-radius:8px;max-height:50vh;overflow:auto">' . $h(self::scrub($details)) . '</pre></div>';
        echo '</div></body></html>';
    }
}
