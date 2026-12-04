<?php
namespace App\Security;

/**
 * Pure attack-pattern detector (no database, easy to unit test).
 * scan() returns a list of findings: ['type' => ..., 'severity' => 1..10, 'field' => ..., 'match' => ...].
 * Patterns are tuned to avoid false alarms on normal names, addresses, Urdu / Sindhi text and emails.
 */
final class Detector
{
    /** type => [severity, regex] */
    public const RULES = [
        'sqli' => [9, '~(\bunion\b[\s/*()]+(all[\s/*()]+)?select\b|\bselect\b[\s\S]{1,80}\bfrom\b[\s\S]{0,40}\b(information_schema|mysql\.user|pg_catalog|sysobjects)\b|\b(sleep|benchmark|pg_sleep)\s*\(\s*\d|\bwaitfor\s+delay\b|[\'"`]\s*(or|and)\s+[\'"`]?\w+[\'"`]?\s*(=|like)\s*[\'"`]?\w+|[\'"`]\s*;\s*(drop|delete|update|insert|truncate|alter)\s|\bload_file\s*\(|\binto\s+(out|dump)file\b|\bextractvalue\s*\(|\bupdatexml\s*\(|--\s*$|/\*!\d*)~i'],
        'xss' => [8, '~(<\s*script\b|<\s*/\s*script\s*>|javascript\s*:|vbscript\s*:|\bon(error|load|mouseover|focus|click|toggle|animationstart)\s*=|<\s*(iframe|object|embed|svg|math|base|meta)\b|\bsrcdoc\s*=|document\.(cookie|domain|location)|\beval\s*\(|data\s*:\s*text/html)~i'],
        'traversal' => [8, '~(\.\./|\.\.\\\\|%2e%2e(%2f|%5c|/)|/etc/(passwd|shadow|hosts)|c:\\\\windows\\\\|\bboot\.ini\b|php://(input|filter)|\b(file|phar|zip|expect|data)://)~i'],
        'cmd' => [9, '~(;|\|\||&&|\||`|\$\()\s*(cat|ls|id|whoami|uname|wget|curl|nc|ncat|bash|sh|powershell|cmd|python|perl|chmod|rm)\b[\s\S]{0,40}|\$\{(jndi|env|sys):~i'],
        'php' => [9, '~(<\?php|\b(base64_decode|gzinflate|str_rot13|assert|system|passthru|shell_exec|proc_open|popen)\s*\(|\bphpinfo\s*\(\s*\))~i'],
    ];

    /** Scanners / attack tools (User-Agent) */
    public const BAD_AGENTS = '~(sqlmap|nikto|acunetix|nessus|openvas|wpscan|masscan|nmap|zgrab|dirbuster|gobuster|ffuf|wfuzz|hydra|havij|netsparker|appscan|jaeles|nuclei|python-requests/[0-9.]+\s*$|libwww-perl|fimap|commix|whatweb)~i';

    /** Probing for files that do not exist on this site (WordPress, .env, .git, shells ...) */
    public const BAD_PATHS = '~(/wp-(login|admin|content|includes)|/xmlrpc\.php|/\.env\b|/\.git(/|$)|/\.svn|/\.htpasswd|/phpmyadmin|/pma/|/adminer|/vendor/phpunit|/cgi-bin/.*\.(sh|cgi)|/(shell|c99|r57|wso|alfa)\w*\.php|/config/config\.php|/backups?/|\.(sql|bak|old|swp|log)(\?|$)|/server-status|/actuator|/boaform|/HNAP1)~i';

    /** Form fields that are never scanned (passwords may contain anything; their content is never logged) */
    public const SKIP_FIELDS = ['password', 'password2', 'old_password', 'new_password', 'smtp_pass', '_csrf', 'pw_custom', 'old', 'new', 'new2'];

    /** Fields where staff type free text (messages, templates) — only very strong patterns count here */
    public const FREE_TEXT_FIELDS = ['about', 'wa_template', 'description', 'message', 'story', 'body', 'history', 'remarks', 'note', 'admin_reply', 'sms_api_url', 'sms_api_post', 'seo_description', 'seo_keywords', 'content', 'meta_description', 'meta_title', 'keywords', 'course_description', 'title'];

    /** @return list<array{type:string,severity:int,field:string,match:string}> */
    public static function scanValue(string $field, string $value): array
    {
        if ($value === '' || in_array($field, self::SKIP_FIELDS, true)) return [];
        $v = self::normalise($value);
        $out = [];
        foreach (self::RULES as $type => [$sev, $re]) {
            if (preg_match($re, $v, $m)) {
                // free-text fields: ignore weak SQL-comment style matches ("--" at line end is normal in text)
                if (in_array($field, self::FREE_TEXT_FIELDS, true) && $type === 'sqli' && preg_match('~^(--|/\*!)~', trim($m[0]))) continue;
                $out[] = ['type' => $type, 'severity' => $sev, 'field' => $field, 'match' => mb_substr($m[0], 0, 120)];
            }
        }
        return $out;
    }

    /** Scan a whole request. $input = ['get' => [...], 'post' => [...], 'cookie' => [...]] */
    public static function scanRequest(string $uri, string $ua, array $input): array
    {
        $out = [];
        $path = (string)parse_url($uri, PHP_URL_PATH);
        if (preg_match(self::BAD_PATHS, $path, $m)) $out[] = ['type' => 'probe', 'severity' => 6, 'field' => 'uri', 'match' => $m[0]];
        if ($ua === '') $out[] = ['type' => 'no_agent', 'severity' => 2, 'field' => 'user-agent', 'match' => '(empty)'];
        elseif (preg_match(self::BAD_AGENTS, $ua, $m)) $out[] = ['type' => 'scanner', 'severity' => 8, 'field' => 'user-agent', 'match' => $m[0]];
        foreach ($input as $src => $arr) {
            foreach (self::flatten((array)$arr) as $k => $v) {
                $field = (string)preg_replace('/\[.*$/', '', (string)$k);
                foreach (self::scanValue($field, (string)$v) as $f) { $f['field'] = "$src.$k"; $out[] = $f; }
                if (strlen((string)$k) > 0) foreach (self::scanValue('key', (string)$k) as $f) { $f['field'] = "$src(key)"; $out[] = $f; }
            }
        }
        return $out;
    }

    /** URL-decode repeatedly, strip NUL bytes and SQL inline comments so encoded attacks are caught too */
    public static function normalise(string $v): string
    {
        for ($i = 0; $i < 3; $i++) { $d = rawurldecode($v); if ($d === $v) break; $v = $d; }
        $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $v = str_replace("\0", '', $v);
        return (string)preg_replace('~/\*(?!!)[\s\S]*?\*/~', ' ', $v);
    }

    /** ['a' => ['b' => 1]] -> ['a[b]' => 1] */
    public static function flatten(array $a, string $prefix = ''): array
    {
        $o = [];
        foreach ($a as $k => $v) {
            $key = $prefix === '' ? (string)$k : $prefix . '[' . $k . ']';
            if (is_array($v)) $o += self::flatten($v, $key); else $o[$key] = is_scalar($v) ? (string)$v : '';
        }
        return $o;
    }
}
