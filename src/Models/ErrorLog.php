<?php
namespace App\Models;

/** Application error log (grouped: the same error on the same line is one row with a counter). */
final class ErrorLog
{
    private static bool $ready = false;

    public static function ensureTable(): void
    {
        if (self::$ready) return;
        db()->query("CREATE TABLE IF NOT EXISTS `" . tbl('app_errors') . "` (id INT AUTO_INCREMENT PRIMARY KEY, ref CHAR(8) NOT NULL UNIQUE, level VARCHAR(20) NOT NULL,
            message TEXT NOT NULL, file VARCHAR(255) NULL, line INT NULL, trace TEXT NULL, url VARCHAR(500) NULL, method VARCHAR(8) NULL, ip VARCHAR(45) NULL, user_id INT NULL,
            user_agent VARCHAR(300) NULL, hits INT NOT NULL DEFAULT 1, resolved TINYINT NOT NULL DEFAULT 0, note VARCHAR(255) NULL,
            first_seen DATETIME NOT NULL, last_seen DATETIME NOT NULL, KEY k_last (last_seen), KEY k_res (resolved, last_seen)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        self::$ready = true;
    }

    public static function record(string $ref, string $level, string $msg, string $file, int $line, string $trace, array $ctx): void
    {
        self::ensureTable();
        // same error again -> count it, update "last seen" and re-open it if it was marked fixed
        ex("INSERT INTO app_errors (ref,level,message,file,line,trace,url,method,ip,user_id,user_agent,first_seen,last_seen) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())
            ON DUPLICATE KEY UPDATE hits=hits+1, last_seen=NOW(), resolved=0, message=VALUES(message), url=VALUES(url), method=VALUES(method), ip=VALUES(ip), user_id=VALUES(user_id), user_agent=VALUES(user_agent), trace=VALUES(trace)",
            [$ref, $level, $msg, mb_substr($file, 0, 255), $line, mb_substr($trace, 0, 8000), $ctx['url'], mb_substr($ctx['method'], 0, 8), $ctx['ip'], $ctx['user_id'], $ctx['ua']]);
    }

    public static function list(string $state = 'open', string $level = '', string $q = '', int $limit = 300): array
    {
        self::ensureTable();
        $w = []; $p = [];
        if ($state === 'open') $w[] = 'e.resolved=0'; elseif ($state === 'fixed') $w[] = 'e.resolved=1';
        if ($level !== '') { $w[] = 'e.level=?'; $p[] = $level; }
        if ($q !== '') { $l = '%' . addcslashes(ltrim($q, '#'), '%_\\') . '%'; $w[] = '(e.ref LIKE ? OR e.message LIKE ? OR e.file LIKE ? OR e.url LIKE ?)'; array_push($p, $l, $l, $l, $l); }
        return qa("SELECT e.*, u.username FROM app_errors e LEFT JOIN users u ON u.id=e.user_id" . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY e.resolved, e.last_seen DESC LIMIT " . max(1, $limit), $p);
    }

    public static function find(int $id): ?array { self::ensureTable(); return q1("SELECT e.*, u.username FROM app_errors e LEFT JOIN users u ON u.id=e.user_id WHERE e.id=?", [$id]); }

    public static function stats(): array
    {
        self::ensureTable();
        return q1("SELECT SUM(resolved=0) open, SUM(resolved=0 AND last_seen > DATE_SUB(NOW(), INTERVAL 1 DAY)) today, SUM(resolved=0 AND level IN ('exception','fatal','parse')) serious, COALESCE(SUM(hits),0) hits FROM app_errors") ?: [];
    }

    public static function setResolved(int $id, bool $on, string $note = ''): void { ex("UPDATE app_errors SET resolved=?, note=? WHERE id=?", [$on ? 1 : 0, mb_substr($note, 0, 255) ?: null, $id]); }
    public static function delete(int $id): void { ex("DELETE FROM app_errors WHERE id=?", [$id]); }
    public static function clearResolved(): int { self::ensureTable(); return (int)ex("DELETE FROM app_errors WHERE resolved=1"); }

    /** Lines from storage/logs/errors.log (errors that happened while the database was down) */
    public static function fileTail(int $lines = 80): string
    {
        $f = ROOT . '/storage/logs/errors.log';
        if (!is_file($f)) return '';
        $d = file($f, FILE_IGNORE_NEW_LINES) ?: [];
        return implode("\n", array_slice($d, -$lines));
    }
}
