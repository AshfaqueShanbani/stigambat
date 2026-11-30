<?php
namespace App\Security;

/**
 * Web Application Firewall that runs on every web request (from inc/bootstrap.php).
 *  1. Blocked IP?  -> 403 page, nothing else runs.
 *  2. Scan URL, User-Agent, GET, POST, cookies with Detector.
 *  3. Log every finding to security_events (IP, type, severity, URL, payload, browser, user, country hint).
 *  4. Block the request when the attack is serious, and auto-block the IP when it keeps attacking.
 * Logged-in staff are never auto-blocked (avoids locking out the office); their requests are still logged.
 */
final class Firewall
{
    public const BLOCK_SEVERITY = 8;        // a single finding this strong stops the request (visitors only)
    public const AUTO_BLOCK_SCORE = 20;     // total severity from one IP within the window -> IP is blocked
    public const WINDOW_MIN = 15;
    public const AUTO_BLOCK_HOURS = 24;

    private static bool $ready = false;

    public static function ensureTables(): bool
    {
        if (self::$ready) return true;
        try {
            if (S('sec_ready') !== '2') {
                db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('security_events') . "` (id BIGINT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, type VARCHAR(30) NOT NULL,
                    severity TINYINT NOT NULL DEFAULT 1, method VARCHAR(8) NULL, uri VARCHAR(500) NULL, field VARCHAR(120) NULL, payload VARCHAR(500) NULL, user_agent VARCHAR(300) NULL,
                    referer VARCHAR(300) NULL, user_id INT NULL, action VARCHAR(20) NOT NULL DEFAULT 'logged', created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY k_ip (ip, created_at), KEY k_time (created_at), KEY k_type (type)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('blocked_ips') . "` (id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL UNIQUE, reason VARCHAR(255) NULL,
                    blocked_until DATETIME NULL, hits INT NOT NULL DEFAULT 0, created_by INT NULL, created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('rate_limits') . "` (k VARCHAR(120) NOT NULL PRIMARY KEY, hits INT NOT NULL DEFAULT 0, reset_at INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                set_setting('sec_ready', '2');
            }
            return self::$ready = true;
        } catch (\Throwable $e) { return false; }
    }

    /** Entry point. Call once per web request, after the session has started. */
    public static function protect(): void
    {
        if (PHP_SAPI === 'cli' || !self::ensureTables()) return;
        $ip = ip();
        if (self::isWhitelisted($ip)) return;
        if (self::isBlocked($ip)) { self::deny('Your IP address has been blocked because of suspicious activity. If this is a mistake, contact the institute office.'); }

        $findings = Detector::scanRequest((string)($_SERVER['REQUEST_URI'] ?? ''), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ['get' => $_GET, 'post' => $_POST, 'cookie' => array_diff_key($_COOKIE, [session_name() => 1])]);
        if (!$findings) return;

        $staff = !empty($_SESSION['uid']);
        $max = max(array_column($findings, 'severity'));
        $block = !$staff && $max >= self::BLOCK_SEVERITY;
        foreach (array_slice($findings, 0, 5) as $f) self::log($f['type'], $f['severity'], $f['field'], $f['match'], $block ? 'blocked' : 'logged');

        if (!$staff && self::score($ip) >= self::AUTO_BLOCK_SCORE) {
            self::block($ip, 'Automatic: repeated attacks (' . implode(', ', array_unique(array_column($findings, 'type'))) . ')', self::AUTO_BLOCK_HOURS);
            self::deny('Too many suspicious requests. Your IP address has been blocked.');
        }
        if ($block) self::deny('Request blocked by the security firewall.');
    }

    public static function log(string $type, int $sev, string $field = '', string $payload = '', string $action = 'logged'): void
    {
        if (!self::ensureTables()) return;
        try {
            ex("INSERT INTO security_events (ip,type,severity,method,uri,field,payload,user_agent,referer,user_id,action) VALUES (?,?,?,?,?,?,?,?,?,?,?)", [
                ip(), mb_substr($type, 0, 30), max(1, min(10, $sev)), mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? 'CLI'), 0, 8),
                mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 500), mb_substr($field, 0, 120), mb_substr($payload, 0, 500),
                mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 300), mb_substr((string)($_SERVER['HTTP_REFERER'] ?? ''), 0, 300),
                isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null, $action]);
        } catch (\Throwable $e) {}
    }

    /** Sum of severities from this IP in the last WINDOW_MIN minutes */
    public static function score(string $ip): int
    {
        try { return (int)qv("SELECT COALESCE(SUM(severity),0) FROM security_events WHERE ip=? AND created_at > DATE_SUB(NOW(), INTERVAL " . self::WINDOW_MIN . " MINUTE)", [$ip]); }
        catch (\Throwable $e) { return 0; }
    }

    public static function isBlocked(string $ip): bool
    {
        try {
            $r = q1("SELECT id, blocked_until FROM blocked_ips WHERE ip=?", [$ip]);
            if (!$r) return false;
            if ($r['blocked_until'] !== null && strtotime($r['blocked_until']) < time()) { ex("DELETE FROM blocked_ips WHERE id=?", [(int)$r['id']]); return false; }
            ex("UPDATE blocked_ips SET hits=hits+1 WHERE id=?", [(int)$r['id']]);
            return true;
        } catch (\Throwable $e) { return false; }
    }

    /** $hours = 0 -> permanent */
    public static function block(string $ip, string $reason, int $hours = 0, ?int $by = null): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP) || self::isWhitelisted($ip)) return false;
        self::ensureTables();
        $until = $hours > 0 ? date('Y-m-d H:i:s', time() + $hours * 3600) : null;
        ex("INSERT INTO blocked_ips (ip,reason,blocked_until,created_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason), blocked_until=VALUES(blocked_until), created_by=VALUES(created_by)",
            [$ip, mb_substr($reason, 0, 255), $until, $by]);
        return true;
    }

    public static function unblock(string $ip): void { self::ensureTables(); ex("DELETE FROM blocked_ips WHERE ip=?", [$ip]); }

    /** Server itself and IPs listed in Settings > Security > trusted IPs are never blocked */
    public static function isWhitelisted(string $ip): bool
    {
        if (in_array($ip, ['127.0.0.1', '::1', (string)($_SERVER['SERVER_ADDR'] ?? '')], true) && $ip !== '') return true;
        $list = array_filter(array_map('trim', explode(',', (string)S('trusted_ips'))));
        return in_array($ip, $list, true);
    }

    private static function deny(string $msg): never
    {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Access denied</title>'
           . '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:520px;margin:12vh auto;padding:24px;border:1px solid #f1c0c0;border-radius:12px;background:#fff6f6;color:#7a1f1f">'
           . '<h2 style="margin-top:0">403 — Access denied</h2><p>' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</p>'
           . '<p style="font-size:13px;color:#999">Reference: ' . htmlspecialchars(ip() . ' · ' . date('Y-m-d H:i'), ENT_QUOTES, 'UTF-8') . '</p></div>';
        exit;
    }
}
